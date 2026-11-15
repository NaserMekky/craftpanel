# CraftFlow PRO — the commercial kitchen sink

The same six free demo modules, plus **every CraftPanel PRO feature** enabled
through `project.pro`. It is the blueprint used by the PRO E2E suite
(`php e2e/run.php demo-app-pro blade|livewire`) and a good starting point for a
real multi-tenant admin.

| Module | Free features | PRO participation |
|---|---|---|
| `Client` | soft deletes, email/phone/url/color, boolean filter, hasMany | CSV import/export |
| `Project` | enum/badge, currency, dates, belongsTo, belongsToMany pivot, morphMany | approvals, advanced report |
| `Task` | belongsTo, enum, integers, morphMany | advanced report (`sum` of estimates by priority) |
| `Category` | parent/child data, display name | tree manager |
| `Tag` | belongsToMany inverse | — |
| `Comment` | morphTo shared by Project + Task | — |

`tenant_id` is added to every non-tenant table, so the same modules become
tenant-scoped once a tenant is selected.

## PRO configuration

```yaml
project:
  activity_log: true          # required by audit_ui
  pro:
    notifications: true
    audit_ui: true
    import_export: [Client]
    approvals: [Project]
    tree: [Category]
    tenancy:
      model: Tenant
      foreign_key: tenant_id
    advanced_reports:
      - name: pro_projects_by_status
        module: Project
        type: bar
        group_by: status
        aggregate: count
        label: {en: "PRO — projects by status", ar: "احترافي — المشاريع حسب الحالة"}
      - name: pro_estimates_by_priority
        module: Task
        type: bar
        group_by: priority
        aggregate: sum
        column: estimate_hours
        date_column: due_date
        label: {en: "PRO — estimates by priority", ar: "احترافي — التقديرات حسب الأولوية"}
```

## Try it in a fresh Laravel app

```bash
composer create-project laravel/laravel craftflow-pro
cd craftflow-pro

# Free generator + one visual stack
composer config repositories.craftpanel path "/path/to/craftpanel/packages/*"
composer require craftpanel/stack-livewire craftpanel/themes
composer require craftpanel/pro

# Auth + assets (the panel redirects guests to /login)
composer require laravel/breeze --dev
php artisan breeze:install blade
npm install && npm run build

# Copy this blueprint
cp /path/to/craftpanel/demo-app-pro/craft.yaml craft.yaml
cp -r /path/to/craftpanel/demo-app-pro/craft ./

php artisan craft:install       # registers routes + PRO tenant middleware guard
php artisan craft:generate
php artisan migrate
php artisan db:seed --class=CraftPermissionsSeeder
php artisan tinker --execute="App\Models\User::first()->assignRole('admin')"

php artisan serve
```

Then open:

- `/craft/projects` — normal modules
- `/craft/import-export` — CSV workflow for Client
- `/craft/approvals` — submit/approve/reject Project
- `/craft/tree/categories` — nested Category manager
- `/craft/advanced-reports` — PRO SVG dashboards
- `/craft/audit` — audit browser
- `/craft/notifications` — in-panel inbox
- `/craft/tenants` — create/switch tenants

## Notes

- The generated app has **zero runtime dependency** on `craftpanel/pro`; the
  E2E suite boots it with the CraftPanel providers disabled and re-runs every
  test.
- PRO is ignored by the `api` stack. To generate the same domain as JSON, copy
  the blueprints and set `project.stack: api`; the free API tests pass without
  the PRO files.
- Category's tree columns (`parent_id`, `sort_order`) are added by PRO only
  when the module does not define them.
- The `note` pivot column on Project ↔ Tag and translatable fields exercise the
  free form pipeline alongside PRO.
- Full documentation: [`docs/pro`](../docs/pro/README.md).
