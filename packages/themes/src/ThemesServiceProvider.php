<?php

namespace CraftPanel\Themes;

use Illuminate\Support\ServiceProvider;

/**
 * Publishes every bundled theme.
 *
 * A theme is a set of VIEW + STATIC assets only — it never touches generated
 * PHP. Each theme publishes under the `craft-theme-{name}` tag so that
 * `php artisan craft:install --theme=X` (and `vendor:publish --tag=...`)
 * can copy it into the host app. From that moment the files belong to
 * the app (zero runtime dependency on this package).
 *
 * Theme Contract v2 (see THEMES.md):
 *   resources/{theme}/views/craft        → resources/views/craft        (required)
 *   resources/{theme}/css/craft.css      → resources/css/craft.css      (required)
 *   resources/{theme}/js/craft.js        → resources/js/craft.js        (optional)
 *   resources/{theme}/public/**          → public/vendor/craft/{theme}  (optional)
 *
 * `craft:install` adds the published CSS/JS entry points to the app's Vite
 * inputs, so a theme never needs a build-config change of its own.
 */
class ThemesServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->registerTheme('asil');
        $this->registerTheme('adminlte4');

        // Register additional bundled themes here, each with its own
        // `craft-theme-{name}` tag. Only MIT/Apache-2.0 licensed assets
        // may be bundled — see THEMES.md.
    }

    /**
     * Publish one convention-based theme directory.
     *
     * Third-party theme packages can call this from their own provider:
     *
     *     $this->app->make(ThemesServiceProvider::class)->registerTheme('mytheme');
     */
    public function registerTheme(string $name, ?string $root = null): void
    {
        $root ??= __DIR__.'/../resources/'.$name;

        if (! is_dir($root)) {
            return;
        }

        $paths = [];

        if (is_dir($root.'/views/craft')) {
            $paths[$root.'/views/craft'] = resource_path('views/craft');
        }

        if (is_file($root.'/css/craft.css')) {
            $paths[$root.'/css/craft.css'] = resource_path('css/craft.css');
        }

        if (is_file($root.'/js/craft.js')) {
            $paths[$root.'/js/craft.js'] = resource_path('js/craft.js');
        }

        if (is_dir($root.'/public')) {
            $paths[$root.'/public'] = public_path('vendor/craft/'.$name);
        }

        if ($paths === []) {
            return;
        }

        $this->publishes($paths, 'craft-theme-'.$name);
    }
}
