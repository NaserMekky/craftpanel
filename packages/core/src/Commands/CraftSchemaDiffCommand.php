<?php

namespace CraftPanel\Commands;

use CraftPanel\Blueprint\BlueprintException;
use CraftPanel\Database\CraftSchema;
use CraftPanel\Database\SchemaDiffer;
use CraftPanel\Support\StackRegistry;
use Illuminate\Support\Str;

final class CraftSchemaDiffCommand extends CraftCommand
{
    protected $signature = 'craft:schema-diff
        {module? : Compare only one module and every Craft table that depends on it}
        {--all : Compare every Craft-owned table}
        {--json : Output the diff as machine-readable JSON}
        {--apply : Execute safe additive changes; never drops data}
        {--allow-destructive : Also report and execute drops when combined with --apply}';

    protected $description = 'Compare Craft-owned tables with the real database schema and apply safe additive changes';

    public function handle(StackRegistry $stacks, CraftSchema $schema, SchemaDiffer $differ): int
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

        // Planning is read-only here: unlike craft:schema, this command must
        // not write generated files while inspecting the database.
        $operations = $generator->plan($config, $modules, null, $manifestStore);
        $desired = $schema->tablesFromOperations($operations);
        $all = $only === null || (bool) $this->option('all');

        if ($all) {
            $targets = array_keys($desired);
        } else {
            $targets = $schema->tablesForModule($generator->resolve($modules)[$only] ?? null);
        }

        $selected = $schema->selectWithDependents($desired, $targets);
        $allowDestructive = (bool) $this->option('allow-destructive');

        $report = $differ->diff($operations, $selected, [
            'allowDestructive' => $allowDestructive,
            'managedTables' => $all ? $this->managedTables($schema, $manifestStore->read()) : [],
        ]);

        $report['blueprint'] = $paths['blueprint'];
        $report['module'] = $only;
        $report['all'] = $all;
        $report['apply'] = (bool) $this->option('apply');
        $report['applied'] = [];
        $report['errors'] = [];

        if ($report['apply']) {
            $result = $differ->apply($report['changes'], $allowDestructive);
            $report['applied'] = $result['applied'];
            $report['errors'] = $result['errors'];
        }

        if ($this->option('json')) {
            $this->line(json_encode(
                $report,
                JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
            ));

            return $report['errors'] === [] ? self::SUCCESS : self::FAILURE;
        }

        $this->renderHuman($report);

        return $report['errors'] === [] ? self::SUCCESS : self::FAILURE;
    }

    /**
     * @param  array<string, mixed>  $report
     */
    protected function renderHuman(array $report): void
    {
        $this->components->info('CraftPanel schema diff');

        if ($report['module'] !== null) {
            $this->line('Module: '.strval($report['module']));
        }

        /** @var list<array<string, mixed>> $changes */
        $changes = $report['changes'];

        if ($changes === []) {
            $this->components->info('Craft tables are in sync with the blueprints.');

            return;
        }

        /** @var list<array<string, mixed>> $tableReports */
        $tableReports = $report['tables'];

        $this->table(
            ['Table', 'Status', 'Changes'],
            array_map(static function (array $table): array {
                /** @var list<array<string, mixed>> $changes */
                $changes = $table['changes'] ?? [];

                return [
                    strval($table['table']),
                    strval($table['status']),
                    $changes === [] ? '—' : implode(', ', array_column($changes, 'type')),
                ];
            }, $tableReports),
        );

        $rows = [];

        foreach ($changes as $change) {
            $rows[] = [
                strval($change['table']),
                strval($change['type']),
                strval($change['target']),
                strval($change['laravel']),
                ($change['destructive'] ?? false) === true ? 'DESTRUCTIVE' : 'safe',
            ];
        }

        $this->table(['Table', 'Change', 'Target', 'Laravel equivalent', 'Mode'], $rows);

        if (($report['destructive_count'] ?? 0) > 0) {
            $this->components->warn(
                'Destructive drops are included because --allow-destructive was given; they can lose data.',
            );
        }

        if ($report['apply']) {
            /** @var list<array<string, mixed>> $applied */
            $applied = $report['applied'];
            /** @var list<array<string, mixed>> $errors */
            $errors = $report['errors'];

            $this->line('↻ applied '.count($applied).' change(s)');

            foreach ($errors as $error) {
                $this->components->error(strval($error['table']).'.'.strval($error['target']).': '.strval($error['error']));
            }

            if ($errors !== []) {
                return;
            }

            $this->components->info('Applied schema changes.');

            return;
        }

        $this->components->info('Preview only — re-run with --apply to execute the safe changes.');
        $this->line('  php artisan craft:schema-diff'.(($report['module'] !== null) ? ' '.strval($report['module']) : '').' --apply');
    }

    /**
     * Craft-owned tables tracked by generated create migrations, used only to
     * detect orphan tables when destructive changes are explicitly requested.
     *
     * @param  array<string, mixed>  $manifest
     * @return list<string>
     */
    protected function managedTables(CraftSchema $schema, array $manifest): array
    {
        $tables = [];

        /** @var array<string, mixed> $files */
        $files = $manifest['files'] ?? [];

        foreach (array_keys($files) as $path) {
            $path = strval($path);

            if (! str_starts_with($path, 'database/migrations/')) {
                continue;
            }

            $table = $schema->tableFromPath($path);

            if ($table !== null) {
                $tables[] = $table;
            }
        }

        return array_values(array_unique($tables));
    }
}
