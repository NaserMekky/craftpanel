# Multi-Tenancy

Request-scoped tenancy for the generated panel. Every module table gets a
nullable tenant foreign key, models are automatically scoped to the active
tenant, new records inherit it, and a small switcher lets users move between
tenants. There is no tenant package and no per-model code to edit.

## Enable

```yaml
project:
  pro:
    tenancy:
      model: Tenant              # generated App\Models\Tenant
      foreign_key: tenant_id     # column added to module tables
      slug_column: slug          # unique key in the tenant table
      name_column: name          # label shown in the switcher
```

Shortcuts:

```yaml
pro:
  tenancy: true                  # Tenant / tenant_id / slug / name
  # or only override what you need:
  tenancy:
    model: Workspace
```

After installing/upgrading PRO, run `php artisan craft:install` once (or add
the middleware manually) so the generated `CraftPanelServiceProvider` pushes
`App\Http\Middleware\ResolveTenant` into the `web` group. Then:

```bash
php artisan craft:generate
php artisan migrate
```

The tenant model name must not collide with a module name.

## What is generated

| File | Purpose |
|---|---|
| `database/migrations/*_create_tenants_table.php` | Tenant table with unique slug, name, timestamps |
| `database/migrations/*_add_tenancy_columns.php` | `tenant_id` FK on every other module table |
| `app/Models/Tenant.php` | Tenant model (slug/name fillable, custom region) |
| `app/Support/TenantContext.php` | Per-request tenant id, `set/get/check/clear/run/tenant` |
| `app/Models/Scopes/TenantScope.php` | Adds `where tenant_id = …` when a tenant is active |
| `app/Http/Middleware/ResolveTenant.php` | Reads the session, scopes models, assigns new records |
| `app/Http/Controllers/CraftTenantController.php` | List, create, switch, delete |
| `resources/views/craft/tenants/index.blade.php` | Tenant management screen |
| `routes/craft/pro-tenancy.php` | `craft.tenants.*` routes |
| `tests/Feature/Craft/TenancyTest.php` | Generated Pest coverage |

Modules that already define the foreign key are skipped by the column
migration. The foreign key is nullable and `nullOnDelete`, so deleting a tenant
detaches its rows rather than deleting them.

## How scoping works

1. `ResolveTenant` reads `craft.tenant_id` from the session.
2. If the tenant exists, `TenantContext::set(id)`; otherwise the session key is
   dropped and the context stays `null`.
3. A global `TenantScope` is attached to every generated module model. It only
   adds a `where` when a tenant is active.
4. A `creating` listener fills the foreign key when it is `null` and a tenant is
   active.
5. `terminate()` clears the context so queued jobs, console commands and tests
   never inherit another request's tenant.

A **null context means no filter** (the deliberate "all tenants" mode used by
seeding and console commands). The tenant model itself is never scoped.

```php
use App\Support\TenantContext;

TenantContext::id();                 // int|null
TenantContext::check();              // bool
TenantContext::tenant();             // Tenant|null

TenantContext::run($tenantId, function (): void {
    // queries here are scoped to that tenant, then the previous context returns
});

Project::withoutGlobalScope(\App\Models\Scopes\TenantScope::class)->count();
```

The scope and listeners are registered idempotently on each request
(`hasGlobalScope()` / `hasListeners()` guards), so long-running workers and
tests that refresh the application container stay correct.

## Routes and access

| Method | URI | Name |
|---|---|---|
| GET | `/craft/tenants` | `craft.tenants.index` |
| POST | `/craft/tenants` | `craft.tenants.store` |
| POST | `/craft/tenants/{tenant}/switch` | `craft.tenants.switch` |
| DELETE | `/craft/tenants/{tenant}` | `craft.tenants.destroy` |

All routes require authentication. Tenant management intentionally has no
dedicated permission: every signed-in panel user can create/switch tenants. If
only administrators should do that, add a policy or
`permission:` middleware in the generated route file.

## Creating and switching tenants

```php
$tenant = Tenant::create(['slug' => 'acme', 'name' => 'Acme Inc']);

session(['craft.tenant_id' => $tenant->id]);
// or: TenantContext::set($tenant->id) inside a job/command
```

New module records created during a request automatically receive the active
tenant id. Records created from the console are unscoped unless you explicitly
set the context with `TenantContext::run()`.

## Customisation

Typical extensions live in the hybrid files' `@craft:custom` blocks:

- resolve the tenant from a domain/subdomain instead of the session;
- add a `tenant()` relationship to module models;
- add tenant-aware unique rules (for example, slug unique per tenant);
- cascade-delete tenant data in `CraftTenantController::destroy`;
- add a tenant column/filter to list screens.

## Tests

```bash
php artisan test --filter=TenancyTest
```

The generated test creates and switches tenants, proves records from one tenant
are invisible to another, and blocks guests from tenant management.
