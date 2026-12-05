<?php

namespace CraftPanel\Commands;

use CraftPanel\Support\FrontendConfigurator;
use Laravel\Sanctum\HasApiTokens;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Traits\HasRoles;

final class CraftInstallCommand extends CraftCommand
{
    protected $signature = 'craft:install
        {--stack=livewire : Stack to use (livewire, blade or api)}
        {--theme=asil : Theme to use}
        {--force : Overwrite already-published theme files (use when switching themes)}
        {--skip-user-patch : Skip patching the User model with the required traits}';

    protected $description = 'Install CraftPanel: blueprint skeleton, theme assets, route provider, User patch';

    public function handle(): int
    {
        $paths = $this->craftPaths();
        $stack = (string) $this->option('stack');

        // 1. Blueprint skeleton -------------------------------------------------
        $blueprint = base_path($paths['blueprint']);
        $modulesDir = base_path($paths['modules']);

        if (! is_file($blueprint)) {
            $appName = (string) config('app.name', 'Craft App');

            file_put_contents($blueprint, <<<YAML
            schema: 1
            project:
              name: {$appName}
              stack: {$this->option('stack')}
              theme: {$this->option('theme')}
              locales: [en]
              default_locale: en
            YAML."\n");

            $this->info('✔ Created '.$paths['blueprint']);
        }

        if (! is_dir($modulesDir)) {
            mkdir($modulesDir, 0755, true);
            $this->info('✔ Created '.$paths['modules'].'/');
        }

        // Keep `project.theme` honest when an existing project switches theme:
        // craft:status compares it with the last generated manifest.
        $this->syncBlueprintTheme($blueprint);

        // 2. Theme assets ------------------------------------------------------
        // The API stack is headless: it generates no views or CSS, so there is
        // nothing to publish. Visual stacks get the non-destructive theme
        // publish, layout partials and Vite input patch.
        if ($stack === 'api') {
            $this->components->info('API stack: skipping theme assets (no views are generated).');
        } else {
            // Publishing is non-destructive by default: existing (possibly edited)
            // theme files are kept. Pass --force when switching themes.
            $publish = ['--tag' => 'craft-theme-'.$this->option('theme')];

            if ($this->option('force')) {
                $publish['--force'] = true;
            }

            $this->call('vendor:publish', $publish);
            $this->call('vendor:publish', ['--tag' => 'craft-fontawesome', '--force' => (bool) $this->option('force')]);

            if (! is_file(resource_path('views/craft/layouts/app.blade.php'))) {
                $this->components->warn(
                    "Theme [{$this->option('theme')}] did not publish a layout. Check the tag name or install the theme package first.",
                );
            }

            // 2b. Stack-specific layout partials -------------------------------
            // The theme layout includes these with @includeIf, so a Blade-only
            // app never needs Livewire installed.
            $this->writeStackPartials($stack);

            // 3. Vite input + Tailwind toolchain patch -------------------------
            $this->patchViteConfig();

            foreach ((new FrontendConfigurator(base_path()))->ensureTailwindV4() as $message) {
                str_starts_with($message, 'warn:')
                    ? $this->components->warn(substr($message, 5))
                    : $this->line($message);
            }
        }

        // 4. Route provider ----------------------------------------------------
        $providerPath = app_path('Providers/CraftPanelServiceProvider.php');

        if (! is_file($providerPath)) {
            @mkdir(dirname($providerPath), 0755, true);

            file_put_contents($providerPath, <<<'PHP'
            <?php

            namespace App\Providers;

            use Illuminate\Support\Facades\Route;
            use Illuminate\Support\ServiceProvider;

            class CraftPanelServiceProvider extends ServiceProvider
            {
                public function boot(): void
                {
                    // The generated routes use the `permission:` middleware alias,
                    // which spatie/laravel-permission does not register itself on
                    // Laravel 11+ — so we register it here, once.
                    $router = $this->app['router'];
                    $router->aliasMiddleware('role', \Spatie\Permission\Middleware\RoleMiddleware::class);
                    $router->aliasMiddleware('permission', \Spatie\Permission\Middleware\PermissionMiddleware::class);
                    $router->aliasMiddleware('role_or_permission', \Spatie\Permission\Middleware\RoleOrPermissionMiddleware::class);

                    // CraftPanel PRO tenancy: the file only exists after a
                    // project enables `project.pro.tenancy`, so check first.
                    if (class_exists(\App\Http\Middleware\ResolveTenant::class)) {
                        $router->aliasMiddleware('tenant', \App\Http\Middleware\ResolveTenant::class);
                        $router->pushMiddlewareToGroup('web', \App\Http\Middleware\ResolveTenant::class);
                    }

                    Route::middleware('web')->group(function (): void {
                        foreach (glob(base_path('routes/craft/*.php')) ?: [] as $craftRoute) {
                            require $craftRoute;
                        }
                    });

                    Route::middleware('api')->prefix('api')->group(function (): void {
                        foreach (glob(base_path('routes/api-craft/*.php')) ?: [] as $craftRoute) {
                            require $craftRoute;
                        }
                    });
                }
            }
            PHP."\n");

            $this->info('✔ Created app/Providers/CraftPanelServiceProvider.php');
        } else {
            $this->ensureProviderMiddlewareAliases($providerPath);
            $this->ensureProviderTenantMiddleware($providerPath);

            if ($stack === 'api') {
                $this->ensureProviderApiRoutes($providerPath);
            }
        }

        // 5. Register the provider --------------------------------------------
        $providersFile = base_path('bootstrap/providers.php');

        if (is_file($providersFile)) {
            $content = (string) file_get_contents($providersFile);

            if (! str_contains($content, 'CraftPanelServiceProvider')) {
                $content = str_replace(
                    '];',
                    "    App\\Providers\\CraftPanelServiceProvider::class,\n];",
                    $content,
                );
                file_put_contents($providersFile, $content);
                $this->info('✔ Registered CraftPanelServiceProvider in bootstrap/providers.php');
            }
        }

        // 6. User model patch (spatie permissions) -----------------------------
        if (! $this->option('skip-user-patch') && trait_exists(HasRoles::class)) {
            $this->patchUserModel();
        }

        // 7. Dependency checks --------------------------------------------------
        if ($stack === 'livewire' && ! class_exists(Livewire::class)) {
            $this->components->warn('Livewire is not installed: composer require livewire/livewire');
        }

        if ($stack === 'api' && ! class_exists(Sanctum::class)) {
            $this->components->warn('Sanctum is not installed: composer require laravel/sanctum');
        }

        if (! class_exists(Permission::class)) {
            $this->components->warn('spatie/laravel-permission is not installed: composer require spatie/laravel-permission');
        }

        $this->newLine();
        $this->info('CraftPanel installed. Next:');
        $this->line('  php artisan craft:make Project --fields="name:string, status:enum?options=draft|done"');
        $this->line('  php artisan craft:generate');
        $this->line('  php artisan migrate && php artisan db:seed --class=CraftPermissionsSeeder');

        return self::SUCCESS;
    }

