# CraftPanel PRO

CraftPanel PRO is the commercial companion package (`craftpanel/pro`) to the
MIT-licensed CraftPanel core. It adds project-level features that agencies and
product teams usually build by hand, while keeping the free workflow intact:
you describe the feature in `craft.yaml`, run `php artisan craft:generate`, and
receive ordinary Laravel code.

- **Generation-time only** — a generated app has **zero runtime dependency** on
  `craftpanel/pro`. You can uninstall the package and the panel keeps working.
- **One blueprint, every stack** — PRO never replaces the free generator. It
  adds an extension to the same pipeline, so models, migrations, policies and
  permissions are still produced by the open-source stacks.
- **Visual stacks only** — PRO output targets `livewire` and `blade`. The
  headless `api` stack ignores `project.pro`, so the same blueprint can still
  generate a JSON API.
- **Editable output** — PRO files use the same generated/hybrid classification
  and `@craft:custom` regions as the free generator, so safe regeneration and
  hand edits keep working.
- **Offline licensing** — a signed license key is verified locally with no
  phone-home. Expired keys keep working for a 14-day grace window. See
  [license activation](licensing.md).

## Install

```bash
composer require "craftpanel/pro:^0.1"
```

Laravel package discovery registers `CraftPanel\Pro\ProServiceProvider`, which
tags the PRO extension into `craft:generate` and merges the package's default
configuration automatically — there is no config file to publish and no service
to run. PRO requires the free core, one visual stack and a CraftPanel
`craft.yaml`.

If you use a private Composer repository, add it to `repositories` and
authenticate with the license credentials supplied at purchase time:

```bash
composer config repositories.craftpanel-pro composer https://repo.craftpanel.dev/pro
composer require "craftpanel/pro:^0.1"
```

> The package is proprietary. See
> [pricing and licensing](pricing-licensing.md) and
> [`packages/pro/LICENSE.md`](../../packages/pro/LICENSE.md).

## Activate the license

PRO works in evaluation mode without a key (warnings only) during the alpha.
To register your license, either set it in the environment:

```dotenv
CRAFTPANEL_PRO_LICENSE_KEY=CPRO1.eyJ2IjoxLCJpZCI6...
```

or activate it once:

```bash
php artisan craft:license --key="CPRO1.eyJ2IjoxLCJpZCI6..."
php artisan craft:license --json
```

The key is stored in `storage/craftpanel/license.key` (`0600`) and verified
offline. Expired licenses keep working for 14 days; set
`CRAFTPANEL_PRO_LICENSE_ENFORCE=true` to turn warnings into hard blocks. Full
reference: [license activation](licensing.md).

## Enable a feature

Everything lives under `project.pro` in `craft.yaml`:

```yaml
schema: 1
project:
  name: CraftFlow
  stack: blade
  theme: asil
  locales: [en, ar]
  default_locale: en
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
      - name: projects_by_status
        module: Project
        type: bar
        group_by: status
        aggregate: count
```

Then:

```bash
php artisan craft:validate
php artisan craft:generate
php artisan migrate
php artisan db:seed --class=CraftPermissionsSeeder
```

`craft:validate` reports PRO configuration errors with the rest of the
blueprint. Unknown modules, incomplete advanced reports and `audit_ui` without
`activity_log` fail before any file is written. On the `api` stack the block is
ignored rather than rejected.

The full key-by-key reference is in [configuration.md](configuration.md).

## Features

| Feature | Config key | What it generates | Page |
|---|---|---|---|
| Notification Center | `notifications` | `craft_notifications` table, `CraftNotification` model, inbox, read/read-all actions, tests | [notifications.md](notifications.md) |
| Audit UI | `audit_ui` | Searchable/filterable activity browser over the free activity log, detail diff, tests | [audit-ui.md](audit-ui.md) |
| Import / Export | `import_export` | CSV template, export, upload → preview → column mapping → validated import, tests | [import-export.md](import-export.md) |
| Approval Workflows | `approvals` | `craft_approvals` table, `CraftApproval` model, submit/approve/reject queue, tests | [approvals.md](approvals.md) |
| Tree / Nested Manager | `tree` | `parent_id`/`sort_order` migration when missing, recursive reorder/reparent screen, tests | [tree.md](tree.md) |
| Advanced Reports | `advanced_reports` | Multi-metric SVG dashboards with date ranges on top of Reports Lite, tests | [advanced-reports.md](advanced-reports.md) |
| Multi-Tenancy | `tenancy` | Tenant model/table, tenant columns, request-scoped global scope, tenant switcher, tests | [tenancy.md](tenancy.md) |

## Generated routes

| Route name | Path | Guard |
|---|---|---|
| `craft.notifications.*` | `/craft/notifications` | `auth` |
| `craft.audit.*` | `/craft/audit` | `auth`, `permission:activity.view` |
| `craft.pro.import-export.*` | `/craft/import-export` | `auth` + the module's `view`/`create` permission |
| `craft.pro.approvals.*` | `/craft/approvals` | `auth` + the module's `view`/`update` permission |
| `craft.pro.tree.*` | `/craft/tree/{module}` | `auth` + module `view`/`update` |
| `craft.pro.reports.*` | `/craft/advanced-reports` | `auth` + module `view` |
| `craft.tenants.*` | `/craft/tenants` | `auth` |

PRO deliberately reuses the free module permissions (`client.view`,
`project.update`, …) instead of inventing a second permission model. Tenant
management is available to any signed-in user; restrict it with your own
policy or middleware if only administrators should switch tenants.

## Zero-runtime promise

PRO emits controllers, models, views, routes, migrations, translations and
tests into your application. It never adds a service provider or package
reference to the generated app, and generated tests boot with the free PRO
package absent. The recipe is identical to the free stacks:

1. Generate.
2. Run the generated tests.
3. Remove `craftpanel/pro` (and the generator packages) from `composer.json`.
4. The panel still migrates, seeds, renders and passes its tests.

The CI kitchen-sink scenario runs this check for both visual stacks.

## Regeneration

- Generated PRO files are recorded in `.craft/manifest.json` and rewritten
  deterministically.
- Hybrid files (models, controllers, views, middleware, `TenantContext`) carry
  `@craft:custom` regions; your additions survive regeneration.
- Disabling a feature stops writing its files on the next run, but the generator
  does not delete files it no longer plans. Use `.craft/manifest.json` (and
  `craft:status` for module-owned orphans) to find them, then delete them
  yourself — or roll a whole module back with `craft:rollback Module`.
- PRO migration filenames get real timestamps from the shared generator, so
  they order correctly after the free module migrations.

## Docs

- [Configuration reference](configuration.md)
- [License activation](licensing.md)
- [Notifications](notifications.md)
- [Audit UI](audit-ui.md)
- [Import / Export](import-export.md)
- [Approvals](approvals.md)
- [Tree manager](tree.md)
- [Advanced reports](advanced-reports.md)
- [Multi-tenancy](tenancy.md)
- [Pricing and licensing](pricing-licensing.md)
