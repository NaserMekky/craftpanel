<?php

namespace CraftPanel\Themes;

use Illuminate\Support\ServiceProvider;

/**
 * Publishes every bundled theme.
 *
 * A theme is a set of VIEW + CSS assets only — it never touches generated
 * PHP. Each theme publishes under the `craft-theme-{name}` tag so that
 * `php artisan craft:install --theme=X` (and `vendor:publish --tag=...`)
 * can copy it into the host app. From that moment the files belong to
 * the app (zero runtime dependency on this package).
 */
class ThemesServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Asil — the default theme: RTL-first, Tailwind v4, sidebar layout.
        $this->publishes([
            __DIR__.'/../resources/asil/views/craft' => resource_path('views/craft'),
            __DIR__.'/../resources/asil/css/craft.css' => resource_path('css/craft.css'),
        ], 'craft-theme-asil');

        // Register additional bundled themes here, each with its own
        // `craft-theme-{name}` tag. Only MIT/Apache-2.0 licensed assets
        // may be bundled — see THEMES.md.
    }
}
