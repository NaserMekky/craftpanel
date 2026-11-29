<?php

namespace CraftPanel\Commands;

use CraftPanel\Blueprint\BlueprintException;
use CraftPanel\Database\CraftSchema;
use CraftPanel\Support\StackRegistry;
use Illuminate\Support\Str;

final class CraftSchemaCommand extends CraftCommand
{
    protected $signature = 'craft:schema
        {module? : Rebuild one module and every Craft table that depends on it}
        {--all : Rebuild every Craft-owned table}
        {--drop-only : Drop the tables and migration records without recreating them}
        {--fresh : Recreate tables without restoring common rows}
        {--force : Skip confirmation and overwrite conflicting generated files}
        {--dry-run : Show the affected tables without touching the database}';

    protected $description = 'Recreate, rebuild or drop Craft-owned database tables from blueprints';

    public function handle(StackRegistry $stacks, CraftSchema $schema): int
    {
        $paths = $this->craftPaths();
        $manifestStore = $this->manifestStore();
        $generator = $this->makeGenerator(base_path(), $paths['blueprint'], $paths['modules']);

        try {
            [$config, $modules] = $generator->load();
        } catch (BlueprintException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $only = $this->argument('module');
        $only = $only !== null ? Str::studly(strval($only)) : null;

        if ($only !== null && ! isset($modules[$only])) {
            $this->components->error("Module [{$only}] has no blueprint in {$paths['modules']}.");

            return self::FAILURE;
        }

        if (! $stacks->has($config->stack)) {
            $this->components->error(
                "Stack [{$config->stack}] is not installed. Available: ".implode(', ', $stacks->names()).'.',
            );

            return self::FAILURE;
        }

        // A rebuild is only correct when the generated create migrations match
        // the blueprints. Let the generator write them first; conflicts stop
        // the rebuild unless --force explicitly backs them up.
        if (! $this->option('dry-run') && ! $this->option('drop-only')) {
            $parameters = ['--force' => (bool) $this->option('force')];

            if ($only !== null) {
                $parameters['module'] = $only;
            }

            $generated = $this->callSilent('craft:generate', $parameters);

            if ($generated !== self::SUCCESS) {
                $this->components->warn(
                    'Generated files have conflicts. Re-run with --force to back them up, or resolve the conflicts first.',
                );

                return self::FAILURE;
            }
        }

        $fresh = $this->makeGenerator(base_path(), $paths['blueprint'], $paths['modules']);

        try {
            [$freshConfig, $freshModules] = $fresh->load();
        } catch (BlueprintException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $desired = $schema->tablesFromOperations(
            $fresh->plan($freshConfig, $freshModules, null, $manifestStore),
        );

        if ($only === null || $this->option('all')) {
            $targets = array_keys($desired);
        } else {
            $targets = $schema->tablesForModule($fresh->resolve($freshModules)[$only] ?? null);
        }

        $selected = $schema->selectWithDependents($desired, $targets);

        if ($only === null || $this->option('all')) {
            $manifest = $manifestStore->read();
            $orphans = $schema->orphansFromManifest($desired, $manifest['files']);
            $selected = array_merge($selected, $orphans);

            // Orphan create migrations would run again on the next `migrate`
            // once their records are gone, resurrecting the dropped table.
            if (! $this->option('dry-run') && $orphans !== []) {
                foreach ($orphans as $orphan) {
                    foreach ([base_path($orphan['path']), base_path($orphan['path'].'.bak')] as $file) {
                        if (is_file($file)) {
                            @unlink($file);
                        }
                    }

                    unset($manifest['files'][$orphan['path']]);
                }

                $manifestStore->write($manifest['stack'], $manifest['theme'], $manifest['files']);
            }
        }

        if ($selected === []) {
            $this->components->info('No Craft-owned tables found for this selection.');

            return self::SUCCESS;
        }

        $rows = array_map(static fn (array $table): array => [
            $table['table'],
            $table['path'],
            $table['dependsOn'] === [] ? '—' : implode(', ', $table['dependsOn']),
        ], array_values($selected));

        $this->table(['Table', 'Migration', 'Depends on'], $rows);

        if ($this->option('dry-run')) {
            $this->components->info('Dry run — the database was not changed.');

            return self::SUCCESS;
        }

        $mode = $this->option('drop-only')
            ? 'Drop'
            : ($this->option('fresh') ? 'Recreate from scratch' : 'Rebuild (keeping common rows)');

        if (! $this->option('force') && ! $this->confirm(
            "{$mode} ".count($selected).' Craft table(s)?',
            false,
        )) {
            $this->components->info('Nothing changed.');

            return self::SUCCESS;
        }

        if ($this->option('drop-only')) {
            $dropped = $schema->drop($selected);
            $migrations = $schema->forgetMigrations($selected);
            $schema->clearCaches();

            $this->line('✂ dropped tables: '.implode(', ', $dropped));
            $this->line("✂ removed {$migrations} migration record(s)");
            $this->components->info('Craft tables dropped.');

            return self::SUCCESS;
        }

        $report = $schema->rebuild(
            $selected,
            array_keys($selected),
            ! $this->option('fresh'),
        );

        if ($report['migrate']['code'] !== 0) {
            $this->components->warn('Table recreation finished with errors: '.$report['migrate']['output']);
        }

        if ($report['seeded'] !== null && $report['seeded']['code'] !== 0) {
            $this->components->warn('Permissions were not reseeded: '.$report['seeded']['output']);
        }

        $this->line('✂ dropped tables: '.implode(', ', $report['dropped']));
        $this->line('↻ recreated '.count($report['migrate']['paths']).' table(s)');
        $this->line("✂ removed {$report['migrations']} migration record(s)");
        $this->line("↻ preserved {$report['restored']} row(s)");
        $this->line('↻ cleared caches: '.implode(', ', $report['caches']));
        $this->components->info('Craft schema is in sync with the blueprints.');

        return self::SUCCESS;
    }
}
