<?php

namespace CraftPanel\Commands;

use CraftPanel\Blueprint\BlueprintException;
use CraftPanel\Builder\Blueprint\YamlWriter;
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

    public function handle(StackRegistry $stacks): int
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
        $tables = $this->tablesFor($resolved);
        $permissions = $this->permissionNamesFor($resolved);

        $tableList = $tables === [] ? 'no tables' : implode(', ', $tables);

        if (! $this->option('force') && ! $this->confirm(
            "Delete the {$studly} blueprint, generated files, sidebar links and permissions? Database tables: {$tableList}",
            false,
        )) {
            $this->components->info('Nothing deleted.');

            return self::SUCCESS;
        }

        $blueprint = $this->deleteBlueprint($studly, $paths['modules']);
        $pruned = $this->pruneProjectReferences($studly, $paths['blueprint']);

        [$files, $backups] = $this->removeGeneratedFiles($manifest['files'], $tag);

        // Persist the trimmed manifest first: regeneration merges from it, so
        // skipped project files must not resurrect entries for the dead module.
        $manifestStore->write($manifest['stack'], $manifest['theme'], $manifest['files']);

        $dropped = $this->option('keep-table') ? [] : $this->dropTables($tables);
        $permissionRows = $this->deletePermissions($permissions);
        $regenerated = $this->regenerateProjectFiles($stacks, $manifestStore, $paths);

        if ($blueprint !== null) {
            $this->line("✂ removed blueprint {$blueprint}");
        }

        $this->line("✂ removed {$files} generated file(s) and {$backups} backup(s)");
        $this->line("✂ removed {$pruned} reference(s) from {$paths['blueprint']}");

        if ($dropped !== []) {
            $this->line('✂ dropped tables: '.implode(', ', $dropped));
        }

        if ($permissionRows > 0) {
            $this->line("✂ removed {$permissionRows} permission row(s) and their pivot references");
        }

        if ($regenerated !== null) {
            $this->line(sprintf(
                '↻ regenerated project files — %d updated, %d skipped, %d conflict(s).',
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
            $writer = class_exists(YamlWriter::class)
                ? new YamlWriter
                : null;

            file_put_contents($path, $writer !== null
                ? $writer->dump($clean)
                : Yaml::dump($clean, 6, 2));
        }

        return $pruned;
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
    protected function tablesFor(?ResolvedModule $resolved): array
    {
        if ($resolved === null) {
            return [];
        }

        $tables = array_map(
            static fn (array $pivot): string => strval($pivot['table']),
            $resolved->pivotMigrations,
        );

        $tables[] = $resolved->table;

        // Pivot tables carry the foreign keys, so they must go first.
        return array_values(array_unique(array_filter($tables)));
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
     * @param  list<string>  $tables
     * @return list<string>
     */
    protected function dropTables(array $tables): array
    {
        $dropped = [];

        foreach ($tables as $table) {
            try {
                if (! Schema::hasTable($table)) {
                    continue;
                }

                Schema::drop($table);
                $dropped[] = $table;
            } catch (Throwable $exception) {
                $this->components->warn("Could not drop [{$table}]: ".$exception->getMessage());
            }
        }

        return $dropped;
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
     */
    protected function regenerateProjectFiles(StackRegistry $stacks, ManifestStore $manifest, array $paths): ?GenerationResult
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

        // Only project-level files: the remaining modules' generated code is
        // left untouched, including their manual edits.
        $operations = array_values(array_filter(
            $generator->plan($config, $modules, null, $manifest),
            static fn ($operation): bool => $operation->module === null,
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
