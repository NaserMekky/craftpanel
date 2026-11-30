<?php

namespace CraftPanel\Support;

/**
 * Keeps the host app's frontend toolchain compatible with the published
 * theme. Asil uses Tailwind CSS v4 (`@import "tailwindcss"`, `@source`,
 * `@theme`), which must be processed by the `@tailwindcss/vite` plugin.
 * Without it Vite's postcss-import tries to parse tailwindcss/lib/index.js
 * as CSS and fails with `Unknown word "use strict"`.
 *
 * Everything here edits local files only; no CDN and no network call.
 */
final class FrontendConfigurator
{
    private const VITE_CANDIDATES = ['vite.config.js', 'vite.config.ts', 'vite.config.mjs', 'vite.config.mts'];

    public function __construct(
        private readonly string $basePath,
    ) {}

    /**
     * Best-effort patch of package.json, the Vite config, PostCSS config and
     * the app entry CSS when a Tailwind v4 theme is published. Returns
     * human-readable lines for the command.
     *
     * @return list<string>
     */
    public function ensureTailwindV4(): array
    {
        $css = $this->basePath.'/resources/css/craft.css';

        if (! is_file($css)) {
            return [];
        }

        $styles = (string) file_get_contents($css);

        if (! str_contains($styles, '@import "tailwindcss"')
            && ! str_contains($styles, "@import 'tailwindcss'")) {
            return []; // A v3 theme uses @tailwind directives and PostCSS.
        }

        $messages = [];
        $this->patchPackage($messages);
        $this->patchVitePlugin($messages);
        $this->patchPostCss($messages);
        $this->patchAppCss($messages);

        return $messages;
    }

