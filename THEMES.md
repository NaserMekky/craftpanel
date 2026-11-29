# THEMES.md — CraftPanel theme contract (v2)

The authoritative list of themes shipped with CraftPanel and the rules for
adding more.

A **theme** is the visual layer of a generated panel: the layout, CSS, and
optional JavaScript/public assets. It never touches generated PHP. A **stack**
owns the code shape (Livewire, Blade, API…). One theme must serve every visual
stack.

## Bundled

| Theme | Status | License | Description |
|---|---|---|---|
| `asil` | ✅ default | MIT | RTL-first sidebar admin layout on Tailwind v4. Logical properties, tabular numerals, no webfont downloads, dependency-free JS for the mobile sidebar and flash dismissal. |
| `adminlte4` | ✅ bundled | MIT | Bootstrap 5 + AdminLTE 4 shell. The first non-Tailwind theme: it proves the same generated views work under a completely different CSS framework. Ships AdminLTE 4.10.0 CSS (LTR + RTL) in `public/vendor/craft/adminlte4/`, maps every `craft-*` hook to Bootstrap, and uses its own dependency-free JS for the mobile drawer and flash messages. |

### AdminLTE 4 notes

- AdminLTE 4.10.0 and Bootstrap 5 are MIT-licensed; the CSS is bundled
  unmodified in `resources/adminlte4/public/css/` with the upstream license
  header intact. No Bootstrap Icons or Font Awesome assets are bundled.
- The layout does **not** load Tailwind. The Tailwind utilities in generated
  views are inert under this theme; only the `craft-*` hooks are styled.
  Keep Tailwind out of the app's global CSS entry (or scope it) when using
  AdminLTE, because Tailwind's preflight/utilities would fight Bootstrap.
- `adminlte.min.js` is published for apps that later add Bootstrap's JS
  bundle, but the bundled layout does not depend on it — the sidebar and
  flash behaviour live in the theme's own `js/craft.js`.
- RTL locales load `adminlte.rtl.min.css` automatically.
- Switch to it with:

  ```bash
  php artisan craft:install --theme=adminlte4 --force
  npm run build
  ```

  Generated PHP is untouched; only the layout and static assets change.

## Rules

1. **MIT or Apache-2.0 only** for anything bundled in `craftpanel/themes`.
   GPL/commercial assets must live in external community packages.
2. A theme is **views + static assets only** — never generated PHP.
3. Every theme publishes under the tag `craft-theme-{name}`:

   | Source (theme package) | Target (host app) | Required |
   |---|---|---|
   | `views/craft/**` | `resources/views/craft/**` | ✅ |
   | `css/craft.css` | `resources/css/craft.css` | ✅ |
   | `js/craft.js` | `resources/js/craft.js` | optional |
   | `public/**` | `public/vendor/craft/{theme}/**` | optional |

   `craft:install` copies the assets and registers the **published** CSS and
   JS entry points as Vite inputs automatically. A theme without JS simply
   omits the file; a theme with public assets references them through
   `asset('vendor/craft/{theme}/...')`.
4. The layout must render `{{ $slot }}`, flash `session('craft.message')`,
   include `craft.navigation`, set `dir="rtl"` for RTL locales, and pull in
   stack assets through `@includeIf('craft.partials.livewire-styles')` /
   `@includeIf('craft.partials.livewire-scripts')`. `craft:install` writes
   those partials (Livewire tags for the `livewire` stack, inert comments for
   `blade`), so the same theme serves every stack.
5. Theme switching = re-publish assets (`craft:install --theme=X --force`).
   No code regeneration required; see `packages/themes/README.md`.

## Semantic hooks (public API)

Stacks emit these classes **in addition to** their utility classes. A theme
may style the hooks and ignore the utilities; the hooks are asserted by the
pipeline tests, so they are a stable contract.

### Layout

| Hook | Element |
|---|---|
| `craft-app` | `<body>` |
| `craft-shell` | sidebar + main wrapper |
| `craft-sidebar`, `craft-sidebar-brand`, `craft-sidebar-nav`, `craft-sidebar-footer` | sidebar regions |
| `craft-sidebar-backdrop` | mobile drawer backdrop (JS toggles `craft-sidebar-open`) |
| `craft-brand-mark`, `craft-brand-name` | logo mark and panel name |
| `craft-main`, `craft-topbar`, `craft-topbar-title`, `craft-content` | main column |
| `craft-user-name`, `craft-user-email`, `craft-locale` | sidebar user block / locale badge |
| `craft-flash`, `craft-flash-success`, `craft-flash-close` | flash message |
| `craft-icon-button` | icon-only button (mobile menu) |
| `craft-nav`, `craft-nav-link`, `craft-nav-link-active`, `craft-nav-group`, `craft-nav-group-toggle`, `craft-nav-group-links`, `craft-nav-link-child`, `craft-icon` | generated navigation; active links also carry `aria-current="page"`; groups and inline SVG icons are dependency-free |

### Table tools and modals

| Hook | Element |
|---|---|
| `craft-table-tools`, `craft-column-picker`, `craft-column-menu`, `craft-column-option` | built-in print / CSV / copy / column-visibility toolbar |
| `craft-row-actions`, `craft-icon-btn`, `craft-icon-btn-sm` | icon-only row actions |
| `craft-modal`, `craft-modal-card`, `craft-modal-head`, `craft-modal-body`, `craft-modal-actions` | opt-in quick-create dialogs |

### Pages