    /**
     * Update `project.theme` in an existing craft.yaml so the blueprint and
     * the published layout never disagree. New blueprints already contain
     * the chosen theme.
     */
    protected function syncBlueprintTheme(string $path): void
    {
        if (! is_file($path)) {
            return;
        }

        $theme = (string) $this->option('theme');
        $content = (string) file_get_contents($path);

        $updated = preg_replace(
            '/^(\s*theme:\s*).*$/m',
            '${1}'.$theme,
            $content,
            1,
            $count,
        );

        if ($updated === null || $count === 0 || $updated === $content) {
            return;
        }

        file_put_contents($path, $updated);

        $this->info("✔ Updated project theme to [{$theme}] in craft.yaml");
    }

    /**
     * Write the layout partials that inject stack assets. The theme layout
     * uses @includeIf, so missing files are harmless; we still write them so
     * the intent is discoverable and editable.
     */
    protected function writeStackPartials(string $stack): void
    {
        $directory = base_path('resources/views/craft/partials');

        @mkdir($directory, 0755, true);

        $partials = $stack === 'livewire'
            ? [
                'livewire-styles' => "@livewireStyles\n",
                'livewire-scripts' => "@livewireScripts\n",
            ]
            : [
                'livewire-styles' => "{{-- The {$stack} stack needs no Livewire styles. --}}\n",
                'livewire-scripts' => "{{-- The {$stack} stack needs no Livewire scripts. --}}\n",
            ];

        foreach ($partials as $name => $content) {
            $path = $directory.'/'.$name.'.blade.php';

            if (is_file($path) && ! $this->option('force')) {
                continue;
            }

            file_put_contents($path, $content);
        }
    }

