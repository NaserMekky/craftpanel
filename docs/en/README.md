# CraftPanel — Complete Guide

> **Version:** `0.1.0` (alpha) — local build; the Composer package version is `0.1.0`.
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
19. [Q&A scenarios](#19-qa-scenarios)
20. [FAQ](#20-faq)
21. [Pricing and licensing](#21-pricing-and-licensing)
22. [Documentation map](#22-documentation-map)
23. [Additional local tools (CLI and Builder)](#23-additional-local-tools-cli-and-builder)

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

The packages are **not on Packagist yet**, and the current local version is
`0.1.0`. Install them from a local clone with Composer path repositories, and
pin the versions so the install does not depend on a Git branch name.

**a) Add both path repositories to your app's `composer.json`:**

```json
"repositories": [
    {
        "type": "path",
        "url": "/path/to/craftpanel/packages/*",
        "options": {
            "symlink": true,
            "versions": {
                "craftpanel/core": "0.1.0",
                "craftpanel/themes": "0.1.0",
                "craftpanel/ui-builder": "0.1.0",
                "craftpanel/pro": "0.1.0"
            }
        }
    },
    {
        "type": "path",
        "url": "/path/to/craftpanel/packages/stacks/*",
        "options": {
            "symlink": true,
            "versions": {
                "craftpanel/stack-livewire": "0.1.0",
                "craftpanel/stack-blade": "0.1.0",
                "craftpanel/stack-api": "0.1.0"
            }
        }
    }
]
```

> If you already have `repositories`, append both entries to the same array. Set
> `symlink` to `false` to copy instead of symlink during development.

**b) Pick one stack and install it with a version:**

```bash
composer require "craftpanel/stack-livewire:^0.1" "craftpanel/themes:^0.1"
# or
composer require "craftpanel/stack-blade:^0.1" "craftpanel/themes:^0.1"
# or (headless)
composer require "craftpanel/stack-api:^0.1"
```

`craftpanel/core` is installed automatically as a dependency of every stack,
so you do not need to require it explicitly. `craftpanel/themes` is only
needed by the visual stacks.

Optional:

```bash
composer require "craftpanel/ui-builder:^0.1"   # local visual editor
composer require "craftpanel/pro:^0.1"          # licensees only (requires ext-sodium)
```

> **Quick alternative without pinning:** use `:@dev` on the packages, for
> example `composer require craftpanel/stack-livewire:@dev craftpanel/themes:@dev`.
> That installs from the current branch instead of a version tag.

| Package | Current version | Notes |
|---|---|---|
| `craftpanel/core` | `0.1.0` | installed automatically |
| `craftpanel/stack-livewire` | `0.1.0` | needs Livewire 3.5+ |
| `craftpanel/stack-blade` | `0.1.0` | no Livewire |
| `craftpanel/stack-api` | `0.1.0` | needs Sanctum 4+ |
| `craftpanel/themes` | `0.1.0` | visual stacks only |
| `craftpanel/ui-builder` | `0.1.0` | optional |
| `craftpanel/pro` | `0.1.0` | commercial, licensees only |

**c) If Composer reports "Could not find a version":** make sure the
`options.versions` block above is present in `composer.json` (or use `:@dev`),
then run the same `composer require` command again (or
`composer update --no-interaction`).

### 4.2 Once published on Packagist

```bash
composer require "craftpanel/stack-blade:^0.1" "craftpanel/themes:^0.1"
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
| `foreign_key` (legacy `foreignKey`) | FK column for `belongsTo`/`hasOne`/`hasMany` |
| `local_key` | Local key for `hasOne`/`hasMany`; on `belongsTo` it acts as the FK name when `foreign_key` is absent |
| `owner_key` | Owner key for `belongsTo` (used in `constrained()` and the `exists` rule) |
| `first_key` / `second_key` | Through keys for `hasOneThrough`/`hasManyThrough` |
| `pivot_table` | Pivot table name for `belongsToMany`/`morphToMany`/`morphedByMany` |
| `morph_type` | Morph type **column** name (optional; default keeps legacy output) |
| `with` | One path or a list of nested relation paths (`project.owner`) to eager load |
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

### 9.3 Fine-grained keys and nested eager loading

When default column names are not enough, set Eloquent's keys explicitly. They
are passed to the relation call, emitted in migrations and used in validation
rules:

```yaml
relations:
  - type: belongsTo
    related: Client
    foreign_key: client_uuid
    owner_key: uuid
    with: [country.clients]

  - type: hasMany
    related: Project
    foreign_key: client_uuid
    local_key: code

  - type: hasManyThrough
    related: Task
    through: Project
    first_key: client_uuid
    second_key: project_uuid

  - type: belongsToMany
    related: Tag
    pivot_table: project_tags_v2
    with: tags.media

  - type: morphMany
    related: Comment
    name: commentable
    morph_type: owner_type
```

- `with` accepts a string or a list. Paths are merged, deduplicated and
  eager-loaded on list/show screens, Livewire tables and API controllers. Dot
  paths such as `country.clients` behave exactly like Eloquent.
- `morph_type` is the database **type column**. When set, the migration emits
  explicit nullable type/id columns plus an index instead of
  `nullableMorphs()`, and passes it to `morphTo`/`morphOne`/`morphMany`.
  Leaving it `null` preserves the previous output.
- `pivot_table` is propagated to the inverse morph side, so no duplicate pivot
  table is created.
- `craft:validate` checks where each key is allowed, validates column names and
  dot paths, and rejects unknown keys. All 11 relation types remain supported.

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
| `craft:schema-diff [module] [--all] [--json] [--apply] [--allow-destructive]` | Compare the database schema with the blueprints; additive by default, drops are explicit |
| `craft:schema-json [--output=]` | Generate a JSON Schema for the blueprints |
| `craft:quality [--pint] [--analyse] [--tests] [--timeout=] [--json]` | Run the project's local quality tools |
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
composer require "craftpanel/ui-builder:^0.1"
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
# From this repository (licensees) — add the path repository as in 4.1 first
composer require "craftpanel/pro:^0.1"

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

## 19. Q&A scenarios

Format: **Problem/Question → Fix → Builder UI or terminal?** “UI” means the UI Builder at `/craft-builder`; every terminal command below is run from the root of the host Laravel app.

**Golden rule:** the UI writes `craft.yaml` and `craft/modules/*.yaml` and can call `craft:validate`, `craft:generate`, `craft:schema --force` and `craft:delete-module` for you. `composer`, `npm`, theme publishing, stack switching, cache clearing, license activation, token issuing and recovery from generated-file conflicts are terminal jobs.

- **UI only:** editing fields/relations (including pivot columns and `quickCreate`), blueprint validation, conflict-free generation, database sync, deleting a module, and switching the table engine to DataTables.
- **Both:** changing the theme, stack or project settings — the UI writes the value, the terminal installs/publishes/builds it.
- **Terminal only:** package installs, Vite builds, `craft:install --force`, `--force` on generate, `--fresh`/`--drop-only`, caches, database permissions, licensing, `storage:link`, and cleanup of files left by an old stack.

### Before any scenario: check your current state

A **Status** screen is available in the UI Builder at `/craft-builder/status`; it is backed by the same data as:

```bash
php artisan craft:status
php artisan craft:status --json
```

The screen shows three layers side by side:

1. **Configured in `craft.yaml`:** name, stack, theme, locales, table engine and PRO/tenancy flags.
2. **Actually generated:** the stack recorded in `.craft/manifest.json`, last generation time, tracked files, conflicts, missing files, pending blueprint changes and orphans.
3. **Actually published on disk:** the theme detected from the published theme files (not just the YAML value), Vite inputs, AdminLTE/DataTables assets, the service provider, panel routes and `public/storage`.

Every check shows **expected / actual**, severity, the next fix and where it must be done: `UI`, `TERMINAL` or `BOTH`. For example, if `craft.yaml` says `adminlte4` but files matching `asil` are published, the `theme-active` check shows actual `asil` and the fix `craft:install --theme=adminlte4 --force` in the terminal. If DataTables is enabled but its assets are missing, the fix is **Save & generate** in the UI or `craft:generate` in the terminal.

In JSON, everything lives under `diagnostics`:

```bash
php artisan craft:status --json | grep -A 20 '"diagnostics"'
```

```json
{
  "settings": { "stack": "blade", "theme": "asil", "tables_engine": "builtin" },
  "published": { "theme": { "expected": "asil", "detected": "asil", "matches": true } },
  "checks": [{ "id": "theme-active", "ok": true, "where": "terminal" }],
  "capabilities": [{ "where": "ui" }, { "where": "both" }, { "where": "terminal" }]
}
```

> Note: “Everything is up to date.” means **generated files** are current. There may still be checks that need terminal install/publishing; read the checks table before deploying.

### Q1: I want to switch themes from `asil` to `adminlte4` (or back)

**Problem/Question:** I changed `project.theme` but the panel looks unchanged, or Tailwind is still visible after choosing AdminLTE.

**Cause:** the UI only writes `craft.yaml`. Theme assets are published into `resources/views/craft/` and `public/vendor/craft/` by `craft:install --force`, and Vite needs a fresh build.

**Fix:**

```bash
php artisan craft:install --stack=blade --theme=adminlte4 --force
npm ci && npm run build
php artisan optimize:clear
```

Use `--stack=livewire` if that is your project. A theme switch alone does not need `craft:generate`; themes restyle the stable `craft-*` hooks. Back up any manual edits inside theme files before `--force`, because republishing overwrites them.

**Where:** both (partly) — the UI sets the theme name; the terminal publishes assets and builds Vite.

### Q2: I want to switch between the `livewire`, `blade` and `api` stacks

**Problem/Question:** I want to run the same blueprint on another stack, or `/craft/projects` returns 404 after switching to API.

**Cause:** the stack determines the **code shape**, not the theme files. Install the new stack package, then re-run `craft:install` and `craft:generate`. The `api` stack serves `/api/craft/...` and publishes no theme or Vite assets.

**Fix:**

```bash
composer require "craftpanel/stack-blade:^0.1" "craftpanel/themes:^0.1"
# Change project.stack to blade in the UI or in craft.yaml
php artisan craft:install --stack=blade
php artisan craft:generate
php artisan craft:status
php artisan craft:diff
```

For API, use `composer require "craftpanel/stack-api:^0.1"` and `php artisan craft:install --stack=api`. Old-stack files are not removed automatically: check `.craft/manifest.json` and delete unused ones by hand. API ignores `project.tables` and `project.pro`, so PRO licensing is not required to generate it.

**Where:** both (partly) — the UI can change `stack` and generate; `composer require`, `craft:install` and old-file cleanup are terminal-only.

### Q3: I want to install every package together and then switch between them

**Problem/Question:** Will installing core, all stacks, themes, UI Builder and PRO at once conflict? How do I pick one?

**Cause:** there is no install conflict — Composer discovers every provider — but a project has exactly **one active stack**, `project.stack`. Extra packages do not generate extra panels.

**Fix:**

```bash
# After adding the path repository as in 4.1
composer require \
  "craftpanel/stack-livewire:^0.1" \
  "craftpanel/stack-blade:^0.1" \
  "craftpanel/stack-api:^0.1" \
  "craftpanel/themes:^0.1" \
  "craftpanel/ui-builder:^0.1" \
  "craftpanel/pro:^0.1"
php artisan craft:status
```

Omit `craftpanel/pro` unless you are licensed; PRO also needs `ext-sodium`. Then run `craft:install --stack=...` once for the chosen stack — do not run install once per stack. UI Builder pulls in Livewire itself; themes are only needed by the two visual stacks.

**Where:** terminal for the `composer` chain; the UI is used afterwards to edit and generate.

### Q4: `craft:*` commands are missing or the provider is not discovered

**Problem/Question:** `php artisan craft:status` says “command not found”, or panel routes are not loaded even though packages are installed.

**Cause:** the package is not in `composer.json`, discovery is disabled, `App\Providers\CraftPanelServiceProvider` is not registered, or the cache is stale.

**Fix:**

```bash
composer show craftpanel/core
composer dump-autoload
php artisan package:discover
php artisan craft:install
php artisan optimize:clear
```

Check that `bootstrap/providers.php` contains `App\Providers\CraftPanelServiceProvider::class` and that `composer.json` does not disable `laravel.discover`. The UI cannot install packages or repair autoloading.

**Where:** terminal only.

### Q5: 404 on `/craft/...` or `/api/craft/...`

**Problem/Question:** the page is missing after generation or after switching stacks.

**Cause:** `routes/craft/*.php` are loaded by `CraftPanelServiceProvider`; the provider may be unregistered, the route cache stale, or the prefix may belong to the other stack.

**Fix:**

```bash
php artisan craft:install
php artisan route:clear
php artisan route:list --path=craft
```

Visual stacks use `/craft/...`; API uses `/api/craft/...`. If the commands themselves are missing, apply Q4 first.

**Where:** terminal only.

### Q6: 403 or “you do not have permission”

**Problem/Question:** the user is logged in but blocked, or the error appeared after adding a module.

**Cause:** Spatie roles/permissions were never seeded, the role lacks the action permission, or the permission cache is stale.

**Fix:**

```bash
php artisan db:seed --class=CraftPermissionsSeeder --force
php artisan tinker --execute="App\Models\User::first()->assignRole('admin')"
php artisan permission:cache-reset
```

After adding a module, regenerate and seed again. The UI can edit a module's `permissions` list, but it cannot seed database rows or assign roles.

**Where:** both (partly) — the UI declares permissions in the blueprint; the terminal seeds and assigns them.

### Q7: An unstyled page, or theme/DataTables assets return 404

**Problem/Question:** the panel renders as plain text, or `public/vendor/craft/...` assets are missing.

**Cause:** Vite was not built, theme assets were not published, or the table engine was enabled without regenerating.

**Fix:**

```bash
npm ci && npm run build
php artisan craft:install --stack=blade --theme=asil --force
php artisan craft:generate
php artisan view:clear
```

Check `public/build/manifest.json`, `public/vendor/craft/adminlte4/` for AdminLTE and `public/vendor/craft/datatables/` for DataTables. The UI can toggle the table engine but cannot build Vite or publish theme assets.

**Where:** terminal only.

### Q8: Settings changed but the app still uses old values

**Problem/Question:** I changed the theme, `CRAFT_BUILDER_ENABLED` or `.env` variables and saw no effect.

**Cause:** `config:cache`, `route:cache` and `view:cache` kept the old values.

**Fix:**

```bash
php artisan optimize:clear
# or targeted:
php artisan config:clear
php artisan route:clear
php artisan view:clear
```

Only re-run `php artisan config:cache` once the new values are final. The UI cannot clear Laravel caches.

**Where:** terminal only.

### Q9: `craft:generate --force` conflicts and `.bak` files

**Problem/Question:** generation refuses to write because a `GENERATED` file was edited by hand.

**Cause:** `HYBRID` files preserve edits inside `@craft:custom start/end`; `GENERATED` files are treated as conflicts.

**Fix:**

```bash
php artisan craft:status
php artisan craft:diff
# Move your change into @craft:custom where possible
php artisan craft:generate --force
```

Compare each `.bak` with the new file before deleting the backup. The UI Builder shows the conflict message, but its generate button does not pass `--force`; final recovery is terminal-only.

**Where:** detectable in the UI, resolved in the terminal.

### Q10: I edited a field or relation but the database did not change

**Problem/Question:** I added a field, a `belongsToMany` relation with pivot columns, or enabled `quickCreate`, but the page/table stayed the same.

**Cause:** saving the blueprint is not enough — you must regenerate and rebuild the schema. A failing `unique` check on update also means the field is not marked `unique: true`.

**Fix:**

```bash
php artisan craft:validate
php artisan craft:generate
php artisan craft:schema --force
```

Or in the UI: open the module, edit the field/relation, then **Save & generate** followed by **Sync database**. The UI supports pivot columns and `quickCreate` and preserves existing image `conversions`.

**Where:** both — the UI is enough in normal cases; the terminal helps with manual validation and conflict recovery (Q9).

### Q11: What is the difference between deleting the blueprint, `craft:rollback` and `craft:delete-module`?

**Problem/Question:** I deleted the YAML file but the files and table remained, or I want to delete a module without losing its data.

**Cause:** each action removes something different:

| Action | Result |
|---|---|
| Delete `craft/modules/module.yaml` only | Generated files become orphans and are reported by `craft:status` |
| `craft:rollback Module` | Deletes generated files with `.bak` backups; blueprint, table and permissions remain |
| `craft:delete-module Module --force` | Full cleanup: blueprint, files, sidebar links, permissions, table, migration records and `craft.yaml` references |
| `craft:delete-module Module --force --keep-table` | Same cleanup, but the table and its data are kept |

```bash
php artisan craft:status
php artisan craft:rollback Module
php artisan craft:delete-module Module --force
```

The UI delete button runs `craft:delete-module --force`, so deleting a module in the UI **also drops its table and data**. `--keep-table` is terminal-only.

**Where:** both — the UI performs the full delete; the terminal offers precise options and orphan cleanup.

### Q12: How do I rebuild a table after a blueprint change without writing SQL?

**Problem/Question:** I added/removed columns or renamed a table/relation and need to update the database while keeping rows.

**Cause:** `craft:schema` regenerates create migrations, drops affected Craft tables with foreign keys disabled, replays them and restores rows that fit the new columns.

**Fix:**

```bash
php artisan craft:schema --dry-run
php artisan craft:schema --force
php artisan craft:schema Module --force
php artisan craft:schema --fresh --force          # intentionally discards data
php artisan craft:schema --drop-only --force      # drops tables and migration records only
```

The default preserves common rows. `--fresh` loses data; `--drop-only` removes the tables and their `migrations` records. The UI **Sync database** button runs the default mode only.

**Where:** both — the UI handles normal sync; the terminal provides `--dry-run`, `--fresh`, `--drop-only` and `--all`.

### Q13: The UI Builder is disabled or unavailable

**Problem/Question:** `/craft-builder` returns 404 or “Builder disabled”.

**Cause:** the builder is enabled by default only in `local`, or the cached config still holds the old value.

**Fix:**

```bash
# In .env, development only:
CRAFT_BUILDER_ENABLED=true
php artisan config:clear
php artisan craft:ui --serve
# open http://127.0.0.1:8000/craft-builder
```

Do not leave it enabled in production; add auth middleware in `config/craft-builder.php` before exposing it on a network.

**Where:** terminal/`.env` only — the UI cannot enable itself.

### Q14: PRO license warnings or key activation fails

**Problem/Question:** `craft:generate` warns about a missing/expired license, or rejects a PRO key.

**Cause:** no key, an invalid key, or missing `sodium`. Verification is fully local via Ed25519 — no network call. After expiry there is a 14-day offline grace window, and alpha enforcement is soft (warnings).

**Fix:**

```bash
php artisan craft:license --status
php artisan craft:license --key="CPRO1...."
php artisan craft:license --status
# or: CRAFTPANEL_PRO_LICENSE_KEY=CPRO1....
```

The `api` stack ignores `project.pro` entirely, and generated PRO files have no runtime dependency on the package. The UI preserves `pro` keys when saving the blueprint, but it cannot activate a license.

**Where:** terminal only for activation and status.

### Q15: `Class "App\Http\Middleware\ResolveTenant" not found`

**Problem/Question:** I enabled `project.pro.tenancy` and the panel now throws this error.

**Cause:** the middleware file is written by `craft:generate`, while registration into the `web` group happens in `craft:install`. Running install before generation means the provider cannot see the class yet.

**Fix:**

```bash
php artisan craft:generate
php artisan craft:install --stack=blade
composer dump-autoload
php artisan optimize:clear
```

Keep the order: enable tenancy → generate → install → clear caches. The UI can flip the setting, but it cannot register middleware or run dump-autoload.

**Where:** both (partly) — the setting in the UI, the registration and repair in the terminal.

### Q16: DataTables does not appear, or there are two pagers

**Problem/Question:** I enabled the table engine but the table looks identical, or a second pager appeared.

**Cause:** `project.tables.engine` needs regeneration to write the local bundle and Blade partial. Searching, filtering and pagination stay authoritative on the server, and `paging: false` is the default to avoid a second pager.

**Fix:**

```bash
# In the UI: Project settings → tables_engine = datatables, then Save & generate
php artisan craft:generate
php artisan view:clear
```

Assets are written locally to `public/vendor/craft/datatables/` — no jQuery and no CDN. The UI preserves `page_length` and the other `tables` keys when switching engines. API ignores this setting; `builtin` remains the default.

**Where:** both — the toggle and generation in the UI, manual generation or asset restoration in the terminal.

### Q17: API returns 401

**Problem/Question:** `/api/craft/projects` is rejected even though the data is correct.

**Cause:** routes are guarded by `auth:sanctum` and there is no valid token or the header is wrong.

**Fix:**

```bash
php artisan tinker --execute="echo App\Models\User::first()->createToken('panel')->plainTextToken;"
curl -H "Authorization: Bearer YOUR_TOKEN" http://127.0.0.1:8000/api/craft/projects
```

Check that `laravel/sanctum` is installed and `App\Models\User` uses `HasApiTokens` (added by `craft:install --stack=api`). The UI cannot issue tokens.

**Where:** terminal only.

### Q18: Livewire is missing even though I chose the `livewire` stack

**Problem/Question:** Livewire errors or blank pages after generation.

**Cause:** `stack-blade` or `stack-api` was installed instead of `stack-livewire`, or the package is missing in the host app.

**Fix:**

```bash
composer require "craftpanel/stack-livewire:^0.1"
php artisan craft:install --stack=livewire --force
php artisan craft:generate
```

If you are on the `blade` stack, Livewire is not needed at all — this is expected, not a bug. The UI cannot run `composer require`.

**Where:** terminal only.

### Q19: A sidebar parent group stays collapsed/expanded, or quick-create does nothing

**Problem/Question:** a nav group stays in the wrong state, or a `quickCreate` button does not open its dialog.

**Cause:** both are behaviors of the generated theme assets: group state comes from `aria-expanded`, and quick-create uses delegated click listeners. An old `craft.js`/CSS copy or a manual edit to generated views breaks them.

**Fix:**

```bash
php artisan craft:generate
php artisan craft:install --stack=blade --theme=asil --force
npm ci && npm run build
php artisan view:clear
```

You can set `navigation.parent` and the icon in the module editor and regenerate, but do not hand-edit generated views — move custom code into `@craft:custom`.

**Where:** both — settings in the UI, theme republishing and Vite build in the terminal.

### Q20: Images 404 or thumbnails are missing

**Problem/Question:** the upload succeeds but the image URL 404s, or no `thumb` derivative exists.

**Cause:** the public `@storage` link is missing, or conversions need GD. Without GD, conversions are silently skipped and the original file is still stored and displayed.

**Fix:**

```bash
php artisan storage:link
```

On an `image` field:

```yaml
conversions:
  thumb: { width: 320, height: 240 }
```

The UI preserves existing `conversions` when editing a module, but creating a new conversion field or installing GD happens in the file/terminal.

**Where:** both — the UI preserves conversions; the terminal handles `storage:link` and GD.

### Q21: `craft:validate` rejects a key, or a duplicate migration appears

**Problem/Question:** an unsupported key is reported, or duplicate migrations appear after generating on another day.

**Cause:** a YAML typo/unsupported key, or a generated migration name changed by hand. Commands print the file and line; `.craft/manifest.json` records migration dates.

**Fix:**

```bash
php artisan craft:validate
php artisan craft:status
php artisan craft:schema --force
```

Do not rename generated migrations. The UI shows validation errors before generation and restricts field types, but manual YAML fixes and manifest restoration from Git are terminal jobs.

**Where:** both — validation in the UI, file/manifest repair in the terminal.

### Q22: Why are Font Awesome icons visible in the UI but not in my generated panel?

**Problem/Question:** icons differ between `/craft-builder` and the generated panel.

**Cause:** by design: the UI Builder uses a locally bundled Font Awesome Free subset (no CDN), while the generated app uses inline SVG icons via `CraftPanel\Support\Icons` so it stays dependency-free.

**Fix:** none needed. Do not add Font Awesome to the generated app unless you want to.

**Where:** neither — intentional behavior.

### Q23: Can I remove CraftPanel packages after generation?

**Problem/Question:** I want to deploy without the generator packages and worry about breaking runtime.

**Cause:** generated code is ordinary Laravel with no runtime reference to `craftpanel/*`; even generated PRO files are standalone. The E2E suite disables the providers after generation and all tests still pass.

**Fix:**

```bash
composer remove craftpanel/core craftpanel/stack-blade craftpanel/themes
```

Keep the packages in development if you plan to regenerate, and review `composer.json` and `.craft/manifest.json` first. The UI cannot edit `composer.json`.

**Where:** terminal only.

### Suggested improvements (proposed roadmap, not implemented yet)

The goal stays the same: **local-first**, with a generated app that has no runtime dependency on CraftPanel. Every library below is installed and bundled locally where needed; nothing is loaded from a CDN.

| Priority | Proposal | Benefit | Suggested local library |
|---|---|---|---|
| P0 | **Diff the real database schema against the blueprint** and generate safe `ALTER` statements instead of rebuilding tables | Less data loss, no need for `--fresh` | `doctrine/dbal` as a development-time tool inside the package |
| P0 | **Restore a `.bak` file from the UI** with a diff preview before restoring | Resolve generation conflicts without the terminal | `diff2html` bundled locally |
| P0 | **Local audit log of UI Builder actions** (who changed what and when) in `.craft/audit.log` | Traceability for teams | No library needed; a local JSONL file |
| P1 | **YAML editor with autocomplete and instant validation** in the UI | Fewer wrong keys and typos | `CodeMirror 6` or `Monaco`, bundled locally |
| P1 | **Project JSON Schema generator** (`craft:schema-json`) for IDE IntelliSense | Catch mistakes before running commands | Existing `symfony/yaml` plus a generated JSON Schema |
| P1 | **Smart fix buttons on the Status screen** that run `craft:install`/`craft:generate` after confirmation | Less switching between UI and terminal | `symfony/process` (already used by `craft:ui`) |
| P1 | **Quality check for the generated app**: Pint + PHPStan + smoke tests at the click of a button | Higher quality before release | `laravel/pint` and `larastan` as local dev tools |
| P2 | **Professional UI Builder theme** consistent with the generated panel | Better developer experience | `Tabler` or `AdminLTE`, bundled locally |
| P2 | **Local module/template gallery** (CRUD, Blog, Inventory) importable as a blueprint | Faster starting point | YAML templates + local SVG icons |
| P2 | **PDF/print export of the Status report** | Share state with a client | `dompdf` bundled locally, or browser printing as already used in the docs |

> Every proposal respects the rule: no CDN, no external service, and no runtime dependency in the generated app. The suggested libraries are used only inside development/build tooling.

---

## 20. FAQ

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

## 21. Pricing and licensing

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

## 22. Documentation map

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

## 23. Additional local tools (CLI and Builder)

These complete the diagnostics story without adding any runtime dependency to
the generated app. Everything stays local: no CDN, no network call, and no new
Composer package in the generated panel.

### 23.1 Tailwind v4 and Vite compatibility

The **Asil** theme uses Tailwind v4 (`@import "tailwindcss"` and `@source`), so
it needs `@tailwindcss/vite` registered in `vite.config.js`, the legacy
Tailwind PostCSS plugin removed, and `resources/css/app.css` migrated from
`@tailwind base/components/utilities` to `@import "tailwindcss";`.

`craft:install` applies all three automatically when it publishes a v4 theme
and prints a short summary. To repair an existing app:

```bash
php artisan craft:install --force
npm install
npm run build
```

A `tailwind-vite-plugin` check remains visible in `craft:status --json` under
`diagnostics.checks`, so a missing package or plugin is reported precisely.

> Known symptoms: `Unknown word "use strict"` or “You're trying to use
> tailwindcss directly as a PostCSS plugin” mean PostCSS is parsing
> `tailwindcss/lib/index.js` as CSS — a v3 configuration paired with v4.

### 23.2 Builder: templates, backups, dark mode and printing

- **Local template gallery:** three bundled blueprints (`crud`, `blog`,
  `inventory`). The Templates screen writes a copy into `craft/modules/` via
  `BlueprintRepository` and refuses to overwrite an existing module.
- **Backups screen:** lists only `.bak` files still tracked in the manifest,
  with a dependency-free unified diff preview (LCS). Restoring replaces the
  file, deletes the backup and records an audit event. `realpath` containment
  blocks traversal and symlink escapes.
- **Light/dark Builder theme:** persisted in `localStorage`, honoring the
  system preference on first visit, with no external JavaScript.
- **Print / Save PDF:** a `window.print()` button with `@media print` rules
  that hide the chrome and print only the content.
- **YAML key reference:** a compact panel on Project settings and the module
  editor shows common keys with copy-on-click chips and a reminder that
  validation runs on save.

### 23.3 Local audit log

`CraftPanel\Audit\AuditLog` appends JSONL records to `.craft/audit.log`
(mode `0600`) for mutating Builder actions: module create/save/delete/generate,
database sync, settings save and Status fix buttons. Sensitive keys (`token`,
`license`, `password`, `secret`, `key`) are replaced with `[redacted]`. The log
never leaves the machine.

### 23.4 Quality command and JSON Schema

| Command | Description |
|---|---|
| `craft:schema-json [--output=...]` | Generates a draft 2020-12 JSON Schema for `craft.yaml` and module blueprints (under `#/$defs/module`) from the real Validator and FieldRegistry. Prints to stdout unless `--output` is given (then defaults to `.craft/craft.schema.json`). |
| `craft:quality [--pint] [--analyse] [--tests] [--timeout=120] [--json]` | Runs the project's local tools: `pint --test`, `phpstan analyse` (when configured), and `pest`/`phpunit`. Missing binaries are reported as `skipped` and do not fail the command. `--json` produces machine-readable output. |
| `craft:schema-diff [module] [--all] [--json] [--apply] [--allow-destructive]` | Compares the real database schema with the tables required by the blueprints. By default it proposes only safe additive changes (create table, add column, relax `NOT NULL`, add index). Drops appear only with `--allow-destructive` and execute only with `--apply --allow-destructive`. No `doctrine/dbal`, no silent data loss. |

Review before applying anything:

```bash
php artisan craft:schema-diff --json
php artisan craft:schema-diff --apply
```

### 23.5 Smart fixes on Status

The Builder Status screen can now perform its own recommendations instead of
only describing them: republish the theme, generate the panel (non-destructive
by default), run `storage:link`, and reinstall the Vite stack with a reminder
to run `npm install && npm run build`. Every fix writes an audit entry and
reloads the report immediately. Destructive buttons are guarded by
`wire:confirm`, and printing needs no library.

### 23.6 Local Font Awesome icon picker

- The module editor opens a searchable grid of the **Font Awesome Free** icons bundled in the package (Solid / Regular / Brands), with instant filtering and style tabs. The CSS and webfonts are served by the builder's own assets route — no CDN, no network call.
- When a chosen glyph has an inline-SVG twin in `Icons`, the name is stored in `navigation.icon` (used by the generated panel) and the Font Awesome class in `navigation.fa_icon` (builder chrome only). Glyphs without an SVG twin are builder-only and leave the generated icon unchanged; a green dot in the grid marks icons supported by generated panels.
- The new `fa_icon` and `parent_fa_icon` keys are accepted by `craft:validate` with class-format checks such as `fa-solid fa-house`, and add no dependency to the generated app, which keeps rendering bundled inline SVGs.

---

> **Alpha note:** the blueprint format and commands are reasonably stable but may change before `1.0`. Check `CHANGELOG.md` before upgrading and pin package versions in your projects.
