# ADR 005: Theme Contract v2 — semantic hooks and theme-owned assets

- **Status:** Accepted (2026-11)
- **Context:** Stacks generate the CRUD screens; themes own the look. In
  Theme Contract v1 the generated Blade/Livewire views carried Tailwind
  utility classes directly. That made the first theme (Asil) work, but it
  coupled every stack template to Tailwind: a Bootstrap 5 / AdminLTE 4 theme
  would either need to fork the stack stubs or ship Tailwind alongside
  Bootstrap. The theme contract also only published `views/` + `css/`, so a
  theme could not own JavaScript or public assets (icons, fonts, images).
- **Decision:**
  - Generated views carry **additive semantic hooks** — `craft-page`,
    `craft-table`, `craft-btn`, `craft-input`, `craft-card`, `craft-badge`,
    `craft-nav-link`, `craft-flash`, … — *in addition to* the existing
    utilities. Nothing is removed, so Asil keeps its exact look and existing
    apps regenerate without visual changes.
  - Themes style the hooks. A Tailwind theme may map them to utilities; a
    Bootstrap/AdminLTE theme maps them to Bootstrap classes in its own CSS.
  - The theme contract is extended to optional `js/craft.js` and
    `public/**` assets. `craft:install` registers the published CSS **and**
    JS entry points in the app's Vite inputs; public assets are published to
    `public/vendor/craft/{theme}`.
  - Layout behaviour that used to depend on Alpine (mobile sidebar, flash
    dismissal) moves into the theme's vanilla JS, so the same layout works on
    the `blade` stack (no Livewire/Alpine) and the `livewire` stack.
  - The generated navigation marks the active module with
    `craft-nav-link-active` and `aria-current="page"`, using route names only
    — no theme-specific code.
  - Form fields expose their responsive width as `data-craft-span="1…12"`, so
    a theme can rebuild the grid without parsing Tailwind utility classes.
- **Consequences:**
  - Adding a theme is a theme-package job, not a stack change. AdminLTE 4,
    Tabler, Bootstrap and dark variants become cheap.
  - The semantic hook list is now a public API. It is documented in
    `THEMES.md` and asserted by the pipeline tests, so accidental removals
    fail CI.
  - Stacks remain Tailwind-utility output for users who edit generated views;
    themes that do not use Tailwind simply override the hooks.
  - No runtime dependency: the theme files are copied into the app once and
    can be edited or deleted like any other app asset.
- **Alternatives considered:**
  - **Fork stack stubs per CSS framework** — rejected: multiplies the
    maintenance surface and breaks “one stack × every theme”.
  - **Runtime theme packages** — rejected: violates the Zero Runtime
    Dependency promise.
  - **Tailwind-only forever** — rejected: excludes the large Bootstrap /
    AdminLTE audience and forces a rewrite later anyway.
