# Changelog

All notable changes to CraftPanel are documented here. The project follows
[Semantic Versioning](https://semver.org/).

## [0.1.0-alpha.1] — unreleased

The first public alpha: generate a complete Livewire 3 or classic Blade +
Tailwind admin panel from YAML, then keep it with zero runtime dependency.

### Added

- **Core engine** — blueprint loader and validator (file/line errors), field
  registry, resolver, relation graph with cycle detection, stub renderer with
  protected regions, manifest store and the generation pipeline.
- **Commands** — `craft:install`, `craft:make`, `craft:validate`,
  `craft:generate` (`--dry-run`, `--force`), `craft:diff`, `craft:rollback`,
  `craft:ui`.
- **Livewire stack** — migrations, models, enums, policies, factories,
  FormRequests, Livewire table/form components, Blade views, routes,
  translations, navigation, permissions seeder and generated Pest tests.
- **Blade stack** — the same blueprints generate resource controllers
  (`index/create/store/show/edit/update/destroy` plus soft-delete `restore`),
  FormRequests, Blade views and HTTP feature tests. No JavaScript framework is
  required; the panel works without Livewire installed.
- **Multi-stack pipeline** — `craft:install --stack=livewire|blade` records the
  stack in `craft.yaml`, writes stack-appropriate layout partials, and the
  theme layout includes them with `@includeIf` so one theme serves both stacks.
- **Shared codegen** — `BuildsModuleCode`/`BuildsProjectCode` traits keep
  naming, models, policies, requests, enums, factories, translations and
  project files identical across stacks.
- **Fields** — string, text, email, phone, url, color, boolean, date, datetime,
  time, integer, decimal, currency, enum, uuid, password, rich editor and more.
- **Relations** — `belongsTo`, `hasMany`, `belongsToMany` (with pivot columns)
  and `morphMany`/`morphTo`.
- **Soft deletes** — generated restore action, "show deleted" toggle and
  restore test, guarded by the `*.restore` permission.
- **i18n** — bilingual labels and flash messages (EN/AR) with an RTL layout.
- **Asil theme** — RTL-first Tailwind theme, published into the app so it can
  be edited freely.
- **UI Builder (Phase 2)** — `craftpanel/ui-builder` ships a local Livewire
  app at `/craft-builder` (`php artisan craft:ui`, `--serve`). It creates and
  edits `craft/modules/*.yaml` and `craft.yaml`, previews the exact YAML it
  writes, validates before saving, and runs generation from the UI. It is
  disabled outside the `local` environment unless `CRAFT_BUILDER_ENABLED=true`.
- **Safe regeneration** — generated/hybrid/user file classification, custom
  region preservation, conflict detection with `.bak` backups, stable migration
  timestamps across runs.
- **Kitchen-sink E2E** — a throwaway Laravel app is generated, migrated, seeded,
  tested, and then booted with the CraftPanel providers disabled to prove the
  Zero-Runtime promise. The runner takes a stack argument.
- **CI** — Pint, engine tests on PHP 8.3/8.4/8.5, ≥70% coverage gate and the
  kitchen-sink scenario for both `livewire` and `blade`.

### Fixed

- Livewire `belongsToMany` forms now keep the full validated payload for
  `sync()` while stripping pivot fields only from `create()`/`update()`, so
  selected relations are actually saved.

### Known limitations

- `unique` validation rules are deferred to v0.2 (update would fail on the
  current row); pivot data is exposed on the model but not editable in the UI.
- One stack per project; the `api`, `filament` and `inertia` stacks are
  planned for later phases.
- The UI Builder does not rename modules or edit `navigation`, `unique`,
  `help`, `placeholder` or `rows` yet (existing values are preserved).