    /**
     * Add the spatie middleware aliases to an existing provider created by an
     * older CraftPanel install. Without them the generated `permission:`
     * routes cannot resolve their middleware.
     */
    protected function ensureProviderMiddlewareAliases(string $path): void
    {
        $content = (string) file_get_contents($path);

        if (str_contains($content, 'PermissionMiddleware::class')) {
            return;
        }

        $aliases = <<<'PHP'
        $router = $this->app['router'];
        $router->aliasMiddleware('role', \Spatie\Permission\Middleware\RoleMiddleware::class);
        $router->aliasMiddleware('permission', \Spatie\Permission\Middleware\PermissionMiddleware::class);
        $router->aliasMiddleware('role_or_permission', \Spatie\Permission\Middleware\RoleOrPermissionMiddleware::class);
        PHP;

        $patched = preg_replace(
            '/(public\s+function\s+boot\s*\(\s*\)\s*:\s*void\s*\{\s*)/',
            "$1\n".$aliases."\n\n",
            $content,
            1,
            $count,
        );

        if ($patched === null || $count === 0) {
            $this->components->warn(
                'Could not register the spatie middleware aliases automatically — add them to bootstrap/app.php.',
            );

            return;
        }

        file_put_contents($path, $patched);

        $this->info('✔ Registered spatie middleware aliases in app/Providers/CraftPanelServiceProvider.php');
    }

    /**
     * Register the optional PRO tenant middleware when its class is present.
     * The generated file is guarded by `class_exists`, so free projects that
     * never enable tenancy keep booting without it.
     */
    protected function ensureProviderTenantMiddleware(string $path): void
    {
        $content = (string) file_get_contents($path);

        if (str_contains($content, 'ResolveTenant::class')) {
            return;
        }

        $registration = <<<'PHP'
        // CraftPanel PRO tenancy: the file only exists after a project enables
        // `project.pro.tenancy`, so check before registering the middleware.
        if (class_exists(\App\Http\Middleware\ResolveTenant::class)) {
            $router->aliasMiddleware('tenant', \App\Http\Middleware\ResolveTenant::class);
            $router->pushMiddlewareToGroup('web', \App\Http\Middleware\ResolveTenant::class);
        }
        PHP;

        $patched = preg_replace(
            "/^(\\s*\\\$router\\s*=\\s*\\\$this->app\\['router'\\];\\s*)$/m",
            "$1\n".$registration,
            $content,
            1,
            $count,
        );

        if ($patched === null || $count === 0) {
            $this->components->warn(
                'Could not register the PRO tenant middleware automatically — push App\\Http\\Middleware\\ResolveTenant into the web group.',
            );

            return;
        }

        file_put_contents($path, $patched);

        $this->info('✔ Registered PRO tenant middleware in app/Providers/CraftPanelServiceProvider.php');
    }

    /**
     * Add the API route group to a provider created by an older install.
     * Without it, generated `routes/api-craft/*.php` files would never load.
     */
    protected function ensureProviderApiRoutes(string $path): void
    {
        $content = (string) file_get_contents($path);

        if (str_contains($content, 'routes/api-craft')) {
            return;
        }

        $needle = "Route::middleware('web')->group(function (): void {";
        $start = strpos($content, $needle);

        if ($start === false) {
            $this->components->warn(
                'Could not add the API route group automatically — load routes/api-craft/*.php from your provider.',
            );

            return;
        }

        $end = strpos($content, '        });', $start);

        if ($end === false) {
            $this->components->warn(
                'Could not add the API route group automatically — load routes/api-craft/*.php from your provider.',
            );

            return;
        }

        $insertAt = $end + strlen('        });');

        $apiBlock = "\n\n        Route::middleware('api')->prefix('api')->group(function (): void {\n"
            ."            foreach (glob(base_path('routes/api-craft/*.php')) ?: [] as \$craftRoute) {\n"
            ."                require \$craftRoute;\n"
            ."            }\n"
            .'        });';

        $content = substr($content, 0, $insertAt).$apiBlock.substr($content, $insertAt);

        file_put_contents($path, $content);

        $this->info('✔ Added the API route group to app/Providers/CraftPanelServiceProvider.php');
    }

