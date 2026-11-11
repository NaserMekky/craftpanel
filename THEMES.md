# THEMES.md — CraftPanel theme contract

The authoritative list of themes shipped with CraftPanel and the rules for
adding more.

## Bundled

| Theme | Status | License | Description |
|---|---|---|---|
| `asil` | ✅ default | MIT | RTL-first sidebar admin layout on Tailwind v4. Logical properties, tabular numerals, no webfont downloads. |

## Rules

1. **MIT or Apache-2.0 only** for anything bundled in `craftpanel/themes`.
   GPL/commercial assets must live in external community packages.
2. A theme is **views + CSS only** — never generated PHP.
3. Every theme must publish under the tag `craft-theme-{name}`:
   - `resources/views/craft/layouts/app.blade.php` (required — the layout
     name `craft.layouts.app` is what generated components render through)
   - `resources/css/craft.css` (required — registered as a Vite input by
     `craft:install`)
4. The layout must render `{{ $slot }}`, flash `session('craft.message')`,
   include `craft.navigation`, set `dir="rtl"` for RTL locales, and pull in
   stack assets through `@includeIf('craft.partials.livewire-styles')` /
   `@includeIf('craft.partials.livewire-scripts')`. `craft:install` writes
   those partials (Livewire tags for the `livewire` stack, inert comments for
   `blade`), so the same theme serves every stack.
5. Theme switching = re-publish assets (`craft:install --theme=X --force`).
   No code regeneration required; see `packages/themes/README.md`.

## Candidate themes (not yet bundled)

- `tabler-lite` — Tabler-inspired look (Tabler itself is MIT ✓)
- `windmill` — Windmill dashboard look (MIT ✓)
- `breeze-dark` — dark mode variant of Asil

Anyone can ship a theme as a standalone package with its own
`craft-theme-{name}` publish tag — CraftPanel picks it up automatically.
