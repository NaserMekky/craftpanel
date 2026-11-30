# Changelog

All notable changes to CraftPanel are documented here. The project follows
[Semantic Versioning](https://semver.org/).

## [0.1.0-alpha.1] — unreleased

The first public alpha: generate a complete Livewire 3, classic Blade +
Tailwind, or headless JSON API admin panel from YAML, then keep it with zero
runtime dependency.

### Added

- **Core engine** — blueprint loader and validator (file/line errors), field
  registry, resolver, relation graph with cycle detection, stub renderer with
  protected regions, manifest store and the generation pipeline.
- **Commands** — `craft:install`, `craft:make`, `craft:validate`,
  `craft:generate` (`--dry-run`, `--force`), `craft:diff`, `craft:rollback`,
  `craft:delete-module`, `craft:schema` and `craft:ui`.
- **Livewire stack** — migrations, models, enums, policies, factories,
  FormRequests, Livewire table/form components, Blade views, routes,
  translations, navigation, permissions seeder and generated Pest tests.
- **Blade stack** — the same blueprints generate resource controllers
  (`index/create/store/show/edit/update/destroy` plus soft-delete `restore`),
  FormRequests, Blade views and HTTP feature tests. No JavaScript framework is
  required; the panel works without Livewire installed.
- **API stack** — the same blueprints generate JSON API controllers
  (`index/store/show/update/destroy` plus soft-delete `restore`), API Resources,
  Sanctum-guarded routes under `/api/craft/{resource}`, per-action permissions
  and JSON feature tests. It writes no views, navigation or translations, so any
  SPA, mobile app or service can consume the panel. `craft:install --stack=api`
  skips the theme/Vite steps and adds `HasApiTokens` to `App\Models\User`.
- **Multi-stack pipeline** — `craft:install --stack=livewire|blade|api` records
  the stack in `craft.yaml`, writes stack-appropriate layout partials, and the
  theme layout includes them with `@includeIf` so one theme serves the visual
  stacks.
- **Shared codegen** — `BuildsModuleCode`/`BuildsProjectCode` traits keep
  naming, models, policies, requests, enums, factories, translations and
  project files identical across stacks.
- **Fields** — string, text, email, phone, url, color, boolean, date, datetime,
  time, integer, decimal, currency, enum, uuid, password, rich editor and more.
- **Relations** — all 11 Eloquent relation types: `belongsTo`, `hasMany`,
  `hasOne`, `hasOneThrough`, `hasManyThrough`, `belongsToMany` (with pivot
  columns), `morphOne`, `morphMany`, `morphTo`, `morphToMany` and
  `morphedByMany`. Polymorphic pivot tables are generated once from the
  `morphToMany` owner, and `through` modules are validated up front.
  `belongsToMany`/`morphToMany` pivot columns are editable in the generated
  visual forms (checkbox + per-row pivot inputs), not just in the Builder.
  Detail screens render read-only panels for reverse relations (`hasMany`,
  `hasOne`, through, morph and many-to-many), eager-loaded by the controller.
- **Soft deletes** — generated restore action, "show deleted" toggle and
  restore test, guarded by the `*.restore` permission.
- **i18n** — bilingual labels and flash messages (EN/AR) with an RTL layout.
- **Translatable content fields** — mark any `string`, `text`, `rich-editor` or
  `markdown` field with `translatable: true` and it is stored as one nullable
  JSON locale map (`{"en": "…", "ar": "…"}`) with an `array` cast. The
  generator writes a dependency-free `App\Models\Concerns\HasTranslations`
  concern (`getTranslation()` with fallback, `setTranslation()`,
  `getTranslations()`), expands request rules per locale (default locale
  required unless nullable, other locales nullable), renders one input per
  locale in the Livewire/Blade forms and reads values with `getTranslation()`
  in tables and detail pages. Search, sort and filter are disabled for these
  fields and `translatable` cannot be combined with `unique`. The API resource
  returns the raw locale map.
- **Asil theme** — RTL-first Tailwind theme, published into the app so it can
  be edited freely.
- **AdminLTE 4 theme** — the first non-Tailwind theme and the proof that
  `stack × theme` is orthogonal: the same generated Livewire/Blade views run
  under Bootstrap 5 + AdminLTE 4. Ships AdminLTE 4.10.0 CSS (LTR + RTL) and JS
  under `public/vendor/craft/adminlte4/`, maps every semantic hook to
  Bootstrap in the theme CSS, and keeps dependency-free sidebar/flash JS.
  Switch with `craft:install --theme=adminlte4 --force`; no regeneration
  needed.
- **Theme Contract v2** — generated views now carry additive semantic hooks
  (`craft-table`, `craft-btn`, `craft-input`, `craft-card`, `craft-nav-link`,
  `craft-flash`, …) on top of their utilities, so a future Bootstrap /
  AdminLTE / Tabler theme can restyle the same screens without forking the
  stack templates. Themes may now ship `js/craft.js` and `public/**` assets;
  `craft:install` publishes them and registers both CSS and JS as Vite
  inputs. Asil gained dependency-free JS (mobile sidebar, flash dismissal) and
  the generated navigation marks the active module with
  `craft-nav-link-active` + `aria-current="page"`. See
  [`docs/adr/005-theme-contract-v2.md`](docs/adr/005-theme-contract-v2.md) and
  [`THEMES.md`](THEMES.md).
- **Icon navigation and parent/child groups** — module `navigation` now accepts
  `parent` (or legacy `group`), `parent_icon`, `icon` and `order`. Free-text
  groups render as collapsible sidebar sections, icons come from the
  dependency-free `CraftPanel\Support\Icons` set, and the UI Builder exposes
  all four controls.
- **Built-in table tools** — generated list screens ship icon-only view/edit/
  delete/restore actions plus a framework-free toolbar: print, CSV export,
  copy to clipboard and column visibility. No DataTables, jQuery, webfont or
  CDN is involved, and printed pages hide the toolbar and row actions.
- **Opt-in DataTables** — `project.tables.engine: datatables` copies a local
  MIT-licensed DataTables 3 bundle into the generated app and adds a small
  Blade partial that initialises it on `[data-craft-table]`. No CDN, npm or
  jQuery is needed; locale strings (including Arabic), RTL layout and Livewire
  re-binding are generated. Server-side search/filters/pagination stay in
  charge, and the API stack ignores the block. The UI Builder exposes the
  engine toggle in Project settings. The default stays dependency-free.
- **Opt-in quick-create** — `quickCreate: true` on a `belongsTo` relation adds a
  modal that creates the related record without leaving the form. It requires
  `<related>.create`, uses the `quick.<column>.<field>` validation namespace,
  refreshes and preselects the related select, and works on both Livewire and
  Blade. The API stack ignores it.
- **Module-specific headings** — a module-level `label: {en: …, ar: …}` gives
  create/edit screens headings such as `Add governorate` / `Edit governorate`
  and `إضافة محافظة` / `تعديل محافظة`; the UI Builder edits it per locale.
- **Full module deletion** — `craft:delete-module {module} [--force]
  [--keep-table]` removes the blueprint, manifest-tagged files and their
  `.bak` backups, route files, sidebar links, permission rows and pivot
  references, `craft.yaml` references and the module's tables/pivots. Fixed
  framework files survive; project files and modules that pointed at the
  deleted one are regenerated, their stale relations are pruned and their
  tables are rebuilt with common rows preserved. Stale `migrations` records
  are removed and route/config/view/permission caches are cleared. Foreign
  keys are disabled during drops, and `--keep-table` still cleans dependent
  tables. The UI Builder delete buttons use the same cleanup.
- **`craft:schema`** — apply blueprint edits to the database without manual
  SQL: regenerate the create migrations, drop the affected Craft tables with
  foreign keys disabled, replay only those migrations and restore rows into
  columns that still exist. `--fresh` discards data, `--drop-only` removes
  tables and migration records, `--dry-run` previews the plan, and an optional
  module limits the rebuild to that module and its dependents.
- **Hardened quick-create** — a module may enable `quickCreate` on several
  `belongsTo` relations at once: Livewire generates one method/ruleset per
  column and Blade selects the matching ruleset with `match ($column)`. The
  Blade preselect is consumed once (no stale selection on later visits), and
  a failed quick-create submission reopens the affected modal. The validator
  also rejects module `label` locales that are not enabled in `craft.yaml`.
- **Reports Lite** — declare `project.reports` in `craft.yaml` and the
  `livewire`/`blade` stacks generate a shared dashboard: one `ReportController`,
  one Blade view, a `craft/reports` route guarded by `report.view`, EN/AR
  translations and a generated Pest test. Reports group a module by a field or
  by `created_at`/`updated_at`/`deleted_at` (day/week/month/year), aggregate
  `count`/`sum`/`avg`/`min`/`max`, and render as dependency-free inline SVG
  bars, lines, donuts or tables — no Chart.js. The validator catches unknown
  modules/fields, non-numeric aggregates, bad granularities, duplicate names
  and locale mismatches with file/line errors. The `api` stack ignores reports.
- **Settings** — declare `project.settings` in `craft.yaml` and the
  `livewire`/`blade` stacks generate a key/value `craft_settings` table, a
  `Setting` model (`Setting::fetch()` / `Setting::store()`), one admin page at
  `craft/settings` guarded by `settings.manage`, EN/AR translations and a
  generated Pest test. Supported types: string, text, email, url, integer,
  decimal, boolean, date, color and select (with options). Defaults, required
  flags and per-locale labels are baked in; the validator rejects duplicate
  or non-snake_case keys, unknown types, bad select options/defaults,
  non-numeric or non-boolean defaults, locale mismatches and a `Setting`
  module/table collision. The `api` stack ignores settings.
- **Activity Log** — set `project.activity_log: true` and the `livewire`/`blade`
  stacks generate a dependency-free audit trail: a `craft_activity_log` table,
  an `Activity` model, a `LogsActivity` trait injected into every generated
  model, a read-only page at `craft/activity` guarded by `activity.view`, EN/AR
  translations and a generated Pest test. Created, updated, deleted and
  restored events are recorded with the acting user; updates store a
  `field => {old, new}` diff while timestamp-only updates are ignored. The
  validator rejects an `Activity` module or a reserved `craft_activity_log`
  table. The `api` stack ignores the activity log.
- **Calendar** — declare `project.calendar.sources` in `craft.yaml` and the
  `livewire`/`blade` stacks generate one month grid that aggregates dates from
  several modules. Each source picks a `date_field` (optionally an `end_field`
  for multi-day events), a `title_field`, a colour and per-locale labels; the
  page has previous/next/today navigation, a source legend and links to each
  module's detail page. It writes `CalendarController`, a dependency-free Blade
  view, a `craft/calendar` route guarded by `calendar.view`, EN/AR translations
  and a generated Pest test. The validator rejects unknown modules/fields,
  non-date fields, duplicate sources, invalid colours and locale mismatches
  with file/line errors. The `api` stack ignores the calendar.
- **Media Library** — `image` and `file` fields are dependency-free: no
  `spatie/laravel-medialibrary`. A single file stores a nullable path string; add
  `multiple: true` to store a JSON array of paths. The generator writes an
  `App\Support\MediaStore` helper (`store`, `storeMany`, `delete`, `deleteMany`,
  `url`, `name`) backed by the Laravel `public` disk and a
  `App\Models\Concerns\HasMediaFields` concern that removes files on force
  delete only. Livewire and Blade get real upload inputs, `enctype`, existing
  previews and replace-on-save behaviour; the API accepts and returns stored
  path strings. Request rules use `image`/`file` (with 2 MB / 10 MB defaults)
  for the visual stacks and `string` for the API, required on create and
  nullable on update. Search, sort and filter are disabled for media columns.
  Generated tests use `Storage::fake('public')` and a real 1×1 PNG (no GD
  needed). Run `php artisan storage:link` after generation. Add `conversions`
  to an `image` field (e.g. `thumb: {width: 320, height: 240}`) to generate
  scaled derivatives with GD on upload; the model exposes `mediaConversions()`,
  previews prefer `thumb`, replacement/force-delete cleans up the derivatives,
  and everything is silently skipped when GD is unavailable.
- **Impersonation** — set `project.impersonation: true` and the
  `livewire`/`blade` stacks generate a support tool: a user picker at
  `craft/impersonation`, session-backed start/stop actions, an amber banner in
  the generated navigation and a generated Pest test. Starting requires
  `impersonation.manage`, refuses self-impersonation and nested sessions, and
  remembers the original user; the stop route stays available to the
  impersonated user so they can always return. The validator rejects an
  `Impersonation` module collision. The `api` stack ignores impersonation.
- **UI Builder (Phase 2)** — `craftpanel/ui-builder` ships a local Livewire
  app at `/craft-builder` (`php artisan craft:ui`, `--serve`). It creates and
  edits `craft/modules/*.yaml` and `craft.yaml`, previews the exact YAML it
  writes, validates before saving, and runs generation from the UI. It
  round-trips every relation type plus `through`, `unique`, `help`,
  `placeholder`, `rows` and module `navigation`, and renaming a module moves
  its YAML file. It is disabled outside the `local` environment unless
  `CRAFT_BUILDER_ENABLED=true`. The builder chrome now ships a locally served
  Font Awesome Free subset (no CDN/npm); generated panels still use the
  dependency-free inline SVG set.
- **Form hints** — `form.placeholder`, `form.help` and `form.rows` are
  generated on text inputs, textareas and translatable controls.
- **Safe regeneration** — generated/hybrid/user file classification, custom
  region preservation, conflict detection with `.bak` backups, stable migration
  timestamps across runs.
- **`craft:status`** — a read-only health dashboard: configured vs generated
  stack, per-module file/permission/relation counts, manual edits that would
  conflict, missing files, blueprint changes not yet generated, and orphaned
  files from removed modules. `--json` makes it CI-friendly.
- **Status diagnostics** — a shared `ProjectInspector` adds expected/actual
  checks for the active stack, the theme actually published on disk (detected
  from file hashes, not only from `craft.yaml`), Vite inputs, panel provider and
  routes, DataTables assets, the storage link and generated-file health. Every
  check names the fix and whether it belongs to the **UI**, the **terminal** or
  **both**. The same data is available in `craft:status --json` under
  `diagnostics` and in the Builder's new `/craft-builder/status` screen, so the
  CLI and browser never disagree.
- **Kitchen-sink E2E** — a throwaway Laravel app is generated, migrated, seeded,
  tested, and then booted with the CraftPanel providers disabled to prove the
  Zero-Runtime promise. The runner takes a stack argument.
- **CI** — Pint, Larastan/PHPStan static analysis at level 6, engine tests on
  PHP 8.3/8.4/8.5, ≥70% coverage gate and the kitchen-sink scenario for
  `livewire`, `blade` and `api`.
- **Tailwind v4 toolchain repair** — `craft:install` now detects a published
  v4 theme and patches `package.json`, the Vite config, the PostCSS config and
  `resources/css/app.css`. This removes the “Unknown word `use strict`” and
  “use tailwindcss directly as a PostCSS plugin” build failures. A
  `tailwind-vite-plugin` diagnostic check reports any missing piece in
  `craft:status --json`.
- **Builder templates and backups** — a local gallery of `crud`, `blog` and
  `inventory` module blueprints, plus a Backups screen that previews a
  dependency-free unified diff before restoring a manifest-tracked `.bak`.
  Path traversal and symlink escapes are refused. The Builder also gained a
  persisted light/dark theme, print/PDF styles and a copy-on-click YAML key
  reference.
- **Local audit log** — `CraftPanel\Audit\AuditLog` appends redacted JSONL
  records for mutating Builder actions and Status fixes to `.craft/audit.log`.
- **Status fix actions** — republish the theme, generate (non-destructive by
  default), `storage:link`, and reinstall the Vite stack from the Status screen;
  each fix re-runs diagnostics and is audited.
- **Developer commands** — `craft:schema-json` emits a draft 2020-12 schema for
  both blueprint kinds, `craft:quality` runs the project's local Pint/PHPStan/
  Pest tools with graceful skips, and `craft:schema-diff` compares the real
  database schema with the blueprints. Diff changes are additive by default;
  drops require both `--allow-destructive` and `--apply`. No new runtime or
  Composer dependency is introduced.
- **Deeper relation control** — relations accept `foreign_key`, `local_key`,
  `owner_key`, `first_key`, `second_key`, `pivot_table`, `morph_type` and `with`.
  They drive Eloquent arguments, migration columns/constraints and nested eager
  loads across Livewire, Blade and API. Validation rejects misplaced or
  malformed keys while keeping all 11 relation types and legacy `foreignKey`
  compatible.
- **Local Font Awesome icon picker** — the builder parses its bundled Font
  Awesome stylesheet into a searchable Solid/Regular/Brands catalogue. Chosen
  classes are stored in `fa_icon`/`parent_fa_icon` for builder chrome, while
  glyphs with an SVG twin keep the generated panel dependency-free.

### PRO package (proprietary, `craftpanel/pro` 0.1.0-alpha.1)

The first commercial companion package. It registers a single generation-time
extension through the new `CraftPanel\Pipeline\Extension` contract, so the MIT
core, stacks and themes stay PRO-agnostic. Everything below is configured under
`project.pro` in `craft.yaml`, is generated as ordinary application code, and
leaves the generated app with **zero runtime dependency** on `craftpanel/pro`.
The `api` stack ignores `project.pro` so one blueprint still produces a headless
JSON API.

- **Multi-Tenancy** — `tenancy: {model, foreign_key, slug_column,
  name_column}` (or `tenancy: true`) generates the tenant model/table, adds a
  nullable `nullOnDelete` foreign key to every other module table that lacks
  it, and writes `TenantContext`, `TenantScope` and `ResolveTenant`. The
  middleware reads `craft.tenant_id` from the session, scopes every generated
  model, fills the foreign key on create, re-registers scopes/listeners safely
  across application refreshes, and clears the context in `terminate()`.
  `CraftTenantController` adds a list/create/switch/delete screen at
  `/craft/tenants` (auth only; reuse your own policy for admin-only access).
- **Import / Export Pro** — `import_export: [Module, …]` generates a CSV
  template, streaming export, upload → 5-row preview → column mapping →
  per-row validated create, and a result report. Uploads are tied to a one-time
  session token and stored on the `local` disk; password fields are excluded;
  translatable columns accept JSON or a plain locale value. Template/export/
  preview/import routes reuse the module's `view`/`create` permissions.
- **Approval Workflows** — `approvals: [Module, …]` generates the polymorphic
  `craft_approvals` table, `CraftApproval` (`submit()`, `approve()`,
  `reject()`, `forRecord()`, pending/approved scopes) and a review queue at
  `/craft/approvals`. Submitting resets a rejected record to pending; notes,
  submitter and reviewer are stored and translated. Viewing/reviewing requires
  the module's `update` permission.
- **Audit UI Pro** — `audit_ui: true` requires the free
  `project.activity_log: true` and adds a searchable, event/subject-filterable
  audit browser at `/craft/audit` with a per-entry old/new diff, guarded by
  `activity.view`. It reads the free activity log; no second table or listener
  is created.
- **Notification Center** — `notifications: true` generates the
  `craft_notifications` table, `CraftNotification` (`notify()`, `unread()`,
  `markAsRead()`), a per-user inbox at `/craft/notifications`, read/read-all
  actions and ownership checks. No email/broadcast dependency.
- **Tree / Nested Manager** — `tree: [Module, …]` adds only the missing
  `parent_id`/`sort_order` columns (a module that already defines one keeps it),
  then generates a recursive tree screen with up/down, re-parent and move-to-root
  actions, cycle protection and sibling-order normalisation at
  `/craft/tree/{module}`. Viewing/moving use the module's `view`/`update`
  permissions.
- **Advanced Reports** — `advanced_reports` accepts one report or a list with
  `type` (`bar`/`line`/`donut`/`table`), `group_by`, `aggregate`
  (`count`/`sum`/`avg`), `column`, `date_column` and per-locale labels. The
  dashboard at `/craft/advanced-reports` renders dependency-free inline SVG
  charts and tables, applies a from/to date range and filters each report by
  the module's `view` permission. It is separate from free Reports Lite at
  `/craft/reports`.
- **Plumbing** — `Extension` contract with validation + project-level file
  operations, `ProjectConfig->raw` for extension configuration, extension stub
  paths and migration timestamping in `Generator`, tagged extension discovery in
  `craft:generate`, guarded PRO tenant registration in the generated
  `CraftPanelServiceProvider`, and `@includeIf('craft.pro-navigation')` in the
  free navigation stubs. The UI Builder round-trips unknown `project` keys
  (including `pro`) instead of dropping them.
- **Validation and tests** — `ProConfig` normalises scalar/list/mapping forms,
  rejects unknown modules, unsupported report types, `sum`/`avg` without a
  column and `audit_ui` without the activity log. Added PRO unit tests plus
  generated feature tests for every feature; the E2E kitchen-sink runs the PRO
  blueprint through `blade` (83 tests) and `livewire` (77 tests), then boots the
  app with the CraftPanel providers disabled to prove zero runtime dependency.
- **Docs** — `docs/pro/` covers configuration, each feature, generated routes/
  permissions, regeneration, pricing and licensing.

### Fixed

- Livewire `belongsToMany` forms now keep the full validated payload for
  `sync()` while stripping pivot fields only from `create()`/`update()`, so
  selected relations are actually saved.

### Known limitations

- Reverse relation panels are read-only; add/edit stays with the related
  module's own screens. Livewire links a related record to its index because
  the Livewire stack has no show page (Blade links to the show page).
- One stack per project; the `filament` and `inertia` stacks are planned for
  later phases. The `api` stack is headless: it ships no UI, auth screens or
  token-management endpoints (issue tokens from your own code).
- Reports Lite renders only on the `livewire` and `blade` stacks; the `api`
  stack has no JSON report endpoint yet. Charts are intentionally lightweight
  (no Chart.js), so there are no tooltips or client-side interactions.