    /**
     * @param  list<string>  $messages
     */
    private function patchPackage(array &$messages): void
    {
        $path = $this->basePath.'/package.json';

        if (! is_file($path)) {
            $messages[] = 'warn:package.json missing — add tailwindcss@^4 and @tailwindcss/vite@^4, then npm install';

            return;
        }

        $decoded = json_decode((string) file_get_contents($path), true);
        $package = is_array($decoded) ? $decoded : [];

        $dev = isset($package['devDependencies']) && is_array($package['devDependencies'])
            ? $package['devDependencies']
            : [];

        $changed = false;

        $tailwind = strval($dev['tailwindcss'] ?? '');

        if ($tailwind === '' || ! $this->isV4Constraint($tailwind)) {
            $dev['tailwindcss'] = '^4.0.0';
            $changed = true;
        }

        if (! isset($dev['@tailwindcss/vite'])) {
            $dev['@tailwindcss/vite'] = '^4.0.0';
            $changed = true;
        }

        if (! $changed) {
            return;
        }

        $package['devDependencies'] = $dev;

        file_put_contents(
            $path,
            json_encode($package, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n",
        );

        $messages[] = '✔ Set tailwindcss@^4 and @tailwindcss/vite@^4 in package.json (run npm install)';
    }

    private function isV4Constraint(string $constraint): bool
    {
        return (bool) preg_match('/(?:^|[\s|,])(?:[\^~>=]*|v)4(?:\.|$)/', $constraint);
    }

    /**
     * @param  list<string>  $messages
     */
    private function patchVitePlugin(array &$messages): void
    {
        $path = null;

        foreach (self::VITE_CANDIDATES as $candidate) {
            if (is_file($this->basePath.'/'.$candidate)) {
                $path = $this->basePath.'/'.$candidate;

                break;
            }
        }

        if ($path === null) {
            $messages[] = 'warn:no vite.config found — add the @tailwindcss/vite plugin manually';

            return;
        }

        $content = (string) file_get_contents($path);
        $original = $content;

        if (! str_contains($content, '@tailwindcss/vite')) {
            $content = "import tailwindcss from '@tailwindcss/vite';\n".$content;
        }

        if (! preg_match('/\btailwindcss\s*\(/', $content)) {
            $patched = preg_replace(
                '/plugins\s*:\s*\[/',
                "plugins: [\n        tailwindcss(),",
                $content,
                1,
                $count,
            );

            if ($patched !== null && $count > 0) {
                $content = $patched;
            } else {
                $messages[] = 'warn:could not register tailwindcss() — add it to the plugins array in '.$path;
            }
        }

        if ($content !== $original) {
            file_put_contents($path, $content);
            $messages[] = '✔ Registered the Tailwind CSS v4 Vite plugin in '.basename($path);
        }
    }

    /**
     * The Vite plugin owns Tailwind v4 processing. A leftover v3 `tailwindcss`
     * PostCSS plugin (or the v4 PostCSS plugin) makes PostCSS try to parse
     * tailwindcss/lib/index.js as CSS, so we drop just those two entries.
     *
     * @param  list<string>  $messages
     */
    private function patchPostCss(array &$messages): void
    {
        $path = null;

        foreach (['postcss.config.js', 'postcss.config.cjs', 'postcss.config.mjs', 'postcss.config.ts'] as $candidate) {
            if (is_file($this->basePath.'/'.$candidate)) {
                $path = $this->basePath.'/'.$candidate;

                break;
            }
        }

        if ($path === null) {
            return;
        }

        $original = (string) file_get_contents($path);
        $plugin = '(?:@tailwindcss/postcss|tailwindcss)';

        // Object syntax: `tailwindcss: {},` or `'@tailwindcss/postcss': {}`.
        $content = preg_replace(
            '#^[ \t]*[\'"]?'.$plugin.'[\'"]?\s*:\s*(?:\{\s*\}|require\([^\n]*\))\s*,?[ \t]*\R#m',
            '',
            $original,
        ) ?? $original;

        // Inline object syntax: `{ tailwindcss: {}, autoprefixer: {} }`.
        $content = preg_replace(
            '#\{\s*[\'"]?'.$plugin.'[\'"]?\s*:\s*(?:\{\s*\}|require\([^\n]*\))\s*,\s*#',
            '{ ',
            $content,
        ) ?? $content;
        $content = preg_replace(
            '#,\s*[\'"]?'.$plugin.'[\'"]?\s*:\s*(?:\{\s*\}|require\([^\n]*\))\s*\}#',
            ' }',
            $content,
        ) ?? $content;

        // Array syntax: `require('tailwindcss'),` or `'@tailwindcss/postcss',`.
        $content = preg_replace(
            '#^[ \t]*(?:require\([\'"]'.$plugin.'[\'"]\)|[\'"]'.$plugin.'[\'"])\s*,?[ \t]*\R#m',
            '',
            $content,
        ) ?? $content;

        if ($content !== $original) {
            file_put_contents($path, $content);
            $messages[] = '✔ Removed the duplicate Tailwind PostCSS plugin from '.basename($path);
        }
    }

    /**
     * Migrate the app's own Tailwind v3 entry CSS to the v4 import so the
     * Vite plugin processes both app.css and craft.css consistently.
     *
     * @param  list<string>  $messages
     */
    private function patchAppCss(array &$messages): void
    {
        $path = $this->basePath.'/resources/css/app.css';

        if (! is_file($path)) {
            return;
        }

        $original = (string) file_get_contents($path);

        if (str_contains($original, '@import "tailwindcss"') || str_contains($original, "@import 'tailwindcss'")) {
            return;
        }

        if (! preg_match('/@tailwind\s+(?:base|components|utilities);/', $original)) {
            return;
        }

        $patched = preg_replace(
            '/^[ \t]*@tailwind\s+(?:base|components|utilities);[ \t]*\R?/m',
            '',
            $original,
        ) ?? $original;
        $patched = '@import "tailwindcss";'."\n".ltrim($patched, "\n");

        file_put_contents($path, $patched);
        $messages[] = '✔ Migrated resources/css/app.css to the Tailwind v4 import';
    }
}