    /**
     * Best-effort: register the published theme entry points (CSS and the
     * optional JS) as Vite build inputs.
     */
    protected function patchViteConfig(): void
    {
        $inputs = array_values(array_filter([
            is_file(resource_path('css/craft.css')) ? 'resources/css/craft.css' : null,
            is_file(resource_path('js/craft.js')) ? 'resources/js/craft.js' : null,
        ]));

        if ($inputs === []) {
            return;
        }

        $candidates = ['vite.config.js', 'vite.config.ts', 'vite.config.mjs'];

        $path = null;

        foreach ($candidates as $candidate) {
            if (is_file(base_path($candidate))) {
                $path = base_path($candidate);

                break;
            }
        }

        if ($path === null) {
            $this->components->warn(
                'No vite.config found — add '.implode(' and ', $inputs).' to your build inputs manually.',
            );

            return;
        }

        $content = (string) file_get_contents($path);

        $missing = array_values(array_filter(
            $inputs,
            static fn (string $input): bool => ! str_contains($content, $input),
        ));

        if ($missing === []) {
            return; // Already registered.
        }

        $entries = implode(', ', array_map(
            static fn (string $input): string => "'{$input}'",
            $missing,
        ));

        $patched = preg_replace_callback(
            '/input\s*:\s*\[([^\]]*)\]/',
            static function (array $matches) use ($entries): string {
                $inner = trim($matches[1]);

                return 'input: ['.($inner === '' ? $entries : $inner.', '.$entries).']';
            },
            $content,
            1,
            $count,
        );

        if ($patched === null || $count === 0 || $patched === $content) {
            $this->components->warn(
                "Could not patch {$path} automatically — add {$entries} to the laravel() plugin inputs manually.",
            );

            return;
        }

        file_put_contents($path, $patched);

        $this->info('✔ Registered '.implode(' and ', $missing).' as Vite inputs.');
    }

    protected function patchUserModel(): void
    {
        $path = app_path('Models/User.php');

        if (! is_file($path)) {
            $this->components->warn('Could not find app/Models/User.php — add the required traits manually.');

            return;
        }

        $content = (string) file_get_contents($path);
        $original = $content;

        /** @var array<string, string> $candidates trait name => import */
        $candidates = [];

        if (trait_exists(HasRoles::class)) {
            $candidates['HasRoles'] = 'Spatie\Permission\Traits\HasRoles';
        }

        if ($this->option('stack') === 'api' && trait_exists(HasApiTokens::class)) {
            $candidates['HasApiTokens'] = 'Laravel\Sanctum\HasApiTokens';
        }

        if ($candidates === []) {
            return;
        }

        // 1. Add the imports when they are missing.
        foreach ($candidates as $import) {
            if (str_contains($content, 'use '.$import.';')) {
                continue;
            }

            if (str_contains($content, 'use Illuminate\Notifications\Notifiable;')) {
                $content = str_replace(
                    'use Illuminate\Notifications\Notifiable;',
                    "use Illuminate\Notifications\Notifiable;\n\nuse {$import};",
                    $content,
                );

                continue;
            }

            $content = preg_replace(
                '/(^use [^;]+;\n)(?!.*^use [^;]+;)/ms',
                "$1\nuse {$import};\n",
                $content,
                1,
            ) ?? $content;
        }

        // 2. Add the trait names to the class `use ...;` line.
        $names = array_keys($candidates);

        $content = preg_replace_callback(
            '/^(\s{4})use\s+([^;]+);/m',
            static function (array $matches) use ($names): string {
                $existing = array_map('trim', explode(',', $matches[2]));

                foreach ($names as $name) {
                    if (! in_array($name, $existing, true)) {
                        $existing[] = $name;
                    }
                }

                return $matches[1].'use '.implode(', ', $existing).';';
            },
            $content,
            1,
            $count,
        ) ?? $content;

        if ($count === 0) {
            $this->components->warn(
                'Could not patch app/Models/User.php automatically — add the required traits manually.',
            );

            return;
        }

        if ($content === $original) {
            return; // Already patched.
        }

        file_put_contents($path, $content);

        $this->info('✔ Patched app/Models/User.php with the '.implode(' and ', $names).' trait'.(count($names) > 1 ? 's' : '').'.');
    }
}
