# CraftPanel — Complete Guide

> **Version:** `0.1.0-alpha.1` — local alpha.
> **License:** the core, stacks, themes and UI Builder are MIT; `craftpanel/pro` is commercial.
> **Idea:** describe your modules in YAML and CraftPanel generates a complete Laravel admin panel — plain code you own, with **zero runtime dependency** on CraftPanel after generation.

This guide covers every package, installation, the full blueprint format, the free features, PRO, the commands, safe regeneration and deployment. Per-feature references live in [`docs/`](../) and [`docs/pro/`](../pro/README.md).

---

## Contents

1. [Overview](#1-overview)
2. [Requirements](#2-requirements)
3. [Packages](#3-packages)
4. [Installation](#4-installation)
5. [Quick workflow](#5-quick-workflow)
6. [Project settings: `craft.yaml`](#6-project-settings-craftyaml)
7. [Module files](#7-module-files)
8. [Field types](#8-field-types)
9. [Relations](#9-relations)
10. [Optional free features](#10-optional-free-features)
11. [Stacks and themes](#11-stacks-and-themes)
12. [Permissions](#12-permissions)
13. [Commands](#13-commands)
14. [UI Builder](#14-ui-builder)
15. [Safe regeneration](#15-safe-regeneration)
16. [The PRO package](#16-the-pro-package)
17. [Deployment](#17-deployment)
18. [Troubleshooting](#18-troubleshooting)
19. [FAQ](#19-faq)
20. [Pricing and licensing](#20-pricing-and-licensing)
21. [Documentation map](#21-documentation-map)

---

## 1. Overview

CraftPanel is a **local-first** admin-panel generator that runs inside your own Laravel app:

```
craft.yaml + craft/modules/*.yaml
            │
            ▼
   craft:validate → craft:diff → craft:generate
            │
            ▼
 Laravel app (migrations/models/controllers/views/routes/tests)
```

Core principles:

- **YAML is the single source of truth.** Fields, relations, permissions and reports are all declared in files.
- **Zero runtime dependency.** After generation the app does not need `craftpanel/*` at runtime; you can remove the packages and the panel keeps working.
- **Open Core.** The free tier is complete and MIT-licensed, including commercial use. PRO is an optional commercial add-on.
- **`stack` is separate from `theme`.** The same blueprint can produce Livewire, Blade or a JSON API, and each visual stack supports multiple themes.
- **Safe regeneration.** Hand edits inside protected regions survive, and conflicts are detected before anything is written.

---

## 2. Requirements

| Requirement | Version / notes |
|---|---|
| PHP | `^8.3` |
| Laravel | `^12.0` or `^13.0` (`illuminate/*`) |
| Database | MySQL / PostgreSQL / SQLite (the engine is agnostic) |
| `livewire/livewire` | Only for the `livewire` stack (pulled in by the package) |
| `laravel/sanctum` | Only for the `api` stack (pulled in by the package) |
| `spatie/laravel-permission` | Pulled in by every CRUD stack |
| Node + Vite | For the visual stacks when building theme assets (Tailwind/Bootstrap) |
| Composer | 2.x |

> GD and Imagick are not required: media uploads are dependency-free, and the generated tests use a real embedded 1×1 PNG. Optional image conversions use GD when present and are silently skipped otherwise.

---

## 3. Packages

The project is a monorepo; every package can be installed separately:

| Package | Role | Depends on |
|---|---|---|
| `craftpanel/core` | Blueprint engine, resolver, generator, commands, manifest | `illuminate/*`, `symfony/yaml` |
| `craftpanel/stack-livewire` | Livewire 3 table/form components | core + Livewire |
| `craftpanel/stack-blade` | Resource controllers, FormRequests and Blade views (no Livewire) | core |
| `craftpanel/stack-api` | JSON controllers, API Resources and routes | core + Sanctum |
| `craftpanel/themes` | **Asil** (Tailwind, RTL-first) and **AdminLTE 4** (Bootstrap, MIT) | core |
| `craftpanel/ui-builder` | Local browser-based blueprint editor | core + Livewire |
| `craftpanel/pro` | Commercial add-ons (multi-tenancy, import/export, approvals, …) | core — generation time only |

Repository layout:

```
packages/
  core/            # engine and commands
  stacks/
    livewire/      # Livewire stack
    blade/         # Blade stack
    api/           # JSON API stack
  themes/          # asil + adminlte4
  ui-builder/      # local builder
  pro/             # commercial package (separate license)
demo-app/          # blueprint exercising every free feature
demo-app-pro/      # same app plus every PRO feature
docs/              # documentation
e2e/               # full generate → migrate → test scenario
```

---

## 4. Installation

### 4.1 From this repository (alpha)

The packages are **not on Packagist yet**. Install them from a local clone with Composer path repositories:

```bash
# Inside the Laravel app that will host the panel
composer config repositories.craftpanel path "/path/to/craftpanel/packages/*"

# Pick one stack + themes for a visual stack
composer require craftpanel/stack-livewire craftpanel/themes
# or
composer require craftpanel/stack-blade craftpanel/themes
# or (headless)
composer require craftpanel/stack-api
```

Optional:

```bash
composer require craftpanel/ui-builder   # local visual editor
composer require craftpanel/pro          # licensees only
```

### 4.2 Once published on Packagist

```bash
composer require craftpanel/stack-blade craftpanel/themes
php artisan craft:install --stack=blade --theme=asil
```

### 4.3 Auth scaffold

The visual stacks use the `auth` middleware, so the panel needs a login page. Breeze is the quickest option:

```bash
composer require laravel/breeze --dev
php artisan breeze:install blade
npm install && npm run build
```

The `api` stack needs no login page: its routes use `auth:sanctum` and you issue tokens from your own code.

### 4.4 Run `craft:install`

```bash
php artisan craft:install --stack=blade --theme=asil
```

It does the following:

1. Creates `craft.yaml` and `craft/modules/` if missing.
2. For visual stacks: publishes the theme into `resources/views/craft/`, `resources/css/craft.css`, `resources/js/craft.js`, writes `resources/views/craft/partials/livewire-{styles,scripts}.blade.php`, and adds the CSS/JS to the Vite inputs.
3. Registers `App\Providers\CraftPanelServiceProvider`, which loads `routes/craft/*.php` under `web` and `routes/api-craft/*.php` under `/api`.
4. Adds `HasRoles` to `App\Models\User` (`HasApiTokens` for the API stack).
5. Guards the optional PRO tenant middleware registration when tenancy is enabled.

Options:

| Option | Meaning |
|---|---|
| `--stack=livewire\|blade\|api` | Stack |
| `--theme=asil\|adminlte4` | Theme (visual stacks only) |
| `--force` | Re-publish existing theme files (when switching themes) |
| `--skip-user-patch` | Don't patch the `User` model (add the traits yourself) |

> If you enable `project.pro.tenancy` later, run `php artisan craft:install` once more so `ResolveTenant` is pushed into the `web` group.

### 4.5 First run

```bash
php artisan migrate
php artisan db:seed --class=CraftPermissionsSeeder
php artisan tinker --execute="App\Models\User::first()->assignRole('admin')"
php artisan serve
# open http://127.0.0.1:8000/craft/projects
```

---

## 5. Quick workflow

```bash
# 1) New module with quick fields, generated immediately
php artisan craft:make Project --fields="name:string, status:enum?options=draft|active|done"

# 2) Edit the blueprint or add relations in craft/modules/project.yaml

# 3) Validate, preview, generate
php artisan craft:validate
php artisan craft:diff
php artisan craft:generate

# 4) Database + permissions
php artisan migrate
php artisan db:seed --class=CraftPermissionsSeeder
```

The complete free-feature blueprint lives in [`demo-app/`](../../demo-app/); the PRO version is in [`demo-app-pro/`](../../demo-app-pro/).

---

## 6. Project settings: `craft.yaml`

```yaml
schema: 1
project:
  name: CraftFlow
  stack: blade                 # livewire | blade | api
  theme: asil                  # asil | adminlte4
  locales: [en, ar]
  default_locale: en

  activity_log: true
  impersonation: true

  reports:
    - name: projects_by_status
      module: Project
      type: bar
      group_by: status
      aggregate: count
      label: {en: Projects by status, ar: المشاريع حسب الحالة}

  settings:
    - key: site_name
      type: string
      default: CraftFlow
      required: true
      label: {en: Site name, ar: اسم الموقع}

  calendar:
    sources:
      - module: Task
        date_field: due_date
        title_field: title
        label: {en: Task due dates, ar: مواعيد المهام}

  pro:                          # optional — see section 16
    notifications: true
```

| Key | Values | Notes |
|---|---|---|
| `schema` | `1` | Blueprint format version |
| `name` | string | App/panel name |
| `stack` | `livewire`, `blade`, `api` | One stack per project |
| `theme` | `asil`, `adminlte4` | Visual stacks |
| `locales` | list | Translations are generated for every locale |
| `default_locale` | one of `locales` | Form/translation fallback locale |
| `reports` | list | Reports Lite — section 10.1 |
| `settings` | list | Settings page — section 10.2 |
| `activity_log` | `true/false` | Activity log — section 10.3 |
| `calendar` | `{sources: [...]}` or a list | Calendar — section 10.4 |
| `impersonation` | `true/false` | Impersonation — section 10.5 |
| `pro` | mapping | PRO package — section 16 |

> Unknown project keys are preserved as-is (important for PRO and the UI Builder) but are not acted on.

---

## 7. Module files

Each module lives in `craft/modules/{Module}.yaml`; the name is **singular** `StudlyCase`.

```yaml
schema: 1
module: Project                 # required — singular StudlyCase
label: {en: project, ar: مشروع}  # optional — singular name in "Add …" / "Edit …"
navigation:                     # optional — icon sidebar placement
  parent: Work                  # free-text parent group
  parent_icon: briefcase
  icon: folder
  order: 10
table: projects                 # optional — inferred
model: App\Models\Project       # optional — inferred
softDeletes: true
timestamps: true
permissions: [view, create, update, delete, restore, forceDelete]

fields:
  - name: name
    type: string
    length: 191
    unique: true
    rules: [required, max:191]
    list: {show: true, searchable: true, sortable: true}
    form: {colSpan: 6, placeholder: "Project name"}
    label: {en: Name, ar: الاسم}

  - name: status
    type: enum
    options: [planning, active, done]
    default: planning
    rules: [required]
    list: {show: true, badge: true, filter: true}
    label: {en: Status, ar: الحالة}

relations:
  - type: belongsTo
    related: Client
    display: name

  - type: belongsToMany
    related: Tag
    display: name
    pivot:
      fields:
        - {name: note, type: string, default: ''}

  - type: hasMany
    related: Task
    foreignKey: project_id

  - type: morphMany
    related: Comment
    name: commentable
```

| Key | Required | Notes |
|---|---|---|
| `schema` | yes | `1` |
| `module` | yes | Singular StudlyCase; derives table/model/routes/permissions |
| `label` | no | Singular label per locale; used in `Add …` / `Edit …` headings. Falls back to the humanised module name |
| `table` | no | Custom table name |
| `model` | no | Custom model FQCN |
| `softDeletes` | no | Adds `deleted_at` and enables `restore` |
| `timestamps` | no | Defaults to `true` |
| `permissions` | no | Defaults to `[view, create, update, delete]`; allowed: `view`, `create`, `update`, `delete`, `restore`, `forceDelete` |
| `fields` | practically yes | Field list |
| `relations` | no | All relations are declared here (not as a `type: relation` field) |
| `navigation` | no | `parent`, `parent_icon`, `icon`, `order` for the icon sidebar |

> `softDeletes: true` plus a `restore` permission generates a restore action and route in both visual stacks and the API.

### 7.1 Navigation and headings

`navigation.parent` groups modules under a collapsible sidebar entry. Any free-text
group name is accepted; when two modules share a parent, the first module's
`parent_icon` is used. Without a parent the module is a top-level link. Icons
come from the built-in, dependency-free `CraftPanel\Support\Icons` set (the UI
Builder lists the available names), and `order` controls sorting inside the
group. The generated toggle emits `aria-expanded="true|false"` and the CSS
(theme `craft-*` hooks) owns visibility, so a parent group is only open on its
active route or after an explicit click.

Create and edit screens use the module's singular `label` when present:

```yaml
label: {en: governorate, ar: محافظة}
```

This generates `Add governorate` / `Edit governorate` in English and
`إضافة محافظة` / `تعديل محافظة` in Arabic. Without a `label`, the StudlyCase
module name is humanised in English.

### 7.2 Built-in table tools

Generated list screens include small icon-only row actions (view, edit, delete,
restore) and a framework-free toolbar with **print**, **CSV export**, **copy to
clipboard** and **column visibility**. The toolbar operates on the rendered
table DOM, so it needs no DataTables, jQuery, webfont or CDN, and the generated
app keeps working without CraftPanel installed. CSV/copy export the visible
columns and rows. Printed pages hide the toolbar, row actions and navigation.

### 7.3 Opt-in DataTables

The default stays framework-free. To get the full DataTables search/sort UI,
opt in from the blueprint:

```yaml
project:
  tables:
    engine: datatables   # default: builtin
    page_length: 25      # optional, positive integer
    searching: true      # optional, default true
    ordering: true       # optional, default true
    info: false          # optional, default false
```

`craft:generate` then writes a **local MIT-licensed DataTables 3 bundle** into
`public/vendor/craft/datatables/` (no CDN, no npm step, no jQuery) plus a small
Blade partial that initialises it on `[data-craft-table]`. Language strings are
generated per configured locale under `lang/{locale}/craft/datatables.php`;
`dir="rtl"` pages get RTL layout and right-aligned search. Livewire tables
destroy and rebind the instance after each morph. Server-side search, filters
and pagination remain the source of truth, so DataTables paging stays off by
default (`paging: false`) to avoid a second, page-local pager.

The `api` stack ignores `project.tables` entirely, so one blueprint can still
generate all three stacks. Generated apps own the copied files and keep working
after CraftPanel is uninstalled.

---

## 8. Field types

| Type | Database column | Form widget | Notes |
|---|---|---|---|
| `string` | varchar | text input | Optional `length` |
| `text` | text | textarea | Full width |
| `rich-editor` | longText | textarea | HTML |
| `markdown` | longText | textarea | Markdown |
| `integer` | integer | number | |
| `decimal` | decimal | number | `precision` / `scale` |
| `currency` | decimal | number | Currency formatting in displays |
| `boolean` | boolean | toggle | Filtered by default |
| `date` | date | date picker | |
| `datetime` | dateTime | date/time picker | |
| `time` | time | time picker | |
| `enum` | varchar | select | Generates a PHP enum + default badge |
| `select` | varchar | select | Requires `options`, no enum |
| `multiselect` | json | multi-select | `array` cast |
| `tags` | json | tags input | `array` cast |
| `email` | varchar | email | |
| `phone` | varchar | phone | |
| `url` | varchar | url | |
| `password` | varchar | password | Excluded from import/export |
| `color` | varchar(7) | color picker | |
| `json` | json | JSON editor | `array` cast |
| `uuid` | uuid | text input | |
| `image` | varchar or json | upload | `multiple: true` stores an array |
| `file` | varchar or json | upload | Same behaviour |

### 8.1 Field keys

| Key | Meaning |
|---|---|
| `name` | snake_case field name |
| `type` | One of the types above |
| `length` | String column length |
| `precision` / `scale` | `decimal`/`currency` precision |
| `nullable` | Allow empty values |
| `unique` | Unique index + `Rule::unique()->ignore()` on update |
| `default` | Default value |
| `options` | `enum`/`select` values (required for both) |
| `rules` | Standard Laravel validation rules |
| `list` | Table column settings |
| `form` | Form field settings |
| `label` | Translation map `{en: …, ar: …}` |
| `translatable` | One JSON value per locale — text fields only |
| `multiple` | `image`/`file` only |
| `conversions` | `image` only — named derivative sizes (see 8.6) |

### 8.2 `list` keys

| Key | Default |
|---|---|
| `show` | `true`, except long text, media and JSON |
| `searchable` | `false` (forced off for translatable/media fields) |
| `sortable` | `true` for sortable types |
| `filter` | `true` for `enum`/`select`/`boolean` |
| `badge` | `true` for `enum` |

### 8.3 `form` keys

| Key | Default |
|---|---|
| `colSpan` | `6` (`12` for long text), range 1–12 |
| `help` | Helper text below the input |
| `placeholder` | Placeholder text |
| `rows` | Textarea rows |

### 8.4 Validation rules

`rules` are passed to the generated FormRequest/Livewire component unchanged (standard Laravel rules: `required`, `nullable`, `string`, `integer`, `numeric`, `email`, `url`, `min`, `max`, `in`, `date`, `after`, `before`, `regex`, …). Specifics:

- `unique` becomes `Rule::unique(table, column)->ignore($record)` on update.
- Translatable fields expand to one rule per locale: `headline` → `array`; `headline.en` → `required` (or `nullable`); other locales → `nullable`.
- Media is validated as `image`/`file` (2 MB images, 10 MB files by default) and as `string` in the API.
- `max` on a string also constrains the generated column length when `length` is absent.

### 8.5 Translatable fields

```yaml
fields:
  - name: headline
    type: string
    translatable: true
    rules: [required, max:160]
    label: {en: Headline, ar: العنوان}
```

- Stored in one nullable JSON column: `{"en":"…","ar":"…"}`, cast to `array`.
- Generates `App\Models\Concerns\HasTranslations`:

```php
$project->getTranslation('headline');        // current locale, then fallback
$project->getTranslation('headline', 'ar');
$project->setTranslation('headline', 'ar', 'العنوان');
$project->getTranslations('headline');
```

- Forms render one input per locale; the API returns the raw locale map.
- Cannot be combined with `unique`; search/sort/filter are disabled.

### 8.6 Media

```yaml
fields:
  - name: cover
    type: image
    rules: [required, max:2048]
    conversions:
      thumb: {width: 320, height: 240}
      card: {width: 640, quality: 80}
  - name: attachments
    type: file
    multiple: true
    nullable: true
```

- Stored on the `public` disk via `App\Support\MediaStore` (no extra package).
- `HasMediaFields` on the model; files are deleted on force delete.
- Replace-on-save with a preview of the existing file.
- Run `php artisan storage:link` once after generation.
- In the API only stored path strings are accepted/returned.

**Image conversions (optional).** Add `conversions` to an `image` field to
generate scaled derivatives after every upload. Each entry accepts `width`,
`height`, and `quality` (1–100); at least one of `width`/`height` is required.
Images are scaled down proportionally and never upscaled. Derivatives are
written next to the original as `photo_thumb.jpg`, and the generated preview
partial prefers `thumb` before falling back to the original file. Replacing or
force-deleting a record removes the derivatives along with the original.

Conversions use GD and are silently skipped when the extension is unavailable,
so uploads and the generated test suite keep working on servers without GD
(the file itself is always stored). The UI Builder preserves conversions
declared in YAML; edit them in the blueprint file.

---

## 9. Relations

All relations are declared under `relations`, not as a `type: relation` field (that field type is rejected by `craft:validate`).

| Type | Required keys | What it generates | UI |
|---|---|---|---|
| `belongsTo` | `related` | FK column + index + `belongsTo` method | Select in forms, display column in lists |
| `hasMany` | `related` | No column | Read-only panel on show/edit |
| `hasOne` | `related` | No column | Read-only panel |
| `hasOneThrough` | `related`, `through` | No column | Read-only panel |
| `hasManyThrough` | `related`, `through` | No column | Read-only panel |
| `belongsToMany` | `related` | Pivot table (+ `pivot.fields`) | Multi-select + inline pivot editing |
| `morphOne` | `related`, `name` | Morph columns on the other side | Read-only panel |
| `morphMany` | `related`, `name` | Morph columns on the other side | Read-only panel |
| `morphTo` | `name` | Uses existing morph columns | Select by type |
| `morphToMany` | `related`, `name` | Polymorphic pivot table | Multi-select + pivot |
| `morphedByMany` | `related`, `name` | Reuses the same pivot (generated once) | Multi-select + pivot |

### 9.1 Relation syntax

```yaml
relations:
  - type: belongsTo
    related: Client
    foreignKey: client_id       # optional — inferred
    display: name               # label column in selects
    nullable: true              # optional — allows the FK to be NULL

  - type: hasMany
    related: Task
    foreignKey: project_id

  - type: hasManyThrough
    related: Task
    through: Project            # must exist

  - type: belongsToMany
    related: Tag
    display: name
    pivot:
      fields:
        - {name: order, type: integer, default: 0}
        - {name: note, type: string, default: ''}

  - type: morphMany
    related: Comment
    name: commentable

  - type: morphToMany
    related: Tag
    name: taggable
    display: name
    pivot:
      fields:
        - {name: note, type: string, default: ''}

  - type: morphedByMany       # inverse side in the Tag module
    related: Project
    name: taggable
```

Keys:

| Key | Use |
|---|---|
| `type` | Relation type |
| `related` | Related module (StudlyCase) |
| `name` | Morph name (required for morph relations) |
| `display` | Label column in selects |
| `foreignKey` or `field` | Foreign-key column name |
| `through` | Intermediate module for through relations |
| `nullable` | Makes a `belongsTo` FK nullable (migration + validation) |
| `pivot.fields` | Extra pivot columns (`name`/`type`/`default`) |
| `quickCreate` | `true` on a `belongsTo` relation to add a quick-create modal (see below) |

### 9.2 Opt-in quick-create

Set `quickCreate: true` on a `belongsTo` relation to let users create the related
record without leaving the form:

```yaml
relations:
  - type: belongsTo
    related: Client
    display: name
    quickCreate: true
```

Rules:

- Only `belongsTo` relations are eligible; other relation types ignore the key.
- The current user must have `<related>.create` (for example `client.create`);
  the modal is hidden and the endpoint is denied without it.
- The modal contains the related module's fillable fields. Validation messages
  use the `quick.<column>.<field>` namespace, so normal form rules stay intact.
- On success the related select is refreshed and preselected. Livewire uses
  `wire:submit`/`wire:model`; Blade uses a POST endpoint and a hidden dialog
  revealed by `data-craft-quick-open`.
- The API stack ignores `quickCreate` (there is no HTML form to extend).

`craft:validate` enforces:

- `related` and `through` must reference defined modules.
- Relations must not create unsortable FK cycles.
- `pivot` is only allowed on `belongsToMany`/`morphToMany`/`morphedByMany`, and must contain `fields`.
- Reverse relations are **read-only** in the panel, with links to related records.
- A polymorphic pivot table is generated once.

---

## 10. Optional free features

Everything below works on `livewire` and `blade`; the `api` stack ignores it silently.

### 10.1 Reports Lite

```yaml
project:
  reports:
    - name: tasks_by_priority
      module: Task
      type: bar                 # bar | line | donut | table
      group_by: priority        # a field, or created_at/updated_at/deleted_at
      aggregate: count          # count | sum | avg | min | max
      label: {en: Tasks by priority, ar: المهام حسب الأولوية}

    - name: budget_by_status
      module: Project
      type: bar
      group_by: status
      aggregate: sum
      field: budget             # required for non-count aggregates

    - name: tasks_created_monthly
      module: Task
      type: line
      group_by: created_at
      date_granularity: month   # day | week | month | year
      aggregate: count
      limit: 12                 # 1..100
```

- Generates `ReportController`, `/craft/reports`, routes, translations and a test.
- Dependency-free inline SVG charts (no Chart.js).
- Permission: `report.view` (granted to `admin` by the seeder).
- `field` is required for `sum`/`avg`/`min`/`max` and must be `integer`/`decimal`/`currency`.
- `deleted_at` requires `softDeletes: true`.

### 10.2 Settings

```yaml
project:
  settings:
    - key: site_name
      type: string
      default: CraftFlow
      required: true
      label: {en: Site name, ar: اسم الموقع}

    - key: default_currency
      type: select
      options: [USD, EUR, SAR]
      default: USD

    - key: maintenance_mode
      type: boolean
      default: false
```

- Types: `string`, `text`, `email`, `url`, `integer`, `decimal`, `boolean`, `date`, `color`, `select`.
- Generates the `craft_settings` table, `App\Models\Setting`, `/craft/settings`, routes, translations and a test.
- Permission: `settings.manage`.

```php
Setting::fetch('site_name');
Setting::store('site_name', 'CraftFlow');
```

### 10.3 Activity log

```yaml
project:
  activity_log: true
```

- `craft_activity_log` table, `Activity` model, and a `LogsActivity` trait added to every generated model.
- Records `created` / `updated` / `deleted` / `restored`, the acting user, and a `field => {old, new}` diff.
- Read-only page: `/craft/activity`.
- Permission: `activity.view`.
- PRO's `audit_ui` builds on the same table with no extra migration.

### 10.4 Calendar

```yaml
project:
  calendar:
    sources:
      - module: Task
        date_field: due_date
        title_field: title
        label: {en: Task due dates, ar: مواعيد المهام}

      - module: Project
        date_field: start_date
        end_field: due_date      # multi-day event (optional)
        title_field: name
        color: '#0ea5e9'
        label: {en: Projects, ar: المشاريع}
```

- Generates `CalendarController`, a dependency-free month grid with previous/next/today navigation and a source legend.
- Route: `/craft/calendar`; permission: `calendar.view`.
- `created_at`/`updated_at`/`deleted_at` can be used as the date field.

### 10.5 Impersonation

```yaml
project:
  impersonation: true
```

- Generates `ImpersonationController`, `/craft/impersonation`, start/stop routes, an amber banner in the navigation, translations and a test.
- Permission: `impersonation.manage` to start a session.
- Refuses self-impersonation and nested sessions, stores the original user in the session, and always lets the impersonated user return.

---

## 11. Stacks and themes

### 11.1 Stack comparison

| | `livewire` | `blade` | `api` |
|---|---|---|---|
| UI | Livewire 3 components + Blade | Controllers + Blade | JSON only |
| Livewire | Required | Not required | Not required |
| Auth | session (`auth`) | session (`auth`) | Sanctum (`auth:sanctum`) |
| Routes | `/craft/{modules}` | `/craft/{modules}` | `/api/craft/{modules}` |
| Best for | Rich interactive panels | Lightweight/classic apps | Mobile/SPA/integrations |

Shared generated output:

- Migrations, models, enums, policies, factories.
- FormRequests (visual stacks) or controller validation.
- `CraftPermissionsSeeder`, `tests/Craft/CraftTestSupport.php`, and a Pest test per module.
- Translation files for every `locales` entry.

API notes:

- List endpoints support `search`, `sort`, `direction`, field filters and `trashed=1`, paginated at 15 per page.
- Use a Sanctum token:

```php
$token = App\Models\User::first()->createToken('mobile')->plainTextToken;
```

```bash
curl -H "Authorization: Bearer $TOKEN" \
  "http://127.0.0.1:8000/api/craft/projects?search=alpha&sort=name&direction=asc"
```

### 11.2 Themes

| Theme | Technology | Notes |
|---|---|---|
| `asil` | Tailwind CSS | Default, RTL-first, LTR supported |
| `adminlte4` | Bootstrap 5 (AdminLTE 4) | MIT bundle, does not load Tailwind |

Commands:

```bash
php artisan craft:install --stack=blade --theme=adminlte4
# switch an existing install:
php artisan craft:install --stack=blade --theme=asil --force
php artisan craft:generate
```

- A theme owns **Blade views and CSS only**; no business logic or permissions.
- Themes follow **Theme Contract v2**: stable `craft-*` classes (`craft-card`, `craft-btn`, `craft-table`, `craft-page-header`, …) and hooks, so you can restyle without breaking the generator.
- Register a custom theme with `ThemesServiceProvider::registerTheme('name', $root)` and publish it under the `craft-theme-name` tag. See [`docs/adr/005-theme-contract-v2.md`](../adr/005-theme-contract-v2.md).
- Hand edits inside `@craft:custom` in views survive regeneration.

---

## 12. Permissions

- Every permission is `Str::snake(module).'.'.ability` — for example `project.view`, `project.update`.
- Abilities: `view`, `create`, `update`, `delete`, `restore`, `forceDelete` (the last two relate to `softDeletes`).
- The seeder:

```bash
php artisan db:seed --class=CraftPermissionsSeeder
php artisan tinker --execute="App\Models\User::first()->assignRole('admin')"
```

- It creates every permission plus an `admin` role with all of them.
- Every CRUD route is guarded by `permission:{module}.{ability}`; API routes use the same permissions plus `auth:sanctum`.
- Project-page permissions:

| Page | Permission |
|---|---|
| `/craft/reports` | `report.view` |
| `/craft/settings` | `settings.manage` |
| `/craft/activity` | `activity.view` |
| `/craft/calendar` | `calendar.view` |
| `/craft/impersonation` | `impersonation.manage` (to start) |
| `/craft/audit` (PRO) | `activity.view` |

- PRO reuses module permissions (`project.update`, …) instead of a second permission system.

---

## 13. Commands

| Command | Purpose |
|---|---|
| `craft:install` | Bootstrap the app: blueprint, theme, provider, user patch |
| `craft:make {Module}` | Create a blueprint and generate it immediately |
| `craft:validate` | Validate all files with friendly file + line errors |
| `craft:diff [module]` | Preview changes without writing |
| `craft:generate [module]` | Generate or safely regenerate |
| `craft:status [--json]` | Health: modules, conflicts, orphans, ungenerated changes |
| `craft:rollback {module}` | Delete one module's generated files, keeping `.bak` backups |
| `craft:delete-module {module} [--force] [--keep-table]` | Fully delete a module: blueprint, generated files and backups, route files, sidebar links, permissions, database tables, migration records and `craft.yaml` references |
| `craft:schema [module] [--all] [--drop-only] [--fresh] [--force] [--dry-run]` | Rebuild or drop Craft-owned tables from the blueprints (FK-safe, preserves common rows by default) |
| `craft:ui [--serve] [--host] [--port]` | Open the local UI Builder |
| `craft:license [--key=] [--json] [--remove]` | Show, activate or remove a PRO license (PRO only) |

Examples:

```bash
# Quick module (syntax: name:type or name:type?options=a|b)
php artisan craft:make Invoice --fields="number:string, total:currency, due_date:date"

# Preview only
php artisan craft:diff
php artisan craft:generate --dry-run

# Overwrite conflicts with a .bak backup
php artisan craft:generate --force

# A single module
php artisan craft:generate Project

# Machine-readable health check
php artisan craft:status --json

# Remove a module and every generated reference to it
php artisan craft:delete-module Project --force

# Apply blueprint edits to the database (keeps common columns' rows)
php artisan craft:schema --force

# Recreate just one table and its dependents
php artisan craft:schema Project --force

# Rebuild from scratch or drop tables + migration records only
php artisan craft:schema --fresh --force
php artisan craft:schema Tag --drop-only --force
```

`craft:delete-module` keeps fixed framework files (service provider, installed
theme assets, auth scaffold) and regenerates only project-level generated files
plus modules that pointed at the deleted one, so unrelated modules and their
manual edits are untouched. It also removes stale `migrations` rows, clears
route/config/view/permission caches, disables foreign keys while dropping,
prunes relations in the remaining blueprints and rebuilds dependent tables with
their common rows preserved. Omit `--force` to confirm interactively; pass
`--keep-table` to keep the module's own tables while still cleaning dependents.

> `craft:generate` reuses migration timestamps recorded in `.craft/manifest.json`, so regenerating on a later day does not create duplicate migrations. `craft:schema` forgets and replays only the Craft migrations it rebuilds.

---

## 14. UI Builder

A local editor that writes the same YAML files:

```bash
composer require craftpanel/ui-builder
php artisan craft:ui --serve
# → http://127.0.0.1:8000/craft-builder
```

- Lists modules, creates blueprints, edits fields, relations (including `quickCreate` and pivot columns), permissions, navigation icons/groups, singular labels and project settings.
- Live preview of the exact YAML; `Save & generate` runs generation and `Sync database` applies the same rebuild as `craft:schema --force`. Deleting a module runs the same full cleanup as `craft:delete-module`.
- **Local only** by default (`local`), toggled with `CRAFT_BUILDER_ENABLED`.
- No hidden state: `craft/modules/*.yaml` remains the only source of truth.
- Preserves unknown project keys (including `pro`) when saving, and exposes the
  opt-in table engine (`builtin` / `datatables`) in Project settings.
- The builder chrome uses a **locally bundled Font Awesome Free** subset (served from the package, no CDN or npm step). Generated panels are unaffected and keep the dependency-free inline SVG icons. The bundled license/attribution lives in `packages/ui-builder/resources/fontawesome/LICENSE.txt`.
- Add auth middleware in `config/craft-builder.php` before exposing it on a network.

---

## 15. Safe regeneration

Every written file has a classification:

| Kind | Meaning |
|---|---|
| `GENERATED` | Owned by the generator; manual edits are detected as conflicts |
| `HYBRID` | Regenerated, but content inside `@craft:custom start/end` survives |
| `USER` | Created once and never touched (e.g. `tests/Craft/CraftTestSupport.php`) |

Protected-region markers:

```blade
{{-- @craft:custom start --}}
{{-- Add your changes here — they survive regeneration --}}
{{-- @craft:custom end --}}
```

```php
// @craft:custom start
// Add your code here
// @craft:custom end
```

Conflict workflow:

```bash
php artisan craft:status            # show conflicts, pending changes and orphans
php artisan craft:diff              # inspect the diff before writing
php artisan craft:generate --force  # back each conflicting file up to .bak, then write
php artisan craft:schema --force    # apply the regenerated migrations to the database
php artisan craft:rollback Client   # delete a module's generated files
```

- All files are tracked in `.craft/manifest.json` (module, classification, path).
- Removing a module from the blueprint **does not delete its files**: `craft:status` reports them as orphans and `craft:rollback Module` removes them with `.bak` backups. The same applies to PRO features: disabling one stops future writes, but existing files remain until you delete them (check the manifest paths).
- Changing fields, adding relations or renaming a table no longer needs hand-written SQL: `craft:schema --force` regenerates the create migrations, drops the affected Craft tables with foreign keys disabled, replays only those migrations and restores the rows that fit the new columns. Use `--fresh` when you intentionally want to discard data, or `--drop-only` to remove tables and migration records without recreating them.

---

## 16. The PRO package

`craftpanel/pro` is a separately licensed commercial package that runs at **generation time only**. Generated code does not depend on it, and you can remove it after generating.

### 16.1 Install

```bash
# From this repository (licensees)
composer config repositories.craftpanel path "/path/to/craftpanel/packages/*"
composer require craftpanel/pro

# For tenancy: rerun install to register the middleware
php artisan craft:install
php artisan craft:validate
php artisan craft:generate
php artisan migrate
```

`ProServiceProvider` is discovered by Laravel package discovery and registers the generator extension.

### 16.2 Configuration

Everything lives under `project.pro`:

```yaml
project:
  activity_log: true            # required by audit_ui
  pro:
    notifications: true
    audit_ui: true
    import_export: [Client, Project]
    approvals: [Project]
    tree: [Category]
    tenancy:
      model: Tenant
      foreign_key: tenant_id
      slug_column: slug
      name_column: name
    advanced_reports:
      - name: projects_by_status
        module: Project
        type: bar
        group_by: status
        aggregate: count
        label: {en: Projects by status, ar: المشاريع حسب الحالة}
```

Accepted shortcuts:

- `notifications: true` or `{enabled: false}`.
- `import_export: Client`, `{modules: [Client]}` or `{module: Client}`.
- `tenancy: true` for defaults.
- `advanced_reports: {...}` for one report, a list, or `{reports: [...]}`.

### 16.3 Features

| Feature | What it adds | Page |
|---|---|---|
| **Multi-Tenancy** | Tenant model/table, `tenant_id` on module tables, `TenantContext`, `TenantScope`, middleware, switcher | `/craft/tenants` |
| **Import / Export** | CSV template, export, upload → 5-row preview → column mapping → per-row validated import | `/craft/import-export` |
| **Approvals** | `craft_approvals` table, `CraftApproval`, submit/approve/reject queue | `/craft/approvals` |
| **Notifications** | `craft_notifications` table, `CraftNotification::notify()`, per-user inbox | `/craft/notifications` |
| **Audit UI** | Filterable activity browser with old/new diffs | `/craft/audit` |
| **Tree Manager** | Adds only missing `parent_id`/`sort_order` + reorder/reparent tree screen | `/craft/tree/{module}` |
| **Advanced Reports** | SVG reports (bar/line/donut/table) with date ranges and aggregates | `/craft/advanced-reports` |

Important notes:

- `audit_ui` requires `project.activity_log: true` and reads the same activity table.
- `tree` only adds missing columns; if the module already defines them, no migration is generated.
- `import_export` excludes passwords and supports translatable fields (JSON or a single value).
- `approvals` reuses `{module}.update`; there is no separate permission.
- `tenancy`: `null` in `TenantContext` means "all tenants" (seeding/console), and `terminate()` clears the context after each request.
- **The `api` stack ignores `project.pro` entirely**, so the same blueprint still produces a clean JSON API.
- Advanced reports use `column` (not `field` like Reports Lite) for the numeric column.
- Full reference: [`docs/pro/`](../pro/README.md).

### 16.4 Free reports vs PRO reports

| | Reports Lite | Advanced Reports (PRO) |
|---|---|---|
| Location | `/craft/reports` | `/craft/advanced-reports` |
| Aggregates | count/sum/avg/min/max | count/sum/avg |
| Date range | No | Yes (`date_column`) |
| Types | bar/line/donut/table | bar/line/donut/table |
| Permission | `report.view` | `{module}.view` per report |

### 16.5 Licensing and activation

The key is **self-contained and signed**, and it is verified locally with no
network call:

```bash
# Once per development machine or server
php artisan craft:license --key="CPRO1...."
php artisan craft:license --json    # CI-friendly

# Or through the environment
CRAFTPANEL_PRO_LICENSE_KEY="CPRO1...."
```

- Format: `CPRO1.<payload>.<signature>`; the JSON payload (licensee, plan,
  seats, expiry) is signed with Ed25519.
- The key is stored in `storage/craftpanel/license.key` with `0600`; the
  environment variable always wins.
- **No phone-home**: no per-request check and no telemetry; activation works on
  air-gapped machines.
- An expired license keeps working for a **14-day offline grace window** with a
  warning.
- Alpha enforcement is **soft**: a missing/expired/invalid key warns but does
  not block. Set `CRAFTPANEL_PRO_LICENSE_ENFORCE=true` for strict mode.
- `--remove` deletes the stored key. The `api` stack is never affected because
  it ignores `project.pro`.
- Maintainer issuance tools live in `packages/pro/tools/`; the private signing
  key never enters the repository.
- Full reference: [`docs/pro/licensing.md`](../pro/licensing.md).

---

## 17. Deployment

1. **Generate and test locally**:

```bash
php artisan craft:validate
php artisan craft:generate
php artisan test
```

2. **Assets and database**:

```bash
npm ci && npm run build
php artisan migrate --force
php artisan db:seed --class=CraftPermissionsSeeder --force
php artisan storage:link
```

3. **Caches**:

```bash
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

4. **Panel security**:
   - Disable the UI Builder in production (`CRAFT_BUILDER_ENABLED=false` or leave it non-local).
   - Review role permissions; don't grant `admin` to everyone.
   - Use HTTPS and set `APP_URL` correctly.
   - Review `CraftPanelServiceProvider` and confirm panel routes are protected.

5. **Removing the packages (optional)**:
   Generated apps have no runtime dependency on CraftPanel, so you can remove `craftpanel/*` from `composer.json` and deploy without them. Keep them in development if you plan to generate again.

6. **API**:
   - Issue tokens from your own code (`createToken`).
   - Review `config/sanctum.php` and rate limits.

---

## 18. Troubleshooting

| Problem | Likely cause | Fix |
|---|---|---|
| 403 on a page | User role lacks the permission | `db:seed --class=CraftPermissionsSeeder`, then `assignRole('admin')` |
| 404 on `/craft/...` | Provider not registered or stale route cache | `php artisan craft:install`, then `route:clear` / `optimize:clear` |
| Unstyled pages | Vite not built or theme not published | `npm install && npm run build` or `craft:install --force` |
| `Class "App\Http\Middleware\ResolveTenant" not found` | Tenancy enabled before re-running install | `php artisan craft:install`, then `composer dump-autoload` |
| `craft:validate` rejects a key | Unsupported or misspelled key | Read the file/line in the error; check the tables in this guide |
| Duplicate migration | Another generator run or manual rename | Don't rename generated migrations; check `.craft/manifest.json` |
| Uploaded images 404 | `storage:link` missing | `php artisan storage:link` |
| `unique` validation fails on update | Field not marked unique | Add `unique: true`, regenerate |
| API returns 401 | Missing/invalid token | `Authorization: Bearer …` + `auth:sanctum` |
| Livewire missing | Installed `stack-blade` instead of `stack-livewire` | Install `craftpanel/stack-livewire` or switch stacks |
| UI Builder disabled | Not in `local` | `CRAFT_BUILDER_ENABLED=true` (development only) |
| Conflict on generate | A `GENERATED` file was edited | Move the change into `@craft:custom` or use `--force` and review the `.bak` |

---

## 19. FAQ

**Do I need CraftPanel after generation?**
No. The generated code is ordinary Laravel with no runtime dependency on `craftpanel/*`. Keep the packages only if you will generate/regenerate later.

**What is the difference between `stack` and `theme`?**
The stack decides the **code shape** (Livewire/Blade/API). The theme decides **appearance only** (Blade + CSS). You can switch themes without changing the stack or the logic.

**Can I change the stack later?**
In principle: install the new stack package, change `project.stack`, run `craft:install --stack=...` and `craft:generate`. Review `craft:status` and `craft:diff`, and manually remove unused files from the old stack when needed.

**Does it support RTL and Arabic?**
Yes. Asil is RTL-first, translations are generated for every `locales` entry, and translatable fields store one value per locale.

**Does it work with Laravel 13?**
Yes — the constraints are `illuminate ^12|^13`. Laravel 14 support is planned as a "Day-One" sprint.

**Are image conversions/thumbnails supported?**
Yes. Declare `conversions` on an `image` field (`thumb: {width: 320, height: 240}`) and the generated `MediaStore` writes the derivatives with GD during upload; the previews prefer `thumb`. If GD is not installed, conversions are silently skipped and the original file is still stored and displayed.

**Does PRO work without `craftpanel/pro` in production?**
Yes. Generated PRO files are plain code and do not reference the package. The E2E suite proves it by running the app's tests with the CraftPanel providers disabled.

**Is there license activation?**
Yes. A signed Ed25519 key is verified **locally, offline**: activate with
`php artisan craft:license --key="CPRO1...."` or set
`CRAFTPANEL_PRO_LICENSE_KEY`. After expiry, generation keeps working for a
14-day offline grace window. Alpha enforcement is soft (warnings); opt into
strict mode with `CRAFTPANEL_PRO_LICENSE_ENFORCE=true`. See
[`docs/pro/licensing.md`](../pro/licensing.md).

**Can it handle multiple projects/tenants?**
Yes. PRO's multi-tenancy isolates data per tenant inside one app. For full isolation, deploy one app per client.

---

## 20. Pricing and licensing

| Plan | Price | Includes |
|---|---|---|
| Community | **$0** | MIT: all stacks, themes, CLI, UI Builder and every free feature |
| PRO Individual | **$79/year** or **$149 lifetime** | Every PRO feature, one developer seat, one production application |
| PRO Agency | **$199/year** | 5 seats, unlimited client applications, priority support (48 h) |
| Enterprise | from **$1,500/year** | SLA, onboarding/training, custom module work, invoice/PO handling |

- **Generated** PRO files are yours to modify and deploy.
- Redistributing the `craftpanel/pro` package itself or its stubs is not allowed.
- There is no phone-home or per-request license check.
- Full text: [`docs/pro/pricing-licensing.md`](../pro/pricing-licensing.md).

---

## 21. Documentation map

| File | Content |
|---|---|
| [`docs/quick-start.md`](../quick-start.md) | Step-by-step quick start |
| [`docs/plan/04-blueprint-spec.md`](../plan/04-blueprint-spec.md) | Detailed blueprint specification |
| [`docs/THEMES.md`](../../THEMES.md) | Themes and their licenses |
| [`docs/adr/`](../adr/) | Architecture decision records |
| [`docs/pro/README.md`](../pro/README.md) | Full PRO index |
| [`docs/pro/configuration.md`](../pro/configuration.md) | `project.pro` reference |
| [`docs/pro/licensing.md`](../pro/licensing.md) | License activation, grace window and verification |
| [`docs/pro/tenancy.md`](../pro/tenancy.md) | Multi-tenancy |
| [`docs/pro/import-export.md`](../pro/import-export.md) | Import/export |
| [`docs/pro/approvals.md`](../pro/approvals.md) | Approval workflows |
| [`docs/pro/notifications.md`](../pro/notifications.md) | Notification center |
| [`docs/pro/audit-ui.md`](../pro/audit-ui.md) | Audit UI |
| [`docs/pro/tree.md`](../pro/tree.md) | Tree manager |
| [`docs/pro/advanced-reports.md`](../pro/advanced-reports.md) | Advanced reports |
| [`docs/pro/pricing-licensing.md`](../pro/pricing-licensing.md) | Pricing and licensing |
| [`demo-app/`](../../demo-app/) | All free features blueprint |
| [`demo-app-pro/`](../../demo-app-pro/) | Free features + PRO blueprint |

---

> **Alpha note:** the blueprint format and commands are reasonably stable but may change before `1.0`. Check `CHANGELOG.md` before upgrading and pin package versions in your projects.
