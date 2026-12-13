# CraftPanel — Quick Start (v0.1 alpha)

**Full guides:** [العربية](../ar/README.md) · [English](../en/README.md)

CraftPanel generates a complete CRUD admin panel from YAML blueprints, **inside
your own Laravel app**. The generated code is plain Laravel: after generation
the app has **zero runtime dependency** on CraftPanel, so you can remove the
package and keep the panel.

- PHP `^8.3`
- Laravel `^12.0 || ^13.0`
- Tailwind (the visual stacks)
- Livewire 3 (the `livewire` stack only)
- Sanctum (the `api` stack only)

Three stacks ship in the alpha:

| Stack | Shape | Needs Livewire? | Auth |
|---|---|---|---|
| `livewire` | Livewire table/form components + Blade views | Yes | session |
| `blade` | Resource controllers, FormRequests and Blade views | No | session |
| `api` | JSON API controllers + API Resources, no views | No | Sanctum tokens |

> The package is still in alpha and is not on Packagist yet. Until `0.1.0` is
> published, install it from a clone of this monorepo with Composer path
> repositories (step 1).

## 1. Install

The packages are not on Packagist yet. The current local version is `0.1.0`,
so add Composer path repositories that pin it. Put these inside the app's
`composer.json` (merge them into an existing `repositories` array if you
already have one):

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

Then require the stack you want with its version:

```bash
# In the app you want to add a panel to
composer require "craftpanel/stack-livewire:^0.1" "craftpanel/themes:^0.1"
# or: composer require "craftpanel/stack-blade:^0.1" "craftpanel/themes:^0.1"
# or: composer require "craftpanel/stack-api:^0.1"
```

`craftpanel/core` is pulled in automatically by the stack. If you prefer not
to pin a version, use `:@dev` instead, for example
`composer require craftpanel/stack-livewire:@dev craftpanel/themes:@dev`.

Optional packages:

```bash
composer require "craftpanel/ui-builder:^0.1"   # local visual editor
composer require "craftpanel/pro:^0.1"          # licensees only
```

`craftpanel/stack-livewire` pulls in `livewire/livewire`; every stack package
pulls in `spatie/laravel-permission`, and `craftpanel/stack-api` pulls in
`laravel/sanctum`. `craftpanel/themes` ships the Asil (Tailwind) and AdminLTE 4
(Bootstrap) themes and is only needed by the visual stacks.

