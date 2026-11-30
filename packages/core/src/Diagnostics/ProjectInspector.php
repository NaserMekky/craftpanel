<?php

namespace CraftPanel\Diagnostics;

use CraftPanel\Definitions\ProjectConfig;
use CraftPanel\Support\DataTableConfig;
use CraftPanel\Support\StackRegistry;

/**
 * Reads the *actual* state of a generated project: blueprint settings,
 * installed stacks, published theme files, Vite inputs and generated-file
 * health. Both `craft:status` and the UI Builder status screen use it, so the
 * CLI and the browser never disagree about what is active.
 */
final class ProjectInspector
{
    private const THEME_FILES = [
        'layout' => 'views/craft/layouts/app.blade.php',
        'css' => 'css/craft.css',
        'js' => 'js/craft.js',
    ];

    public function __construct(
        private readonly StackRegistry $stacks,
    ) {}

    /**
     * @param  array<string, mixed>  $manifestState
     * @param  array<string, mixed>  $statusReport
     * @return array<string, mixed>
     */
    public function inspect(ProjectConfig $config, array $manifestState, array $statusReport = []): array
    {
        $environment = $this->environment();
        $published = $this->published($config);

        return [
            'settings' => $this->settings($config),
            'installed_stacks' => $this->stacks->names(),
            'environment' => $environment,
            'published' => $published,
            'checks' => $this->checks($config, $manifestState, $statusReport, $environment, $published),
            'capabilities' => $this->capabilities(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function settings(ProjectConfig $config): array
    {
        $pro = $config->raw['pro'] ?? [];

        return [
            'name' => $config->name,
            'blueprint' => strval(config('craft.paths.blueprint', 'craft.yaml')),
            'stack' => $config->stack,
            'theme' => $config->theme,
            'locales' => $config->locales,
            'default_locale' => $config->defaultLocale,
            'tables_engine' => DataTableConfig::engine($config),
            'tables' => DataTableConfig::raw($config),
            'pro_enabled' => is_array($pro) && $pro !== [],
            'tenancy_enabled' => is_array($pro) && filter_var(
                $pro['tenancy'] ?? false,
                FILTER_VALIDATE_BOOL,
                FILTER_NULL_ON_FAILURE,
            ) === true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function environment(): array
    {
        $providers = config('app.providers', []);
        $providerText = is_array($providers)
            ? implode("\n", array_map('strval', $providers))
            : strval($providers);

        $providersFile = base_path('bootstrap/providers.php');

        if (is_file($providersFile)) {
            $providerText .= "\n".(string) file_get_contents($providersFile);
        }

        $builderEnabled = config('craft.builder.enabled');
        $builderEnabled = $builderEnabled === null
            ? app()->environment('local')
            : filter_var($builderEnabled, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) === true;

        $builderPath = trim(strval(config('craft.builder.path', 'craft-builder')), '/');

        return [
            'php' => PHP_VERSION,
            'laravel' => strval(app()->version()),
            'app_env' => app()->environment(),
            'builder_enabled' => $builderEnabled,
            'builder_path' => $builderPath,
            'builder_url' => '/'.$builderPath,
            'provider_file' => is_file(app_path('Providers/CraftPanelServiceProvider.php')),
            'provider_registered' => str_contains($providerText, 'CraftPanelServiceProvider'),
            'route_files' => count(glob(base_path('routes/craft/*.php')) ?: []),
            'api_route_files' => count(glob(base_path('routes/api-craft/*.php')) ?: []),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function published(ProjectConfig $config): array
    {
        $visual = in_array($config->stack, ['livewire', 'blade'], true);
        $datatablesEnabled = DataTableConfig::enabled($config);

        return [
            'theme' => $this->theme($config->theme),
            'vite' => $this->vite($visual),
            'tailwind' => $this->tailwind($visual),
            'visual_stack' => $visual,
            'assets' => [
                'adminlte4' => is_dir(public_path('vendor/craft/adminlte4')),
            ],
            'datatables' => [
                'enabled' => $datatablesEnabled,
                'ignored' => ! $visual && DataTableConfig::engine($config) === DataTableConfig::ENGINE_DATATABLES,
                'partial' => is_file(resource_path('views/craft/partials/datatables-assets.blade.php')),
                'js' => is_file(public_path('vendor/craft/datatables/dataTables.min.js')),
                'css' => is_file(public_path('vendor/craft/datatables/dataTables.min.css')),
                'license' => is_file(public_path('vendor/craft/datatables/LICENSE.txt')),
            ],
            'storage_link' => is_link(public_path('storage')),
        ];
    }

    /**
     * Detect which bundled theme is actually published, independently of the
     * value in craft.yaml. Byte-identical files win; otherwise the theme
     * comment in craft.css and published static assets are used as evidence.
     *
     * @return array<string, mixed>
     */
    private function theme(string $expected): array
    {
        $files = [
            'layout' => resource_path('views/craft/layouts/app.blade.php'),
            'css' => resource_path('css/craft.css'),
            'js' => resource_path('js/craft.js'),
        ];

        $roots = $this->themeRoots($expected);
        $scores = [];
        $evidence = [];

        foreach ($roots as $name => $root) {
            $compared = 0;
            $same = 0;

            foreach (self::THEME_FILES as $key => $relative) {
                $source = $root.'/'.$relative;
                $target = $files[$key];

                if (! is_file($source) || ! is_file($target)) {
                    continue;
                }

                $compared++;
                $sourceHash = hash_file('sha256', $source);
                $targetHash = hash_file('sha256', $target);

                if ($sourceHash !== false && $sourceHash === $targetHash) {
                    $same++;
                    $evidence[] = $key.' matches bundled '.$name;
                }
            }

            if ($compared > 0) {
                $scores[$name] = ['compared' => $compared, 'same' => $same];
            }
        }

        $exact = [];

        foreach ($scores as $name => $score) {
            if ($score['same'] === $score['compared']) {
                $exact[] = strval($name);
            }
        }

        $detected = $exact[0] ?? 'unknown';

        if ($detected !== 'unknown') {
            $evidence = array_values(array_filter(
                $evidence,
                static fn (string $line): bool => str_ends_with($line, 'bundled '.$detected),
            ));
        } else {
            $css = is_file($files['css']) ? (string) file_get_contents($files['css']) : '';

            if (str_contains($css, 'AdminLTE 4 — CraftPanel')) {
                $detected = 'adminlte4';
                $evidence[] = 'AdminLTE marker in resources/css/craft.css';
            } elseif (str_contains($css, 'Asil — CraftPanel')) {
                $detected = 'asil';
                $evidence[] = 'Asil marker in resources/css/craft.css';
            } elseif (is_dir(public_path('vendor/craft/adminlte4'))) {
                $detected = 'adminlte4';
                $evidence[] = 'public/vendor/craft/adminlte4 exists';
            } elseif (is_file($files['layout']) || is_file($files['css']) || is_file($files['js'])) {
                $detected = 'custom';
                $evidence[] = 'published theme files were edited or come from a custom theme';
            } else {
                $detected = 'none';
                $evidence[] = 'no published layout, CSS or JS found';
            }
        }

        return [
            'expected' => $expected,
            'detected' => $detected,
            'matches' => $detected === $expected,
            'customized' => $scores !== [] && $exact === []
                && $this->hasPublishedFiles($files),
            'files' => [
                'layout' => is_file($files['layout']),
                'css' => is_file($files['css']),
                'js' => is_file($files['js']),
            ],
            'evidence' => $evidence,
        ];
    }

    /**
     * @return array<string, string>
     */
    private function themeRoots(string $expected): array
    {
        $root = dirname(__DIR__, 3).'/themes/resources';
        $roots = [];

        foreach (glob($root.'/*', GLOB_ONLYDIR) ?: [] as $directory) {
            $roots[basename($directory)] = $directory;
        }

        if (! isset($roots[$expected]) && is_dir($root.'/'.$expected)) {
            $roots[$expected] = $root.'/'.$expected;
        }

        return $roots;
    }

    /**
     * @param  array<string, string>  $files
     */
    private function hasPublishedFiles(array $files): bool
    {
        foreach ($files as $file) {
            if (is_file($file)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<string, mixed>
     */
    private function vite(bool $visual): array
    {
        $config = null;

        foreach (['vite.config.js', 'vite.config.ts', 'vite.config.mjs', 'vite.config.mts'] as $candidate) {
            if (is_file(base_path($candidate))) {
                $config = $candidate;
                break;
            }
        }

        $contents = $config !== null ? (string) file_get_contents(base_path($config)) : '';

        return [
            'config' => $config,
            'css_input' => str_contains($contents, 'resources/css/craft.css'),
            'js_input' => str_contains($contents, 'resources/js/craft.js'),
            'required' => $visual,
        ];
    }

    /**
     * Tailwind v4 themes need the local @tailwindcss/vite plugin. Without it
     * postcss-import parses tailwindcss/lib/index.js as CSS and the build
     * fails with `Unknown word "use strict"`.
     *
     * @return array<string, mixed>
     */
    private function tailwind(bool $visual): array
    {
        $cssPath = resource_path('css/craft.css');
        $css = is_file($cssPath) ? (string) file_get_contents($cssPath) : '';
        $v4 = str_contains($css, '@import "tailwindcss"') || str_contains($css, "@import 'tailwindcss'");

        $viteConfig = null;

        foreach (['vite.config.js', 'vite.config.ts', 'vite.config.mjs', 'vite.config.mts'] as $candidate) {
            if (is_file(base_path($candidate))) {
                $viteConfig = base_path($candidate);
                break;
            }
        }

        $viteContents = $viteConfig !== null ? (string) file_get_contents($viteConfig) : '';

        $package = base_path('package.json');
        $decoded = is_file($package) ? json_decode((string) file_get_contents($package), true) : [];
        $dev = is_array($decoded) && is_array($decoded['devDependencies'] ?? null)
            ? $decoded['devDependencies']
            : [];
        $tailwindVersion = strval($dev['tailwindcss'] ?? '');

        return [
            'v4_css' => $v4,
            'vite_plugin' => (bool) preg_match('/\btailwindcss\s*\(/', $viteContents),
            'package_v4' => $tailwindVersion === ''
                ? false
                : (bool) preg_match('/(?:^|[\s|,>=~^]*)(?:v)?4(?:\.|$)/', $tailwindVersion),
            'package_plugin' => isset($dev['@tailwindcss/vite']),
            'tailwind_version' => $tailwindVersion === '' ? 'not installed' : $tailwindVersion,
            'required' => $visual && $v4,
        ];
    }

    /**
     * @param  array<string, mixed>  $manifestState
     * @param  array<string, mixed>  $statusReport
     * @param  array<string, mixed>  $environment
     * @param  array<string, mixed>  $published
     * @return list<array<string, mixed>>
     */
    private function checks(
        ProjectConfig $config,
        array $manifestState,
        array $statusReport,
        array $environment,
        array $published,
    ): array {
        $checks = [];

        $installed = $this->stacks->names();
        $stackOk = in_array($config->stack, $installed, true);
        $this->check(
            $checks,
            'stack-installed',
            'Active stack installed',
            $config->stack,
            $installed === [] ? 'none' : implode(', ', $installed),
            $stackOk,
            $stackOk ? 'ok' : 'error',
            'composer require craftpanel/stack-'.$config->stack,
            'terminal',
        );

        $generatedStack = strval($manifestState['stack'] ?? '');
        $stackGenerated = $generatedStack === '' || $generatedStack === $config->stack;
        $this->check(
            $checks,
            'stack-generated',
            'Generated files match the active stack',
            $config->stack,
            $generatedStack === '' ? 'never generated' : $generatedStack,
            $stackGenerated,
            $stackGenerated ? 'ok' : 'warning',
            'php artisan craft:install --stack='.$config->stack.' && php artisan craft:generate',
            'both',
        );

        /** @var array<string, mixed> $theme */
        $theme = $published['theme'];
        $themeDetected = strval($theme['detected'] ?? 'unknown');
        $this->check(
            $checks,
            'theme-active',
            'Published theme matches craft.yaml',
            strval($theme['expected'] ?? $config->theme),
            $themeDetected,
            $theme['matches'] === true,
            $themeDetected === 'none' ? 'error' : 'warning',
            'php artisan craft:install --stack='.$config->stack.' --theme='.$config->theme.' --force',
            'terminal',
            strval(implode('; ', array_map('strval', (array) ($theme['evidence'] ?? [])))),
        );

        /** @var array<string, bool> $themeFiles */
        $themeFiles = (array) ($theme['files'] ?? []);
        $filesOk = ($themeFiles['layout'] ?? false) && ($themeFiles['css'] ?? false);
        $this->check(
            $checks,
            'theme-files',
            'Theme layout and CSS published',
            'layout + css',
            $this->present(array_keys(array_filter($themeFiles))),
            $filesOk,
            $filesOk ? 'ok' : 'error',
            'php artisan craft:install --stack='.$config->stack.' --theme='.$config->theme.' --force',
            'terminal',
        );

        if ($published['visual_stack'] === true) {
            /** @var array<string, mixed> $vite */
            $vite = $published['vite'];
            $viteOk = ($vite['css_input'] ?? false) && ($vite['js_input'] ?? false);
            $this->check(
                $checks,
                'vite-inputs',
                'Theme CSS/JS registered with Vite',
                'resources/css/craft.css + resources/js/craft.js',
                strval($vite['config'] ?? 'no vite.config.*'),
                $viteOk,
                $viteOk ? 'ok' : 'warning',
                'php artisan craft:install --stack='.$config->stack.' --force',
                'terminal',
            );

            /** @var array<string, mixed> $tailwind */
            $tailwind = $published['tailwind'];

            if (($tailwind['required'] ?? false) === true) {
                $tailwindOk = ($tailwind['vite_plugin'] ?? false)
                    && ($tailwind['package_v4'] ?? false)
                    && ($tailwind['package_plugin'] ?? false);
                $this->check(
                    $checks,
                    'tailwind-vite-plugin',
                    'Tailwind v4 build toolchain',
                    'tailwindcss v4 + @tailwindcss/vite in plugins',
                    'css '.($tailwind['v4_css'] ?? false ? 'v4' : 'other')
                        .' · package '.strval($tailwind['tailwind_version'] ?? 'missing')
                        .' · plugin '.($tailwind['vite_plugin'] ?? false ? 'ok' : 'missing'),
                    $tailwindOk,
                    $tailwindOk ? 'ok' : 'error',
                    'php artisan craft:install --force && npm install && npm run build',
                    'terminal',
                    'Without the plugin, postcss-import parses tailwindcss/lib/index.js as CSS and the build fails.',
                );
            }
        }

        $providerOk = $environment['provider_file'] === true && $environment['provider_registered'] === true;
        $this->check(
            $checks,
            'panel-provider',
            'Panel service provider registered',
            'app/Providers/CraftPanelServiceProvider.php',
            $providerOk ? 'registered' : 'missing or unregistered',
            $providerOk,
            $providerOk ? 'ok' : 'error',
            'php artisan craft:install',
            'terminal',
        );

        $routeCount = intval($environment['route_files']) + intval($environment['api_route_files']);
        $this->check(
            $checks,
            'panel-routes',
            'Generated routes present',
            'at least one routes/craft or routes/api-craft file',
            $routeCount.' file(s)',
            $routeCount > 0,
            $routeCount > 0 ? 'ok' : 'warning',
            'php artisan craft:generate && php artisan craft:install',
            'both',
        );

        /** @var array<string, mixed> $datatables */
        $datatables = $published['datatables'];

        if ($datatables['enabled'] === true) {
            $assetsOk = ($datatables['partial'] ?? false) && ($datatables['js'] ?? false)
                && ($datatables['css'] ?? false) && ($datatables['license'] ?? false);
            $this->check(
                $checks,
                'datatables-assets',
                'DataTables local bundle published',
                'partial + js + css + LICENSE',
                $this->present([
                    'partial' => (bool) ($datatables['partial'] ?? false),
                    'js' => (bool) ($datatables['js'] ?? false),
                    'css' => (bool) ($datatables['css'] ?? false),
                    'license' => (bool) ($datatables['license'] ?? false),
                ]),
                $assetsOk,
                $assetsOk ? 'ok' : 'warning',
                'Save & generate in the UI, or php artisan craft:generate',
                'both',
            );
        } elseif ($datatables['ignored'] === true) {
            $this->check(
                $checks,
                'datatables-ignored',
                'DataTables on the API stack',
                'ignored',
                'ignored by the headless API stack',
                true,
                'info',
                'Switch to livewire/blade, or leave the setting in place for a shared blueprint',
                'none',
            );
        }

        $storageOk = $published['storage_link'] === true;
        $this->check(
            $checks,
            'storage-link',
            'Public storage link (uploaded media)',
            'public/storage symlink',
            $storageOk ? 'present' : 'missing',
            $storageOk,
            $storageOk ? 'ok' : 'warning',
            'php artisan storage:link',
            'terminal',
        );

        if ($statusReport === []) {
            $this->check(
                $checks,
                'blueprint-health',
                'Blueprint health',
                'valid blueprint and installed stack',
                'status could not be calculated',
                false,
                'warning',
                'Fix the blueprint error or install the active stack, then reopen Status',
                'both',
            );

            return $checks;
        }

        $issues = [
            'conflicts' => [
                'label' => 'Manual edits on generated files',
                'fix' => 'php artisan craft:generate --force   # keeps .bak backups',
                'where' => 'terminal',
            ],
            'missing' => [
                'label' => 'Generated files missing',
                'fix' => 'Save & generate in the UI, or php artisan craft:generate',
                'where' => 'both',
            ],
            'pending' => [
                'label' => 'Blueprint changes not generated',
                'fix' => 'Save & generate in the UI, or php artisan craft:generate',
                'where' => 'both',
            ],
            'orphans' => [
                'label' => 'Orphaned files from deleted modules',
                'fix' => 'php artisan craft:rollback {module}   # or delete the module in the UI',
                'where' => 'both',
            ],
        ];

        foreach ($issues as $key => $issue) {
            $count = count((array) ($statusReport[$key] ?? []));
            $this->check(
                $checks,
                'blueprint-'.$key,
                strval($issue['label']),
                '0',
                $count.' file(s)',
                $count === 0,
                $count === 0 ? 'ok' : 'warning',
                strval($issue['fix']),
                strval($issue['where']),
            );
        }

        return $checks;
    }

    /**
     * @param  list<array<string, mixed>>  $checks
     */
    private function check(
        array &$checks,
        string $id,
        string $label,
        string $expected,
        string $actual,
        bool $ok,
        string $severity,
        string $fix,
        string $where,
        string $note = '',
    ): void {
        $checks[] = [
            'id' => $id,
            'label' => $label,
            'expected' => $expected,
            'actual' => $actual,
            'ok' => $ok,
            'severity' => $severity,
            'fix' => $fix,
            'where' => $where,
            'note' => $note,
        ];
    }

    /**
     * @param  array<string, bool>|list<string>  $items
     */
    private function present(array $items): string
    {
        $names = [];

        foreach ($items as $key => $value) {
            if (is_bool($value)) {
                if ($value) {
                    $names[] = strval($key);
                }

                continue;
            }

            $names[] = strval($value);
        }

        return $names === [] ? 'none' : implode(', ', $names);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function capabilities(): array
    {
        return [
            [
                'where' => 'ui',
                'label' => 'UI Builder',
                'actions' => [
                    'Create/edit/delete modules, fields, relations, pivot columns and quickCreate',
                    'Validate blueprints and generate without conflicts',
                    'Sync the database with the default rebuild',
                    'Toggle the table engine (builtin / datatables)',
                ],
            ],
            [
                'where' => 'both',
                'label' => 'UI + terminal',
                'actions' => [
                    'Set theme/stack and project options in the UI, then publish or install in the terminal',
                    'Generate and sync from either place; conflict recovery is terminal-only',
                    'Delete a module in the UI (full cleanup), or use terminal flags such as --keep-table',
                ],
            ],
            [
                'where' => 'terminal',
                'label' => 'Terminal only',
                'actions' => [
                    'composer/npm installs, theme republishing and Vite builds',
                    'craft:install, craft:generate --force, craft:schema --fresh/--drop-only',
                    'Cache clears, permission seeding, tokens, storage:link and license activation',
                    'Cleanup of orphaned files and leftovers from an old stack',
                ],
            ],
        ];
    }
}
