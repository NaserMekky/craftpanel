# CraftFlow — the CraftPanel kitchen sink

A demo blueprint that exercises **every v0.1 feature** of the generator:
all field types (string, text, email, phone, url, color, boolean, date,
integer, currency, enum), all MVP relations (`belongsTo`, `belongsToMany`
with a pivot column, `hasMany`, `morphMany`/`morphTo`), soft deletes,
bilingual labels (EN + AR), navigation, a Reports Lite dashboard (bar,
line, donut and table reports), a Settings page (string, email, select,
boolean and color settings) and a dependency-free Activity Log.

| Module | Shows off |
|---|---|
| `Client` | softDeletes + `restore` permission, email/phone/url/color fields, boolean filter, hasMany |
| `Project` | enum + badge + filter, currency, dates, belongsTo, belongsToMany with pivot column, morphMany |
| `Task` | belongsTo, enum, integer, morphMany |
| `Tag` | the belongsToMany inverse side (pivot declared on Project only) |
| `Comment` | morphTo (`commentable`) shared by Project + Task |

## Try it in a fresh Laravel app

```bash
# 1. create the app
composer create-project laravel/laravel craftflow
cd craftflow

# 2. pull the monorepo packages in (from a clone of this repo)
composer config repositories.craftpanel path "/path/to/craftpanel/packages/*"
composer require craftpanel/stack-livewire craftpanel/themes

# 3. auth scaffold (Breeze) — the panel redirects guests to /login
composer require laravel/breeze --dev
php artisan breeze:install blade
npm install && npm run build

# 4. permissions
composer require spatie/laravel-permission

# 5. copy this blueprint
cp -r /path/to/craftpanel/demo-app/craft.yaml craft.yaml
cp -r /path/to/craftpanel/demo-app/craft ./

# 6. install + generate
php artisan craft:install          # publishes the Asil theme, patches vite + User model
php artisan craft:generate         # migrations, models, Livewire components, views, tests…
php artisan migrate
php artisan db:seed --class=CraftPermissionsSeeder

# 7. give your user the generated "admin" role (the seeder creates it)
php artisan tinker --execute="App\Models\User::first()->assignRole('admin')"

# 8. open the panel
php artisan serve
# → http://127.0.0.1:8000/craft/projects  (log in with your Breeze user)
```

## Regeneration is safe

```bash
php artisan craft:generate       # re-renders; files changed between
                                # @craft:custom start/end markers survive
php artisan craft:diff           # dry-run — shows what would change
```

## Notes

- **No `unique` fields on purpose** — v0.1 validation does not exclude the
  current row on update (`unique:table,column` fails on self-edit). The
  `Rule::unique()->ignore()` form lands in v0.2.
- The `note` pivot column on Project ↔ Tag is stored in the pivot table and
  exposed on the model (`withPivot`), but editing pivot data in the UI ships
  in v0.2.
- Modules with `softDeletes` (Client, Project) get a **Show deleted** toggle
  and a **Restore** action, guarded by the generated `*.restore` permission.
- The `project.reports` block generates a Reports Lite dashboard at
  `/craft/reports` (bar, line, donut and table reports rendered as inline SVG).
  It is guarded by `report.view`, which the seeder grants to `admin`.
- The `project.settings` block generates a key/value settings page at
  `/craft/settings` (guarded by `settings.manage`). Read values anywhere with
  `\App\Models\Setting::fetch('site_name')`.
- `activity_log: true` generates an audit trail at `/craft/activity` (guarded
  by `activity.view`). Every generated model uses `LogsActivity`, so create,
  update, delete and restore events appear automatically.
- Switch to Arabic: set `APP_LOCALE=ar` — the Asil layout flips to RTL
  automatically.
