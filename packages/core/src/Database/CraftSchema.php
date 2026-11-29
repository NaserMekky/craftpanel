<?php

namespace CraftPanel\Database;

use CraftPanel\Plan\FileOperation;
use CraftPanel\Resolve\ResolvedModule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\Console\Output\BufferedOutput;
use Throwable;

/**
 * Applies the schema described by the generated migrations without requiring
 * hand-written SQL. All destructive operations disable foreign keys and are
 * scoped to the tables CraftPanel owns.
 */
final class CraftSchema
{
    /**
     * @param  list<FileOperation>  $operations
     * @return array<string, array{table: string, path: string, module: string|null, dependsOn: list<string>}>
     */
    public function tablesFromOperations(array $operations): array
    {
        $tables = [];

        foreach ($operations as $operation) {
            if (! str_starts_with($operation->path, 'database/migrations/')) {
                continue;
            }

            $table = $this->tableFromPath($operation->path);

            if ($table === null) {
                continue;
            }

            $code = strval($operation->data['columns'] ?? '')."\n".strval($operation->data['lines'] ?? '');

            preg_match_all("/->constrained\\('([^']+)'\\)/", $code, $matches);

            $tables[$table] = [
                'table' => $table,
                'path' => $operation->path,
                'module' => $operation->module,
                'dependsOn' => array_values(array_unique($matches[1])),
            ];
        }

        return $tables;
    }

    public function tableFromPath(string $path): ?string
    {
        if (preg_match('/_create_(.+)_table\.php$/', str_replace('\\', '/', $path), $matches) === 1) {
            return $matches[1];
        }

        return null;
    }

    /**
     * Tables owned by one module (its table plus every pivot it declares).
     *
     * @return list<string>
     */
    public function tablesForModule(?ResolvedModule $resolved): array
    {
        if ($resolved === null) {
            return [];
        }

        $tables = array_map(
            static fn (array $pivot): string => strval($pivot['table']),
            $resolved->pivotMigrations,
        );

        $tables[] = $resolved->table;

        return array_values(array_unique(array_filter($tables)));
    }

    /**
     * Select the given tables plus every Craft table that has a foreign key
     * to one of them. Dependents must be rebuilt before their parents can be
     * safely dropped or recreated.
     *
     * @param  array<string, array{table: string, path: string, module: string|null, dependsOn: list<string>}>  $tables
     * @param  list<string>  $targets
     * @return array<string, array{table: string, path: string, module: string|null, dependsOn: list<string>}>
     */
    public function selectWithDependents(array $tables, array $targets): array
    {
        $selected = [];
        $queue = array_keys(array_intersect_key($tables, array_flip($targets)));

        while ($queue !== []) {
            $name = array_shift($queue);

            if (isset($selected[$name])) {
                continue;
            }

            $selected[$name] = $tables[$name];

            foreach ($tables as $candidate => $definition) {
                if (in_array($name, $definition['dependsOn'], true)) {
                    $queue[] = $candidate;
                }
            }
        }

        return $selected;
    }

    /**
     * Craft-generated migrations that are still tracked but no longer part of
     * the blueprint (for example after a table rename).
     *
     * @param  array<string, array{table: string, path: string, module: string|null, dependsOn: list<string>}>  $desired
     * @param  array<string, array{class: string, hash: string, module: string|null}>  $manifestFiles
     * @return array<string, array{table: string, path: string, module: string|null, dependsOn: list<string>}>
     */
    public function orphansFromManifest(array $desired, array $manifestFiles): array
    {
        $orphans = [];

        foreach ($manifestFiles as $path => $entry) {
            if (! str_starts_with(strval($path), 'database/migrations/') || ($entry['module'] ?? null) === null) {
                continue;
            }

            $table = $this->tableFromPath(strval($path));

            if ($table === null || isset($desired[$table])) {
                continue;
            }

            $orphans[$table] = [
                'table' => $table,
                'path' => strval($path),
                'module' => $entry['module'],
                'dependsOn' => [],
            ];
        }

        return $orphans;
    }