For the visual stacks, add an auth scaffold so the panel has a login page (the
generated web routes use the `auth` middleware).
[Breeze](https://laravel.com/docs/starter-kits) is the fastest option:

```bash
composer require laravel/breeze --dev
php artisan breeze:install blade
npm install && npm run build
```

The `api` stack does not need a login page: its routes use `auth:sanctum`, so
you can skip Breeze and issue tokens from your own code.

## 2. Install CraftPanel into the app

```bash
php artisan craft:install --stack=blade   # or --stack=livewire, --stack=api
```

This command:

- creates `craft.yaml` and `craft/modules/` if they are missing,
- for the visual stacks, publishes the selected theme (Asil by default, or
  `--theme=adminlte4`) into `resources/views/craft/`,
  `resources/css/craft.css` and `resources/js/craft.js`, writes
  `resources/views/craft/partials/livewire-{styles,scripts}.blade.php`
  (Livewire tags for `livewire`, harmless comments for `blade`) and adds the
  published CSS/JS to the Vite inputs,
- registers `App\Providers\CraftPanelServiceProvider`, which loads
  `routes/craft/*.php` under `web` and `routes/api-craft/*.php` under
  `/api`,
- adds `HasRoles` to `App\Models\User` (and `HasApiTokens` for `api`; skip
  the patch with `--skip-user-patch`).

Use `--stack=livewire|blade|api` and `--theme=asil` to choose a stack/theme
explicitly. The stack is stored in `craft.yaml`; generation always follows it.
The `api` stack is headless, so `craft:install` skips the theme publish, layout
partials and Vite patch.

## 3. Describe your modules

`craft.yaml` holds project-wide settings:

```yaml
schema: 1
project:
  name: CraftFlow
  stack: livewire
  theme: asil
  locales: [en, ar]
  default_locale: en
```

Each module lives in `craft/modules/{Module}.yaml`. A minimal module:

```yaml
schema: 1
module: Project
permissions: [view, create, update, delete]
fields:
  - name: name
    type: string
    rules: [required, max:120]
    list: {show: true, searchable: true, sortable: true}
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
```

You can also scaffold one quickly and generate it immediately:

```bash
php artisan craft:make Project --fields="name:string, status:enum?options=draft|done"
```

See [the blueprint specification](plan/04-blueprint-spec.md) for every field
type, relation and option.

`belongsTo` and `belongsToMany` appear as form controls. On detail screens
Blade renders a read-only card for every reverse relation (`hasMany`,
`hasOne`, through, morph and many-to-many) with links to the related records;
Livewire renders the same cards below the edit form and links to the related
index. Pivot columns are editable inline for `belongsToMany`/`morphToMany`
relations.

### Visual editing (optional)

Prefer a UI? The bundled local builder edits the same files:

```bash
composer require "craftpanel/ui-builder:^0.1"
php artisan craft:ui --serve
# → http://127.0.0.1:8000/craft-builder
```

The builder lists your modules, creates new blueprints, edits fields,
relations (including pivot columns), permissions and project settings, and
shows a live preview of the exact YAML it will write. `Save & generate` runs
`craft:generate` for the current module.

It is **enabled in the `local` environment only** by default because it writes
files. Set `CRAFT_BUILDER_ENABLED=true` to override, and add your own auth
middleware in `config/craft-builder.php` before exposing it on a network. The
builder never stores state anywhere else: `craft/modules/*.yaml` stays the
single source of truth, and saving rewrites the file in the same compact,
hand-written style (comments are not preserved).

## 4. Generate

```bash
php artisan craft:validate   # friendly errors with file + line
php artisan craft:diff       # dry run: what would change?
php artisan craft:generate   # write the panel
```

For each module CraftPanel writes migrations, models, enums, policies,
factories, FormRequests, routes, translations, a generated Pest test and the
permissions seeder. The stack decides the UI layer:

- `livewire` — Livewire table/form components and their Blade views.
- `blade` — resource controller (`index/create/store/show/edit/update/destroy`,
  plus `restore`) and Blade views (list, form, show).
- `api` — JSON controller (`index/store/show/update/destroy`, plus `restore`)
  and an API Resource per module. Routes live in `routes/api-craft/{modules}.php`
  under `/api/craft/{modules}` and use `auth:sanctum` plus the same
  `permission:{module}.{ability}` middleware.

The visual stacks also write the project-level navigation and global
translations. Every stack writes `CraftPermissionsSeeder` and
`tests/Craft/CraftTestSupport.php`.

Then:

```bash
php artisan migrate
php artisan db:seed --class=CraftPermissionsSeeder

# The seeder creates an `admin` role with every generated permission.
php artisan tinker --execute="App\Models\User::first()->assignRole('admin')"

php artisan serve
# → http://127.0.0.1:8000/craft/projects
```

With the `api` stack, issue a token and call the JSON endpoints instead:

```php
$token = App\Models\User::first()->createToken('mobile')->plainTextToken;
```

```bash
curl -H "Authorization: Bearer $TOKEN" \
  "http://127.0.0.1:8000/api/craft/projects?search=alpha&sort=name&direction=asc"
```

List endpoints support `search`, `sort`, `direction`, field filters and
`trashed=1`; they paginate 15 records per page.

## 5. Reports (optional)

Add project-level dashboards under `project.reports` in `craft.yaml`:

```yaml
project:
  # …
  reports:
    - name: tasks_by_priority
      module: Task
      type: bar              # bar | line | donut | table
      group_by: priority     # a field on the module, or created_at/updated_at/deleted_at
      aggregate: count       # count | sum | avg | min | max
      label: {en: Tasks by priority, ar: المهام حسب الأولوية}

    - name: budget_by_status
      module: Project
      type: bar
      group_by: status
      aggregate: sum
      field: budget          # required for sum/avg/min/max

    - name: tasks_created_monthly
      module: Task
      type: line
      group_by: created_at
      date_granularity: month # day | week | month | year
      aggregate: count
```

`craft:generate` then writes `ReportController`, a dashboard view with
dependency-free inline SVG charts, `routes/craft/reports.php`, translations
and a generated report test. Reports are available on the `livewire` and
`blade` stacks; the `api` stack ignores them. They are guarded by the
`report.view` permission, which the permissions seeder grants to the `admin`
role.

## 6. Settings (optional)

Declare project-level key/value settings under `project.settings` in
`craft.yaml`:

```yaml
project:
  # …
  settings:
    - key: site_name
      type: string
      default: CraftFlow
      required: true
      label: {en: Site name, ar: اسم الموقع}

    - key: default_currency
      type: select           # one of: string, text, email, url, integer,
      options: [USD, EUR, SAR] # decimal, boolean, date, color, select
      default: USD

    - key: maintenance_mode
      type: boolean
      default: false
```

`craft:generate` writes the `craft_settings` migration, an `App\Models\Setting`
model (`Setting::fetch('site_name')` / `Setting::store('site_name', 'CraftFlow')`),
one admin page at `/craft/settings`, `routes/craft/settings.php`, translations
and a generated Pest test. The page is guarded by `settings.manage`, which the
seeder grants to `admin`. Settings are available on the `livewire` and `blade`
stacks; the `api` stack ignores them.

## 7. Activity log (optional)

Enable a dependency-free audit trail for every generated model:

```yaml
project:
  # …
  activity_log: true
```

`craft:generate` writes the `craft_activity_log` migration, an
`App\Models\Activity` model, an `App\Models\Concerns\LogsActivity` trait that is
injected into every generated model, a read-only page at `/craft/activity`, and
translations. Created, updated, deleted and (for soft-deleting models) restored
events are recorded automatically with the acting user and a `field => {old,
new}` diff for updates. The page is guarded by `activity.view`. Activity logging
is available on the `livewire` and `blade` stacks; the `api` stack ignores it.

## 8. Calendar (optional)

Aggregate dates from several modules into one month grid under
`project.calendar.sources` in `craft.yaml`:

```yaml
project:
  # …
  calendar:
    sources:
      - module: Task
        date_field: due_date
        title_field: title
        label: {en: Task due dates, ar: مواعيد المهام}

      - module: Project
        date_field: start_date
        end_field: due_date      # optional — renders a multi-day event
        title_field: name
        color: '#0ea5e9'
        label: {en: Projects, ar: المشاريع}
```

`craft:generate` writes `CalendarController`, a dependency-free month grid at
`/craft/calendar` with previous/next/today navigation, a source legend and
links to each module's detail page, plus `routes/craft/calendar.php`,
translations and a generated Pest test. Events are guarded by `calendar.view`,
which the seeder grants to `admin`. The calendar is available on the
`livewire` and `blade` stacks; the `api` stack ignores it.

## 9. Impersonation (optional)

Let trusted support staff sign in as another user and return safely:

```yaml
project:
  # …
  impersonation: true
```

`craft:generate` writes `ImpersonationController`, a user picker at
`/craft/impersonation`, start/stop routes, an amber banner included by the
generated navigation, translations and a generated Pest test. Starting a
session requires `impersonation.manage` (seeded for `admin`), refuses
self-impersonation and nested sessions, and stores the original user in the
session. The stop action stays available to the impersonated user so they can
always return to the original account. Impersonation is available on the
`livewire` and `blade` stacks; the `api` stack ignores it.

## 10. Translatable content fields

Any text-like field can hold one value per project locale instead of
duplicating columns:

```yaml
project:
  locales: [en, ar]
  default_locale: en

fields:
  - name: headline
    type: string            # string | text | rich-editor | markdown
    translatable: true
    rules: [required, max:160]
```

The value is stored in a single nullable JSON column (`{"en": "…", "ar": "…"}`)
with an `array` cast. `craft:generate` writes a dependency-free
`App\Models\Concerns\HasTranslations` concern once per project, and the model
uses it:

```php
$project->getTranslation('headline');        // current locale, then fallback
$project->getTranslation('headline', 'ar');  // explicit locale
$project->setTranslation('headline', 'ar', 'العنوان');
$project->getTranslations('headline');       // ['en' => '…', 'ar' => '…']
```

Request rules are expanded per locale (`headline` → `array`, `headline.en` →
`required`, `headline.ar` → `nullable`), and the Livewire/Blade forms render
one input per locale. Search, sort and filter are disabled for translatable
fields; use a plain column for those. The API resource returns the raw locale
map. `translatable` cannot be combined with `unique`.

## 11. Media fields (images and files)

`image` and `file` fields need no extra package: CraftPanel generates the
storage helper, the model concern and the upload UI itself.

```yaml
fields:
  - name: cover
    type: image
    rules: [required, max:2048]
    list: {show: true}

  - name: attachments
    type: file
    multiple: true          # stored as a JSON array of paths
    nullable: true
```

| Piece | What is generated |
|---|---|
| Migration | `string('cover')->nullable()`, or `json('attachments')->nullable()` with `multiple: true`. |
| Model | `'attachments' => 'array'` cast plus `App\Models\Concerns\HasMediaFields` (`mediaFields()`, deletes files on force delete only). |
| Helper | `App\Support\MediaStore` — `store`, `storeMany`, `delete`, `deleteMany`, `url`, `name`, on the `public` disk. |
| Livewire / Blade | Real upload inputs, `enctype`, existing-file previews and replace-on-save. |
| API | Accepts and returns stored path strings (or an array of them); no upload UI. |
| Rules | `image`/`file` with 2 MB / 10 MB defaults for the visual stacks, `string` for the API. Required on create, nullable on update. |

Search, sort and filter are disabled for media columns. Generated tests use
`Storage::fake('public')` and a real 1×1 PNG, so GD is not required. Run
`php artisan storage:link` once after generation so the browser can reach the
uploaded files.

## 12. Regenerate safely

CraftPanel classifies every file it writes:

| Kind | Meaning |
|---|---|
| `GENERATED` | Owned by the generator. Hand edits are detected as conflicts. |
| `HYBRID` | Regenerated, but anything inside `// @craft:custom start/end` markers survives. |
| `USER` | Created once (e.g. `tests/Craft/CraftTestSupport.php`) and never touched again. |

```bash
php artisan craft:generate          # update the panel
php artisan craft:generate --dry-run
php artisan craft:generate --force  # back up conflicting files (.bak) and overwrite
php artisan craft:rollback Project  # remove one module's generated files
php artisan craft:status            # health: modules, last run, conflicts, pending changes
```

`craft:status` is a read-only dashboard for the panel. It reports the configured
and last-generated stack, every module's file/permission/relation counts, manual
edits that would conflict, missing files, blueprint changes not yet generated,
and files left behind by removed modules. Pass `--json` for CI or tooling.

`craft:generate` reuses the migration timestamps recorded in
`.craft/manifest.json`, so regenerating on a later day does not create duplicate
migrations.

## 13. Themes and locales

The theme owns only Blade views and CSS; switching it never changes generated
PHP:

```bash
php artisan craft:install --theme=asil --force
npm run build
```

`craft:install` never overwrites an already-published theme by default, so
your edits survive. `--force` re-publishes the selected theme (it overwrites
the layout and CSS, so commit or back up your edits first).

Set `APP_LOCALE=ar` to get the RTL layout, Arabic labels (when provided in the
blueprint) and Arabic flash messages. `locales`/`default_locale` in
`craft.yaml` control the generated translation files and the per-locale inputs
of `translatable` fields.

## 14. Tests

Every module gets a Pest feature test (list, create, update, delete, restore,
guest handling) using `RefreshDatabase` and `CraftTestSupport`. When reports
are configured, `tests/Feature/Craft/ReportsTest.php` renders the dashboard
with seeded rows. The `api` stack generates JSON tests that authenticate with
`Sanctum::actingAs(...)` and assert status codes and payloads:

```bash
php artisan test --filter=ProjectTest
```

The generated panel does not need CraftPanel at runtime, so the suite keeps
working after you remove the package.

## PRO features (optional)

Install `craftpanel/pro` and opt in under `project.pro` in `craft.yaml`:

```bash
composer require "craftpanel/pro:^0.1"
php artisan craft:install   # patches the provider for tenant middleware
```

```yaml
project:
  pro:
    notifications: true
    audit_ui: true              # needs project.activity_log: true
    import_export: [Client]
    approvals: [Project]
    tree: [Category]
    tenancy: {model: Tenant, foreign_key: tenant_id}
    advanced_reports:
      - {name: projects_by_status, module: Project, type: bar, group_by: status}
```

Then `php artisan craft:validate && php artisan craft:generate`. PRO writes
plain application code with the same safe-regeneration rules and **no runtime
dependency**; the `api` stack ignores the block. Full reference:
[docs/pro](pro/README.md).

## Commands

| Command | Description |
|---|---|
| `craft:install` | Publish the theme (visual stacks), register routes/provider, patch User + Vite |
| `craft:make {Module}` | Create a blueprint (optionally with `--fields=`) and generate it |
| `craft:validate` | Validate blueprints with file/line errors |
| `craft:generate [module]` | Generate or safely regenerate (`--dry-run`, `--force`) |
| `craft:diff [module]` | Preview the plan without writing |
| `craft:rollback {module}` | Delete a module's generated files (keeps `.bak`) |
| `craft:status` | Report modules, last generation, conflicts and pending changes (`--json`) |
| `craft:ui` | Print the local UI Builder URL (`--serve` starts `php artisan serve`) |

## Zero-Runtime promise

The generated app references only `App\...`, `Database\...`, `Tests\...` and
third-party packages (spatie, plus Livewire for `livewire` and Sanctum for
`api`). Nothing in `app/`, `database/`, `resources/`, `routes/`, `lang/` or
`tests/` imports `CraftPanel\`. The kitchen-sink CI scenario boots the
generated app with the CraftPanel providers removed and re-runs the whole
generated test suite to prove it.
