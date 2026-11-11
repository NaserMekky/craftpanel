# CraftPanel Themes

A **theme** is the visual layer of a generated panel — the blade layout, CSS
and any static assets. It never touches generated PHP.

Themes are strictly separated from **stacks** (the code shape: Livewire,
Blade, API, Filament, Inertia):

| Layer | Answers | Chosen via | Regeneration |
|---|---|---|---|
| Stack | *What kind of code is generated?* | `craft.yaml` → `project.stack` (one per project in v1) | full re-generate |
| Theme | *What does the panel look like?* | `craft.yaml` → `project.theme` / `craft:install --theme=X` | re-publish assets, safe |

## Bundled themes

| Theme | License | Notes |
|---|---|---|
| **Asil** (default) | MIT | RTL-first sidebar layout, Tailwind v4, logical properties everywhere, Arabic-aware fonts, no webfont downloads |

**License policy:** only MIT / Apache-2.0 assets may be bundled in this
package. Anything more restrictive belongs in a separate community package
that users opt into themselves.

## The theme contract

A theme publishes into the host app under the `craft-theme-{name}` tag and
must provide:

1. `resources/views/craft/layouts/app.blade.php`
   — required; Livewire components use `#[Layout('craft.layouts.app')]` and
   Blade views use `@component('craft.layouts.app')`; both render through
   `{{ $slot }}`.
2. `resources/css/craft.css`
   — required; `craft:install` registers it as a Vite input automatically.

A layout **must** provide:

- `{{ $slot }}` for the page content,
- a flash display for `session('craft.message')`,
- `@include('craft.navigation')` (generated links live there),
- `@includeIf('craft.partials.livewire-styles')` in `<head>` and
  `@includeIf('craft.partials.livewire-scripts')` before `</body>`
  (`craft:install` writes those partials — Livewire tags for the `livewire`
  stack, inert comments for `blade`),
- `dir="rtl"` for RTL locales (Arabic, Hebrew, Farsi, Urdu).

It may additionally use the `lang/{locale}/craft/global.php` keys
(`panel`, `dashboard`, `search`, `actions`, `create`, `edit`, `view`, `save`,
`cancel`, `delete`, `confirm_delete`, `empty`, `logout`, `no_results`).

## Switching themes

```bash
php artisan craft:install --theme=other --force   # publishes the new layout + css
php artisan craft:generate                       # views/migrations untouched (they are theme-agnostic)
npm run build
```

Theme switching never regenerates models, migrations or components — the
generated code depends only on the layout view name, which every theme must
provide.

## Creating your own theme

1. Create a package (or a service provider in your app) that publishes your
   assets under a `craft-theme-mytheme` tag, mirroring
   `packages/themes/src/ThemesServiceProvider.php`.
2. Ship `craft/layouts/app.blade.php` + `craft.css` honoring the contract
   above.
3. Point `project.theme` in `craft.yaml` at it and run `craft:install --theme=mytheme`.

For inspiration, read
[`resources/asil/`](resources/asil/) — Tailwind v4 with logical properties
(`ms-*`, `me-*`, `text-start`, `border-e`) so every screen works LTR-first
**and** RTL-first without duplication.