    /**
     * Parents first, so create migrations and data restores can run in order.
     *
     * @param  array<string, array{table: string, path: string, module: string|null, dependsOn: list<string>}>  $tables
     * @return list<array{table: string, path: string, module: string|null, dependsOn: list<string>}>
     */
    public function creationOrder(array $tables): array
    {
        $ordered = [];
        $visiting = [];

        $visit = function (string $name) use (&$visit, &$ordered, &$visiting, $tables): void {
            if (isset($ordered[$name]) || isset($visiting[$name])) {
                return;
            }

            $visiting[$name] = true;

            foreach ($tables[$name]['dependsOn'] as $dependency) {
                if (isset($tables[$dependency])) {
                    $visit($dependency);
                }
            }

            unset($visiting[$name]);
            $ordered[$name] = $tables[$name];
        };

        foreach (array_keys($tables) as $name) {
            $visit($name);
        }

        return array_values($ordered);
    }

    /**
     * @param  array<string, array{table: string, path: string, module: string|null, dependsOn: list<string>}>  $tables
     * @return list<string>
     */
    public function drop(array $tables): array
    {
        $dropped = [];

        Schema::disableForeignKeyConstraints();

        try {
            foreach (array_reverse($this->creationOrder($tables)) as $table) {
                if (! Schema::hasTable($table['table'])) {
                    continue;
                }

                Schema::drop($table['table']);
                $dropped[] = $table['table'];
            }
        } finally {
            Schema::enableForeignKeyConstraints();
        }

        return $dropped;
    }

    /**
     * @param  array<string, array{table: string, path: string, module: string|null, dependsOn: list<string>}>  $tables
     */
    public function forgetMigrations(array $tables): int
    {
        $names = array_values(array_unique(array_map(
            static fn (array $table): string => basename($table['path'], '.php'),
            $tables,
        )));

        if ($names === []) {
            return 0;
        }

        try {
            $configured = config('database.migrations.table', 'migrations');
            $table = is_string($configured) ? $configured : 'migrations';

            if (! Schema::hasTable($table)) {
                return 0;
            }

            return DB::table($table)->whereIn('migration', $names)->delete();
        } catch (Throwable) {
            return 0;
        }
    }

    /**
     * @param  array<string, array{table: string, path: string, module: string|null, dependsOn: list<string>}>  $tables
     * @return array<string, list<array<string, mixed>>>
     */
    public function snapshotRows(array $tables): array
    {
        $rows = [];

        foreach ($tables as $table) {
            if (! Schema::hasTable($table['table'])) {
                continue;
            }

            $rows[$table['table']] = DB::table($table['table'])
                ->get()
                ->map(static fn (object $row): array => (array) $row)
                ->all();
        }

        return $rows;
    }

    /**
     * Restore only rows whose table still exists in the new blueprint and only
     * into columns the new table actually has. Rows for dropped columns are
     * discarded instead of failing the whole rebuild.
     *
     * @param  array<string, array{table: string, path: string, module: string|null, dependsOn: list<string>}>  $tables
     * @param  array<string, list<array<string, mixed>>>  $rows
     * @param  list<string>  $restoreTables
     */
    public function restoreRows(array $tables, array $rows, array $restoreTables): int
    {
        $restored = 0;

        Schema::disableForeignKeyConstraints();

        try {
            foreach ($this->creationOrder($tables) as $table) {
                $name = $table['table'];

                if (! in_array($name, $restoreTables, true)
                    || ! isset($rows[$name])
                    || ! Schema::hasTable($name)) {
                    continue;
                }

                $columns = array_flip(Schema::getColumnListing($name));

                foreach (array_chunk($rows[$name], 200) as $chunk) {
                    $insert = [];

                    foreach ($chunk as $row) {
                        $filtered = array_intersect_key($row, $columns);

                        if ($filtered !== []) {
                            $insert[] = $filtered;
                        }
                    }

                    if ($insert !== []) {
                        DB::table($name)->insert($insert);
                        $restored += count($insert);
                    }
                }
            }
        } finally {
            Schema::enableForeignKeyConstraints();
        }

        return $restored;
    }

