<?php

namespace CraftPanel\Commands;

use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Traits\HasRoles;

final class CraftInstallCommand extends CraftCommand
{
    protected $signature = 'craft:install
        {--stack=livewire : Stack to use}
        {--theme=asil : Theme to use}
        {--force : Overwrite already-published theme files (use when switching themes)}
        {--skip-user-patch : Skip patching the User model with HasRoles}';

    protected $description = 'Install CraftPanel: blueprint skeleton, theme assets, route provider, User patch';

    public function handle(): int
    {
        $paths = $this->craftPaths();

        // 1. Blueprint skeleton -------------------------------------------------
        $blueprint = base_path($paths['blueprint']);
        $modulesDir = base_path($paths['modules']);

        if (! is_file($blueprint)) {
            file_put_contents($blueprint, <<<YAML
            schema: 1
            project:
              name: {$this->laravel->config->get('app.name', 'Craft App')}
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

        // 2. Theme assets ------------------------------------------------------
        // Publishing is non-destructive by default: existing (possibly edited)
        // theme files are kept. Pass --force when switching themes.
        $publish = ['--tag' => 'craft-theme-'.$this->option('theme')];

        if ($this->option('force')) {
            $publish['--force'] = true;
        }

        $this->call('vendor:publish', $publish);

        // 2b. Stack-specific layout partials -----------------------------------
        // The theme layout includes these with @includeIf, so a Blade-only
        // app never needs Livewire installed.
        $this->writeStackPartials((string) $this->option('stack'));

        // 3. Vite input patch ---------------------------------------------------
        $this->patchViteConfig();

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

                    Route::middleware('web')->group(function (): void {
                        foreach (glob(base_path('routes/craft/*.php')) ?: [] as $craftRoute) {
                            require $craftRoute;
                        }
                    });
                }
            }
            PHP."\n");

            $this->info('✔ Created app/Providers/CraftPanelServiceProvider.php');
        } else {
            $this->ensureProviderMiddlewareAliases($providerPath);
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
        if ($this->option('stack') === 'livewire' && ! class_exists(Livewire::class)) {
            $this->components->warn('Livewire is not installed: composer require livewire/livewire');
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
     * Best-effort: register resources/css/craft.css as a Vite build input.
     */
    protected function patchViteConfig(): void
    {
        $candidates = ['vite.config.js', 'vite.config.ts', 'vite.config.mjs'];

        $path = null;

        foreach ($candidates as $candidate) {
            if (is_file(base_path($candidate))) {
                $path = base_path($candidate);

                break;
            }
        }

        if ($path === null) {
            $this->components->warn('No vite.config found — add "resources/css/craft.css" to your build inputs manually.');

            return;
        }

        $content = (string) file_get_contents($path);

        if (str_contains($content, 'resources/css/craft.css')) {
            return; // Already registered.
        }

        $patched = preg_replace_callback(
            '/input\s*:\s*\[([^\]]*)\]/',
            static function (array $matches): string {
                $inner = trim($matches[1]);

                $entry = "'resources/css/craft.css'";

                return 'input: ['.($inner === '' ? $entry : $inner.', '.$entry).']';
            },
            $content,
            1,
            $count,
        );

        if ($patched === null || $count === 0 || $patched === $content) {
            $this->components->warn(
                "Could not patch {$path} automatically — add 'resources/css/craft.css' to the laravel() plugin inputs manually.",
            );

            return;
        }

        file_put_contents($path, $patched);

        $this->info('✔ Registered resources/css/craft.css as a Vite input.');
    }

    protected function patchUserModel(): void
    {
        $path = app_path('Models/User.php');

        if (! is_file($path)) {
            $this->components->warn('Could not find app/Models/User.php — add the HasRoles trait manually.');

            return;
        }

        $content = (string) file_get_contents($path);

        if (str_contains($content, 'HasRoles')) {
            return;
        }

        $original = $content;

        if (str_contains($content, 'use HasFactory, Notifiable;')) {
            $content = str_replace(
                'use HasFactory, Notifiable;',
                'use HasFactory, HasRoles, Notifiable;',
                $content,
            );
        }

        if (! str_contains($content, 'Spatie\Permission\Traits\HasRoles')) {
            $content = preg_replace(
                '/(use Illuminate\\\\Notifications\\\\Notifiable;)/',
                "$1\n\nuse Spatie\\Permission\\Traits\\HasRoles;",
                $content,
                1,
            ) ?? $content;
        }

        if ($content !== $original) {
            file_put_contents($path, $content);
            $this->info('✔ Patched app/Models/User.php with the HasRoles trait.');
        } else {
            $this->components->warn('Could not patch app/Models/User.php automatically — add the HasRoles trait manually.');
        }
    }
}
