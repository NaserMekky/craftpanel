<?php

namespace CraftPanel\Commands;

use CraftPanel\Blueprint\BlueprintException;
use CraftPanel\Builder\Blueprint\YamlWriter;
use CraftPanel\Database\CraftSchema;
use CraftPanel\Manifest\ManifestStore;
use CraftPanel\Pipeline\GenerationResult;
use CraftPanel\Resolve\ResolvedModule;
use CraftPanel\Support\StackRegistry;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Symfony\Component\Yaml\Yaml;
use Throwable;

final class CraftDeleteModuleCommand extends CraftCommand
{
    protected $signature = 'craft:delete-module
        {module : Module to delete}
        {--force : Delete without asking for confirmation}
        {--keep-table : Keep the database table and its pivot tables}';

    protected $description = 'Delete a module blueprint and everything generated from it';

    public function handle(StackRegistry $stacks, CraftSchema $schema): int
    {
        $paths = $this->craftPaths();
        $studly = Str::studly(strval($this->argument('module')));
        $tag = Str::lower($studly);
        $manifestStore = $this->manifestStore();
        $manifest = $manifestStore->read();

        $generator = $this->makeGenerator(base_path(), $paths['blueprint'], $paths['modules']);

        try {
            [$config, $modules] = $generator->load();
        } catch (BlueprintException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        if (! isset($modules[$studly])) {
            $this->components->error("Module [{$studly}] has no blueprint in {$paths['modules']}.");

            return self::FAILURE;
        }

        $resolved = $generator->resolve($modules)[$studly] ?? null;
        $owned = $schema->tablesForModule($resolved);
        $permissions = $this->permissionNamesFor($resolved);

        // Resolve dependents before the blueprint disappears: other modules may
        // carry FKs or pivots pointing at this table. They are rebuilt from the
        // pruned blueprints afterwards, so no stale column is left behind.
        $schemaTables = $schema->tablesFromOperations(
            $generator->plan($config, $modules, null, $manifestStore),
        );

        foreach ($owned as $table) {
            if (! isset($schemaTables[$table])) {
                $schemaTables[$table] = [
                    'table' => $table,
                    'path' => 'database/migrations/0000_00_00_000000_create_'.$table.'_table.php',
                    'module' => $tag,
                    'dependsOn' => [],
                ];
            }
        }

        $affected = $schema->selectWithDependents($schemaTables, $owned);
        $affectedTags = array_unique(array_filter(array_merge(
            [$tag],
            array_column($affected, 'module'),
        )));

        $tableList = $owned === [] ? 'no tables' : implode(', ', $owned);

        if (! $this->option('force') && ! $this->confirm(
            "Delete the {$studly} blueprint, generated files, sidebar links and permissions? Database tables: {$tableList}",
            false,
        )) {
            $this->components->info('Nothing deleted.');

            return self::SUCCESS;
        }

        $blueprint = $this->deleteBlueprint($studly, $paths['modules']);
        $pruned = $this->pruneProjectReferences($studly, $paths['blueprint']);
        $pruned += $this->pruneRelations($studly, $paths['modules']);

        [$files, $backups] = $this->removeGeneratedFiles($manifest['files'], $tag);

        // Persist the trimmed manifest first: regeneration merges from it, so
        // skipped project files must not resurrect entries for the dead module.
        $manifestStore->write($manifest['stack'], $manifest['theme'], $manifest['files']);

        $permissionRows = $this->deletePermissions($permissions);
        $regenerated = $this->regenerateProjectFiles($stacks, $manifestStore, $paths, $affectedTags);

        $rebuilt = [
            'dropped' => [],
            'migrations' => 0,
            'migrate' => ['code' => 0, 'output' => '', 'paths' => []],
            'restored' => 0,
            'seeded' => null,
            'caches' => [],
        ];
        $keptMigrations = 0;

        if ($affected !== []) {
            $fresh = $this->makeGenerator(base_path(), $paths['blueprint'], $paths['modules']);

            try {
                [$freshConfig, $freshModules] = $fresh->load();
                $desired = $schema->tablesFromOperations(
                    $fresh->plan($freshConfig, $freshModules, null, $manifestStore),
                );
            } catch (BlueprintException $exception) {
                $this->components->warn('Database tables were not rebuilt: '.$exception->getMessage());
                $desired = [];
            }

            $toRebuild = $this->option('keep-table')
                ? array_diff_key($affected, array_flip($owned))
                : $affected;
            $restoreTables = array_values(array_intersect(
                array_keys($affected),
                array_keys($desired),
            ));

            if ($this->option('keep-table')) {
                $keptMigrations = $schema->forgetMigrations(array_diff_key($affected, $toRebuild));
            }

            if ($toRebuild !== [] && $desired !== []) {
                $rebuilt = $schema->rebuild($toRebuild, $restoreTables);

                if ($rebuilt['migrate']['code'] !== 0) {
                    $this->components->warn('Table recreation finished with errors: '.$rebuilt['migrate']['output']);
                }
            }
        }

        $dropped = $rebuilt['dropped'];

        if ($blueprint !== null) {
            $this->line("✂ removed blueprint {$blueprint}");
        }

        $this->line("✂ removed {$files} generated file(s) and {$backups} backup(s)");
        $this->line("✂ removed {$pruned} reference(s) from blueprints and {$paths['blueprint']}");

        if ($dropped !== []) {
            $this->line('✂ dropped tables: '.implode(', ', $dropped));
        }

        if ($this->option('keep-table') && $owned !== []) {
            $this->line('↻ kept tables: '.implode(', ', $owned));
        }

        if ($rebuilt['restored'] > 0) {
            $this->line("↻ preserved {$rebuilt['restored']} row(s) in dependent tables");
        }

        $migrations = $rebuilt['migrations'] + $keptMigrations;

        if ($migrations > 0) {
            $this->line("✂ removed {$migrations} migration record(s)");
        }

        if ($permissionRows > 0) {
            $this->line("✂ removed {$permissionRows} permission row(s) and their pivot references");
        }

        if ($rebuilt['caches'] !== []) {
            $this->line('↻ cleared caches: '.implode(', ', $rebuilt['caches']));
        }

        if ($regenerated !== null) {
            $this->line(sprintf(
                '↻ regenerated project and dependent files — %d updated, %d skipped, %d conflict(s).',
                count($regenerated->updated),
                count($regenerated->skipped),
                count($regenerated->conflicts),
            ));
        }

        $this->components->info("Deleted module [{$studly}].");

        return self::SUCCESS;
    }

    protected function deleteBlueprint(string $studly, string $modulesDir): ?string
    {
        $directory = base_path($modulesDir);

        foreach (array_merge(glob($directory.'/*.yaml') ?: [], glob($directory.'/*.yml') ?: []) as $file) {
            $raw = Yaml::parseFile($file);

            if (is_array($raw) && Str::studly(strval($raw['module'] ?? '')) === $studly) {
                @unlink($file);

                return $this->relative($file);
            }
        }

        $canonical = $directory.DIRECTORY_SEPARATOR.Str::snake($studly).'.yaml';

        if (is_file($canonical)) {
            @unlink($canonical);

            return $this->relative($canonical);
        }

        return null;
    }

    /**
     * Remove reports, calendar sources and any other list item that points at
     * the deleted module while preserving unrelated project keys.
     */
    protected function pruneProjectReferences(string $studly, string $blueprintFile): int
    {
        $path = base_path($blueprintFile);

        if (! is_file($path)) {
            return 0;
        }

        $raw = Yaml::parseFile($path);

        if (! is_array($raw)) {
            return 0;
        }

        $pruned = 0;
        $clean = $this->pruneArray($raw, $studly, $pruned);

        if ($pruned > 0) {
            $this->dumpYaml($path, $clean);
        }

        return $pruned;
    }

    /**
     * Remove relations in the remaining blueprints that point at the module
     * being deleted. Their generated code and tables are rebuilt afterwards.
     */
    protected function pruneRelations(string $studly, string $modulesDir): int
    {
        $directory = base_path($modulesDir);
        $pruned = 0;

        foreach (array_merge(glob($directory.'/*.yaml') ?: [], glob($directory.'/*.yml') ?: []) as $file) {
            $raw = Yaml::parseFile($file);

            if (! is_array($raw) || ! isset($raw['relations']) || ! is_array($raw['relations'])) {
                continue;
            }

            $relations = [];
            $removed = 0;

            foreach ($raw['relations'] as $relation) {
                if (is_array($relation) && $this->isModuleReference($relation['related'] ?? null, $studly)) {
                    $removed++;

                    continue;
                }

                $relations[] = $relation;
            }

            if ($removed === 0) {
                continue;
            }

            if ($relations === []) {
                unset($raw['relations']);
            } else {
                $raw['relations'] = $relations;
            }

            $this->dumpYaml($file, $raw);
            $pruned += $removed;
        }

        return $pruned;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function dumpYaml(string $path, array $data): void
    {
        $writer = class_exists(YamlWriter::class) ? new YamlWriter : null;

        file_put_contents($path, $writer !== null
            ? $writer->dump($data)
            : Yaml::dump($data, 6, 2));
    }

    protected function pruneArray(mixed $value, string $studly, int &$pruned): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (array_is_list($value)) {
            $items = [];

            foreach ($value as $item) {
                if (is_array($item) && $this->isModuleReference($item['module'] ?? null, $studly)) {
                    $pruned++;

                    continue;
                }

                $items[] = $this->pruneArray($item, $studly, $pruned);
            }

            return $items;
        }

        foreach ($value as $key => $item) {
            $value[$key] = $this->pruneArray($item, $studly, $pruned);
        }

        return $value;
    }

    protected function isModuleReference(mixed $module, string $studly): bool
    {
        return is_string($module) && Str::studly($module) === $studly;
    }

    /**
     * @param  array<string, array{class: string, hash: string, module: string|null}>  $manifestFiles
     * @return array{int, int}
     */
    protected function removeGeneratedFiles(array &$manifestFiles, string $tag): array
    {
        $files = 0;
        $backups = 0;

        foreach ($manifestFiles as $path => $entry) {
            $module = Str::lower(Str::studly(strval($entry['module'] ?? '')));

            if ($module !== $tag) {
                continue;
            }

            $target = base_path(strval($path));

            if (is_file($target)) {
                @unlink($target);
                $files++;
            }

            if (is_file($target.'.bak')) {
                @unlink($target.'.bak');
                $backups++;
            }

            unset($manifestFiles[$path]);
        }

        return [$files, $backups];
    }

    /**
     * @return list<string>
     */
    protected function permissionNamesFor(?ResolvedModule $resolved): array
    {
        if ($resolved === null) {
            return [];
        }

        $prefix = Str::snake($resolved->module);

        return array_map(
            static fn (string $ability): string => $prefix.'.'.$ability,
            $resolved->permissions,
        );
    }

    /**
     * @param  list<string>  $permissions
     */
    protected function deletePermissions(array $permissions): int
    {
        if ($permissions === []) {
            return 0;
        }

        try {
            /** @var array<string, string> $tables */
            $tables = config('permission.table_names', []);
            $permissionTable = strval($tables['permissions'] ?? 'permissions');
            $pivotTables = array_filter([
                strval($tables['model_has_permissions'] ?? 'model_has_permissions'),
                strval($tables['role_has_permissions'] ?? 'role_has_permissions'),
            ]);

            if (! Schema::hasTable($permissionTable)) {
                return 0;
            }

            $ids = DB::table($permissionTable)->whereIn('name', $permissions)->pluck('id')->all();

            foreach ($pivotTables as $pivot) {
                if (Schema::hasTable($pivot)) {
                    DB::table($pivot)->whereIn('permission_id', $ids)->delete();
                }
            }

            return DB::table($permissionTable)->whereIn('name', $permissions)->delete();
        } catch (Throwable $exception) {
            $this->components->warn('Could not clean permission rows: '.$exception->getMessage());

            return 0;
        }
    }

    /**
     * @param  array{blueprint: string, modules: string, manifest: string}  $paths
     * @param  list<string>  $tags
     */
    protected function regenerateProjectFiles(StackRegistry $stacks, ManifestStore $manifest, array $paths, array $tags = []): ?GenerationResult
    {
        $generator = $this->makeGenerator(base_path(), $paths['blueprint'], $paths['modules']);

        try {
            [$config, $modules] = $generator->load();
        } catch (BlueprintException $exception) {
            $this->components->warn('Project files were not regenerated: '.$exception->getMessage());

            return null;
        }

        if (! $stacks->has($config->stack)) {
            $this->components->warn("Stack [{$config->stack}] is not installed; project files were not regenerated.");

            return null;
        }

        // Project-level files plus modules whose relations pointed at the
        // deleted one. Other modules keep their generated code and manual
        // edits untouched.
        $operations = array_values(array_filter(
            $generator->plan($config, $modules, null, $manifest),
            static fn ($operation): bool => $operation->module === null
                || in_array($operation->module, $tags, true),
        ));

        return $generator->execute(
            base_path(),
            $stacks->get($config->stack),
            $operations,
            $manifest,
            true,
        );
    }

    protected function relative(string $path): string
    {
        return str_replace(base_path().DIRECTORY_SEPARATOR, '', $path);
    }
}
