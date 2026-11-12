# AdminLTE 4 theme

Bootstrap 5 + [AdminLTE 4](https://adminlte.io) shell for CraftPanel.

## Assets

| File | Source | License |
|---|---|---|
| `public/css/adminlte.min.css` | `admin-lte@4.10.0/dist/css/adminlte.min.css` | MIT (ColorlibHQ) |
| `public/css/adminlte.rtl.min.css` | `admin-lte@4.10.0/dist/css/adminlte.rtl.min.css` | MIT (ColorlibHQ) |
| `public/js/adminlte.min.js` | `admin-lte@4.10.0/dist/js/adminlte.min.js` | MIT (ColorlibHQ) |
| `public/LICENSE-AdminLTE.txt` | AdminLTE repository | MIT |
| `public/LICENSE-Bootstrap.txt` | Bootstrap repository | MIT |

`adminlte.min.css` is self-contained: it includes Bootstrap 5's compiled CSS.
The layout loads it with a plain `<link>`; RTL locales load
`adminlte.rtl.min.css` instead.

`adminlte.min.js` does **not** bundle Bootstrap's JavaScript. It is published
for apps that later add `bootstrap.bundle.min.js`; the bundled layout does not
load it and does not need it.

## Theme-owned files

- `views/craft/layouts/app.blade.php` — AdminLTE shell implementing Theme
  Contract v2.
- `css/craft.css` — maps every `craft-*` hook to Bootstrap/AdminLTE styles.
  Loaded through Vite after the AdminLTE CSS.
- `js/craft.js` — dependency-free mobile drawer (toggles
  `body.sidebar-open`) and flash dismissal.

Do not load Tailwind alongside this theme: the generated views keep Tailwind
utility classes for Asil, and Tailwind's preflight/utilities would conflict
with Bootstrap.

## Updating AdminLTE

1. Replace the three files under `public/` from the new
   `admin-lte@<version>/dist/` release.
2. Update the version in this file, `THEMES.md`, and `CHANGELOG.md`.
3. Run `tests/Commands/CommandsTest.php` and an E2E run with
   `php e2e/run.php demo-app blade adminlte4`.