| Hook | Element |
|---|---|
| `craft-page-header`, `craft-page-title`, `craft-page-eyebrow`, `craft-page-actions` | page heading area |
| `craft-card`, `craft-form`, `craft-detail-card` | form/detail containers |
| `craft-detail-row`, `craft-detail-label`, `craft-detail-value` | show screen definition list |
| `craft-pagination` | paginator wrapper |

### Tables

| Hook | Element |
|---|---|
| `craft-table-wrap`, `craft-table`, `craft-table-head`, `craft-table-body` | table shell |
| `craft-table-row`, `craft-table-empty` | row / empty state |
| `craft-th`, `craft-th-actions`, `craft-td`, `craft-td-actions`, `craft-td-numeric` | cells |
| `craft-sort`, `craft-sort-indicator` | sortable header control |
| `craft-badge`, `craft-badge-primary`, `craft-badge-danger` | status/enum/trashed badges |
| `craft-boolean`, `craft-boolean-true`, `craft-boolean-false` | boolean cell |
| `craft-inline-form` | inline action form |

### Forms and filters

| Hook | Element |
|---|---|
| `craft-filters`, `craft-search` | filter bar / search input |
| `craft-field`, `craft-field-toggle`, `craft-label`, `craft-checkbox-label` | field wrapper and labels |
| `craft-required` | required-field asterisk |
| `data-craft-span="1…12"` | responsive column span on `craft-field` (lets non-Tailwind themes rebuild the form grid without parsing utility classes) |
| `craft-input`, `craft-input-color`, `craft-select`, `craft-textarea`, `craft-checkbox`, `craft-toggle` | controls |
| `craft-form-grid` | responsive two-column form grid |
| `craft-checkbox-group`, `craft-chip` | multi-select group and chips |
| `craft-help`, `craft-error` | help text / validation error |
| `craft-form-actions` | submit/cancel row |

### Reports Lite

| Hook | Element |
|---|---|
| `craft-reports`, `craft-report-grid` | dashboard wrapper and responsive grid |
| `craft-report`, `craft-report-header`, `craft-report-title`, `craft-report-meta`, `craft-report-total` | report card and heading |
| `craft-report-table` | table-style report |
| `craft-chart`, `craft-chart-bar`, `craft-chart-line`, `craft-chart-donut` | chart wrapper per type |
| `craft-chart-svg`, `craft-chart-bar-shape`, `craft-chart-line-path`, `craft-chart-point` | inline SVG shapes (themed with `currentColor` + a small palette) |
| `craft-chart-legend`, `craft-chart-legend-item`, `craft-chart-swatch` | donut legend |

### Settings

| Hook | Element |
|---|---|
| `craft-settings` | settings page wrapper |
| `craft-form-grid`, `craft-field`, `craft-label`, `craft-required`, `craft-input`, `craft-select`, `craft-textarea`, `craft-checkbox`, `craft-toggle`, `craft-form-actions` | reused form hooks (no settings-specific widgets yet) |

### Activity log

| Hook | Element |
|---|---|
| `craft-activity` | activity page wrapper |
| `craft-activity-changes`, `craft-activity-change`, `craft-activity-field`, `craft-activity-old`, `craft-activity-new` | per-row change diff |
| `craft-table`, `craft-table-row`, `craft-badge`, `craft-filters`, `craft-pagination` | reused table/filter hooks |

### Buttons and links

| Hook | Element |
|---|---|
| `craft-btn` | every button/link styled as a button |
| `craft-btn-primary`, `craft-btn-secondary`, `craft-btn-danger`, `craft-btn-sm` | modifiers |
| `craft-link`, `craft-link-primary`, `craft-link-danger`, `craft-link-success`, `craft-link-muted` | text links |

A theme is free to add its own hooks, but it must not rename or remove the
ones above.

## Theme JavaScript

The optional `js/craft.js` is the theme's own script. It runs on every visual
stack (Vite bundles it). The bundled Asil script is a good minimal reference:

- toggles the mobile sidebar via `[data-craft-sidebar-toggle]`,
  `[data-craft-sidebar]` and `[data-craft-sidebar-backdrop]` (adds/removes
  `craft-sidebar-open` and keeps `aria-expanded` in sync),
- closes the drawer on backdrop click, `Escape`, and `pageshow`,
- dismisses `[data-craft-flash]` after 4s and wires
  `[data-craft-flash-close]`,
- dispatches `document` event `craft:ready` for app-specific code.

The panel stays usable if the file is removed; only those enhancements are
lost.

## Creating your own theme

1. Create a package (or a service provider in your app) that publishes your
   assets under a `craft-theme-mytheme` tag, mirroring
   `packages/themes/src/ThemesServiceProvider.php`:
   `registerTheme('mytheme', __DIR__.'/resources/mytheme')`.
2. Ship `views/craft/layouts/app.blade.php` + `css/craft.css` honoring the
   contract above. Add `js/craft.js` if the theme needs behaviour, and
   `public/` for icons/fonts/images.
3. Point `project.theme` in `craft.yaml` at it and run
   `craft:install --theme=mytheme`.

For inspiration, read [`resources/asil/`](resources/asil/) — Tailwind v4 with
logical properties (`ms-*`, `me-*`, `text-start`, `border-e`) so every screen
works LTR-first **and** RTL-first without duplication, plus a semantic-class
map that keeps the generated views theme-agnostic.

## Candidate themes (not yet bundled)

- `tabler-lite` — Tabler-inspired look (Tabler itself is MIT ✓)
- `windmill` — Windmill dashboard look (MIT ✓)
- `breeze-dark` — dark mode variant of Asil

Anyone can ship a theme as a standalone package with its own
`craft-theme-{name}` publish tag — CraftPanel picks it up automatically.
