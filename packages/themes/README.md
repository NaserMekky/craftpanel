# CraftPanel Themes

A **theme** is the visual layer of a generated panel — the Blade layout, CSS,
and optional JavaScript/public assets. It never touches generated PHP.

Themes are strictly separated from **stacks** (the code shape: Livewire,
Blade, API, Filament, Inertia):

| Layer | Answers | Chosen via | Regeneration |
|---|---|---|---|
| Stack | *What kind of code is generated?* | `craft.yaml` → `project.stack` (one per project in v1) | full re-generate |
| Theme | *What does the panel look like?* | `craft.yaml` → `project.theme` / `craft:install --theme=X` | re-publish assets, safe |

The full, authoritative contract (including the semantic hook list) lives in
[`THEMES.md`](../../THEMES.md) at the repository root.

## Bundled themes

| Theme | License | Notes |
|---|---|---|
| **Asil** (default) | MIT | RTL-first sidebar layout, Tailwind v4, logical properties everywhere, Arabic-aware fonts, no webfont downloads, dependency-free JS for the mobile sidebar and flash dismissal |
| **AdminLTE 4** | MIT | Bootstrap 5 + AdminLTE 4 shell. First non-Tailwind theme: styles the `craft-*` hooks with Bootstrap, ships AdminLTE 4.10.0 CSS (LTR + RTL) in `public/vendor/craft/adminlte4/`, and keeps its own dependency-free JS. Do not load Tailwind alongside it. |

**License policy:** only MIT / Apache-2.0 assets may be bundled in this
package. Anything more restrictive belongs in a separate community package
that users opt into themselves.

## The theme contract (v2)

A theme publishes into the host app under the `craft-theme-{name}` tag. The
provider uses a convention-based `registerTheme()` helper:

| Source | Published to | Required |
|---|---|---|
| `views/craft/**` | `resources/views/craft/**` | ✅ |
| `css/craft.css` | `resources/css/craft.css` | ✅ |
| `js/craft.js` | `resources/js/craft.js` | optional |
| `public/**` | `public/vendor/craft/{theme}/**` | optional |

`craft:install` publishes the tag and registers the **published** CSS/JS entry
points as Vite inputs. A theme that ships no JS is fine; a theme with icons or
fonts references them via `asset('vendor/craft/{theme}/...')`.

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

### Semantic hooks

Stacks emit additive `craft-*` classes (`craft-table`, `craft-btn`,
`craft-input`, `craft-card`, `craft-nav-link`, `craft-flash`, …) alongside
their utility classes. A theme styles those hooks instead of copying the
generated views, so one theme works with every visual stack. The complete
list is in [`THEMES.md`](../../THEMES.md#semantic-hooks-public-api).

## Switching themes

```bash
php artisan craft:install --theme=other --force   # publishes the new layout + css + js
php artisan craft:generate                       # views/migrations untouched (they are theme-agnostic)
npm run build
```

Theme switching never regenerates models, migrations or components — the
generated code depends only on the layout view name, which every theme must
provide.

### AdminLTE 4 specifics

The `adminlte4` theme is the reference for a non-Tailwind theme. It publishes:

| Source | Target |
|---|---|
| `views/craft/**` | `resources/views/craft/**` |
| `css/craft.css` | `resources/css/craft.css` (maps `craft-*` to Bootstrap) |
| `js/craft.js` | `resources/js/craft.js` (mobile drawer + flash) |
| `public/css/adminlte*.min.css` | `public/vendor/craft/adminlte4/css/**` |
| `public/js/adminlte.min.js` | `public/vendor/craft/adminlte4/js/**` |

The layout loads the published AdminLTE CSS with a plain `<link>` (RTL locale →
`adminlte.rtl.min.css`) and `resources/css/craft.css` through Vite. It does not
load Tailwind, so the generated Tailwind utilities are inert and the semantic
hooks do all the work. `adminlte.min.js` is published for apps that later add
Bootstrap's JS bundle; the layout itself does not require it.

## Creating your own theme

1. Create a package (or a service provider in your app) that publishes your
   assets under a `craft-theme-mytheme` tag:

   ```php
   $this->app->make(\CraftPanel\Themes\ThemesServiceProvider::class)
       ->registerTheme('mytheme', __DIR__.'/resources/mytheme');
   ```

2. Ship `views/craft/layouts/app.blade.php` + `css/craft.css` honoring the
   contract above. Add `js/craft.js` and `public/` when needed.
3. Point `project.theme` in `craft.yaml` at it and run
   `craft:install --theme=mytheme`.

For inspiration, read [`resources/asil/`](resources/asil/) — Tailwind v4 with
logical properties (`ms-*`, `me-*`, `text-start`, `border-e`) so every screen
works LTR-first **and** RTL-first without duplication — or
[`resources/adminlte4/`](resources/adminlte4/) for a non-Tailwind theme that
maps the same hooks to Bootstrap 5 and ships a third-party CSS bundle.