    /**
     * Re-run only the migrations for the tables being rebuilt. Unrelated
     * pending migrations are left alone.
     *
     * @param  array<string, array{table: string, path: string, module: string|null, dependsOn: list<string>}>  $tables
     * @return array{code: int, output: string, paths: list<string>}
     */
    public function runMigrations(array $tables): array
    {
        $paths = [];

        foreach ($tables as $table) {
            if (is_file(base_path($table['path']))) {
                $paths[] = $table['path'];
            }
        }

        $paths = array_values(array_unique($paths));

        if ($paths === []) {
            return ['code' => 0, 'output' => '', 'paths' => []];
        }

        // Laravel's --path option points at directories. Stage only the
        // selected create migrations in a private directory so unrelated
        // pending migrations are never pulled into a rebuild.
        $staging = sys_get_temp_dir().DIRECTORY_SEPARATOR.'craftpanel-schema-'.bin2hex(random_bytes(6));

        @mkdir($staging, 0755, true);

        foreach ($paths as $path) {
            copy(base_path($path), $staging.DIRECTORY_SEPARATOR.basename($path));
        }

        try {
            $output = new BufferedOutput;
            $code = Artisan::call('migrate', [
                '--path' => [$staging],
                '--realpath' => true,
                '--force' => true,
            ], $output);

            return ['code' => $code, 'output' => trim($output->fetch()), 'paths' => $paths];
        } finally {
            File::deleteDirectory($staging);
        }
    }

    /**
     * @return array{code: int, output: string}|null
     */
    public function reseedPermissions(): ?array
    {
        $names = config('permission.table_names', []);
        $names = is_array($names) ? $names : [];
        $permissionsTable = strval($names['permissions'] ?? 'permissions');
        $rolesTable = strval($names['roles'] ?? 'roles');
        $seeder = base_path('database/seeders/CraftPermissionsSeeder.php');

        if (! is_file($seeder)
            || ! Schema::hasTable($permissionsTable)
            || ! Schema::hasTable($rolesTable)
            || ! Schema::hasColumn($permissionsTable, 'guard_name')) {
            return null;
        }

        $output = new BufferedOutput;
        $code = Artisan::call('db:seed', [
            '--class' => 'CraftPermissionsSeeder',
            '--force' => true,
        ], $output);

        return ['code' => $code, 'output' => trim($output->fetch())];
    }

    /**
     * @return list<string>
     */
    public function clearCaches(): array
    {
        $commands = ['route:clear', 'config:clear', 'view:clear', 'permission:cache-reset'];
        $cleared = [];

        foreach ($commands as $command) {
            try {
                Artisan::call($command, [], new BufferedOutput);
                $cleared[] = $command;
            } catch (Throwable) {
                // Optional commands (Spatie) are simply absent in lean apps.
            }
        }

        if (class_exists(PermissionRegistrar::class)) {
            try {
                app(PermissionRegistrar::class)->forgetCachedPermissions();
            } catch (Throwable) {
                // Permission tables may not be installed yet.
            }
        }

        return $cleared;
    }

    /**
     * Drop, recreate and restore common columns in one step.
     *
     * @param  array<string, array{table: string, path: string, module: string|null, dependsOn: list<string>}>  $tables
     * @param  list<string>  $restoreTables
     * @return array{dropped: list<string>, migrations: int, migrate: array{code: int, output: string, paths: list<string>}, restored: int, seeded: array{code: int, output: string}|null, caches: list<string>}
     */
    public function rebuild(array $tables, array $restoreTables, bool $keepData = true): array
    {
        $rows = $keepData ? $this->snapshotRows($tables) : [];
        $dropped = $this->drop($tables);
        $migrations = $this->forgetMigrations($tables);

        $recreate = array_filter(
            $tables,
            static fn (array $table): bool => in_array($table['table'], $restoreTables, true),
        );

        $migrate = $this->runMigrations($recreate);
        $restored = $keepData ? $this->restoreRows($recreate, $rows, $restoreTables) : 0;
        $seeded = $this->reseedPermissions();
        $caches = $this->clearCaches();

        return [
            'dropped' => $dropped,
            'migrations' => $migrations,
            'migrate' => $migrate,
            'restored' => $restored,
            'seeded' => $seeded,
            'caches' => $caches,
        ];
    }
}
