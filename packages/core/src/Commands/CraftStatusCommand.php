<?php

namespace CraftPanel\Commands;

use CraftPanel\Blueprint\BlueprintException;
use CraftPanel\Diagnostics\ProjectInspector;
use CraftPanel\Manifest\ManifestStore;
use CraftPanel\Plan\FileOperation;
use CraftPanel\Render\ProtectedRegions;
use CraftPanel\Render\StubRenderer;
use CraftPanel\Support\StackRegistry;

final class CraftStatusCommand extends CraftCommand
{
    protected $signature = 'craft:status
        {--json : Output the status as machine-readable JSON}';

    protected $description = 'Show panel health: modules, last generation, manual edits and pending changes';

    public function handle(StackRegistry $stacks, ProjectInspector $inspector): int
    {
        $paths = $this->craftPaths();

        $generator = $this->makeGenerator(base_path(), $paths['blueprint'], $paths['modules']);

        try {
            [$config, $modules] = $generator->load();
        } catch (BlueprintException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        if (! $stacks->has($config->stack)) {
            $this->components->error(
                "Stack [{$config->stack}] is not installed. Available: ".implode(', ', $stacks->names()).'.',
            );

            return self::FAILURE;
        }

        $manifest = $this->manifestStore();
        $state = $manifest->read();
        $resolved = $generator->resolve($modules);
        $stack = $stacks->get($config->stack);

        $report = [
            'blueprint' => $paths['blueprint'],
            'stack' => $config->stack,
            'generated_stack' => $state['stack'],
            'theme' => $config->theme,
            'generated_theme' => $state['theme'],
            'generated_at' => $state['generated_at'],
            'tracked_files' => count($state['files']),
            'modules' => [],
            'conflicts' => [],
            'missing' => [],
            'pending' => [],
            'orphans' => [],
        ];

        $statuses = [];
        $tracked = [];

        foreach ($state['files'] as $path => $entry) {
            $module = $entry['module'] ?? null;

            if ($module !== null) {
                $tracked[$module] = ($tracked[$module] ?? 0) + 1;
            }
        }

        $renderer = new StubRenderer;

        foreach ($generator->plan($config, $modules, null, $manifest) as $operation) {
            if ($operation->classification === FileOperation::USER_OWNED) {
                continue;
            }

            $entry = $state['files'][$operation->path] ?? null;
            $target = base_path($operation->path);
            $module = $operation->module;

            $stub = str_starts_with($operation->stub, '/') || is_file($operation->stub)
                ? $operation->stub
                : $stack->stubPath().DIRECTORY_SEPARATOR.$operation->stub;

            $rendered = $renderer->render(
                $stub,
                $operation->data,
            );

            $normalize = $operation->classification === FileOperation::HYBRID;

            $expectedHash = ManifestStore::hashContent(
                $normalize ? ProtectedRegions::normalize($rendered) : $rendered,
            );

            if (! is_file($target)) {
                $report['missing'][] = ['path' => $operation->path, 'module' => $module];
                $this->bump($statuses, $module, 'missing');

                continue;
            }

            $current = (string) file_get_contents($target);

            $currentHash = ManifestStore::hashContent(
                $normalize ? ProtectedRegions::normalize($current) : $current,
            );

            if ($entry !== null && $currentHash !== $entry['hash']) {
                $report['conflicts'][] = ['path' => $operation->path, 'module' => $module];
                $this->bump($statuses, $module, 'conflict');

                continue;
            }

            if ($entry === null || $expectedHash !== $entry['hash']) {
                $report['pending'][] = ['path' => $operation->path, 'module' => $module];
                $this->bump($statuses, $module, 'pending');

                continue;
            }

            $this->bump($statuses, $module, 'clean');
        }

        $knownModules = array_map(
            static fn ($module): string => strtolower($module->module),
            array_values($resolved),
        );

        foreach ($state['files'] as $path => $entry) {
            $module = $entry['module'] ?? null;

            if ($module === null || in_array($module, $knownModules, true)) {
                continue;
            }

            $report['orphans'][] = ['path' => $path, 'module' => $module];
        }

        foreach ($resolved as $module) {
            $name = $module->module;

            $report['modules'][] = [
                'name' => $name,
                'table' => $module->table,
                'permissions' => $module->permissions,
                'relations' => count($module->belongsTo)
                    + count($module->belongsToMany)
                    + count($module->hasMany)
                    + count($module->morphMany)
                    + count($module->morphTo),
                'soft_deletes' => $module->softDeletes,
                'files' => $tracked[strtolower($name)] ?? 0,
                'status' => $this->worst($statuses[$name] ?? []),
            ];
        }

        $report['diagnostics'] = $inspector->inspect($config, $state, $report);

        if ($this->option('json')) {
            $this->line(json_encode(
                $report,
                JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
            ));

            return self::SUCCESS;
        }

        $this->renderHuman($report);

        return self::SUCCESS;
    }

    /**
     * @param  array<string, list<string>>  $statuses
     */
    protected function bump(array &$statuses, ?string $module, string $status): void
    {
        if ($module === null) {
            return;
        }

        $statuses[$module][] = $status;
    }

    /**
     * @param  list<string>  $statuses
     */
    protected function worst(array $statuses): string
    {
        foreach (['conflict', 'missing', 'pending'] as $status) {
            if (in_array($status, $statuses, true)) {
                return $status;
            }
        }

        return 'clean';
    }

    /**
     * @param  array<string, mixed>  $report
     */
    protected function renderHuman(array $report): void
    {
        $this->components->info('CraftPanel status');

        $stackMatches = $report['generated_stack'] === ''
            || $report['generated_stack'] === $report['stack'];

        $stack = (string) $report['stack'];

        if (! $stackMatches) {
            $stack .= ' (generated with: '.$report['generated_stack'].' — regenerate)';
        }

        $diagnostics = (array) ($report['diagnostics'] ?? []);
        $settings = (array) ($diagnostics['settings'] ?? []);
        $published = (array) ($diagnostics['published'] ?? []);
        $activeTheme = (array) ($published['theme'] ?? []);
        $detectedTheme = strval($activeTheme['detected'] ?? 'unknown');
        $themeLine = strval($report['theme']);

        if ($detectedTheme !== $themeLine) {
            $themeLine .= ' (published: '.$detectedTheme.')';
        }

        $this->table(['Setting', 'Value'], [
            ['Blueprint', strval($report['blueprint'])],
            ['Modules', (string) count($report['modules'])],
            ['Stack', $stack],
            ['Theme', $themeLine],
            ['Table engine', strval($settings['tables_engine'] ?? 'builtin')],
            ['Last generated', strval($report['generated_at']) !== '' ? strval($report['generated_at']) : 'never'],
            ['Tracked files', (string) $report['tracked_files']],
        ]);

        $this->checks((array) ($diagnostics['checks'] ?? []));

        $this->table(
            ['Module', 'Files', 'Permissions', 'Relations', 'Soft deletes', 'Status'],
            array_map(static fn (array $module): array => [
                $module['name'],
                (string) $module['files'],
                (string) count($module['permissions']),
                (string) $module['relations'],
                $module['soft_deletes'] ? 'yes' : 'no',
                $module['status'],
            ], $report['modules']),
        );

        $this->section('Manual edits (conflicts)', $report['conflicts']);

        $this->section('Missing files', $report['missing']);

        $this->section('Pending blueprint changes', $report['pending']);

        $this->section('Orphaned files (module removed from blueprints)', $report['orphans']);

        $conflicts = count($report['conflicts']);
        $missing = count($report['missing']);
        $pending = count($report['pending']);
        $orphans = count($report['orphans']);

        if ($conflicts + $missing + $pending + $orphans === 0 && $stackMatches) {
            $this->components->info('Everything is up to date.');

            return;
        }

        $this->newLine();
        $this->line('Next steps:');

        if ($pending > 0 || $missing > 0) {
            $this->line('  php artisan craft:generate');
        }

        if ($conflicts > 0) {
            $this->line('  php artisan craft:generate --force   # keeps a .bak backup of each manual edit');
        }

        if ($orphans > 0) {
            $modules = array_values(array_unique(array_column($report['orphans'], 'module')));
            $this->line('  php artisan craft:rollback {'.implode('|', $modules).'}   # remove files for deleted modules');
        }
    }

    /**
     * @param  list<array<string, mixed>>  $checks
     */
    protected function checks(array $checks): void
    {
        if ($checks === []) {
            return;
        }

        $this->newLine();
        $this->components->info('Checks (what is actually active)');

        $this->table(
            ['Check', 'Expected / actual', 'State', 'Where', 'Fix'],
            array_map(static fn (array $check): array => [
                strval($check['label'] ?? ''),
                strval($check['expected'] ?? '').' / '.strval($check['actual'] ?? ''),
                ($check['ok'] ?? false) === true
                    ? 'ok'
                    : strtoupper(strval($check['severity'] ?? 'warning')),
                strtoupper(strval($check['where'] ?? 'terminal')),
                ($check['ok'] ?? false) === true ? '—' : strval($check['fix'] ?? ''),
            ], $checks),
        );
    }

    /**
     * @param  list<array{path: string, module: string|null}>  $rows
     */
    protected function section(string $title, array $rows): void
    {
        if ($rows === []) {
            return;
        }

        $this->newLine();
        $this->components->warn($title);

        $this->table(
            ['File', 'Module'],
            array_map(static fn (array $row): array => [
                $row['path'],
                $row['module'] ?? '—',
            ], $rows),
        );
    }
}
