# `project.pro` configuration reference

PRO reads a single optional block in `craft.yaml`:

```yaml
schema: 1
project:
  # free project settings…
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

- The block is optional. Without it (or with `pro: {}`) the generator behaves
  exactly like the free version.
- Unknown keys inside `project.pro` are ignored, so a blueprint can carry
  future or app-specific PRO metadata safely.
- Module names are normalised to `StudlyCase` (`client` → `Client`); column
  names are normalised to `snake_case`.
- A module must exist in `craft/modules/*.yaml`; otherwise generation fails
  with `project.pro.<feature> references unknown module [Name].`
- On the `api` stack the whole block is ignored. The same blueprint therefore
  generates a PRO-enabled Blade/Livewire panel and a plain JSON API.

## Feature keys

### `notifications`

| Value | Effect |
|---|---|
| `true` | Generate the notification center. |
| `false` (or omitted) | No notification files. |
| `{enabled: false}` | Explicitly off. |

Generates a migration, `App\Models\CraftNotification`, controller, inbox view,
routes and a feature test. See [notifications.md](notifications.md).

### `audit_ui`

| Value | Effect |
|---|---|
| `true` | Generate the audit browser. |
| `false` (or omitted) | No audit files. |
| `{enabled: false}` | Explicitly off. |

Requires the **free** activity log:

```yaml
project:
  activity_log: true
  pro:
    audit_ui: true
```

Without it validation fails with
`project.pro.audit_ui requires project.activity_log: true.`
See [audit-ui.md](audit-ui.md).

### `import_export`, `approvals`, `tree`

A list of module names. These equivalent shapes are accepted:

```yaml
pro:
  import_export: [Client, Project]        # string list
  approvals: Project                      # a single string
  tree:
    modules: [Category]                   # wrapper object
  # also: {module: Category}
```

Each entry opts one module in. `import_export` exports/imports the module's
persisted, non-password fields; `approvals` adds the module to the approval
queue; `tree` adds it to the nested manager. Unknown names are validation
errors.

### `tenancy`

| Shape | Defaults |
|---|---|
| `true` | `model: Tenant`, `foreign_key: tenant_id`, `slug_column: slug`, `name_column: name` |
| mapping | Any omitted key falls back to the defaults above |
| `false` / omitted | Tenancy disabled |
| `{enabled: false}` | Explicitly off |

```yaml
pro:
  tenancy:
    model: Workspace            # generated App\Models\Workspace
    foreign_key: workspace_id   # added to every other module table
    slug_column: slug           # tenant URL/selector key
    name_column: name           # human label in the switcher
```

The model name is also used for its table (`Workspace` → `workspaces`) and for
the management controller/route. Do not create a module with the same name.
See [tenancy.md](tenancy.md).

### `advanced_reports`

A single report mapping, a list, or `{reports: [...]}`:

```yaml
pro:
  advanced_reports:
    - name: projects_by_status       # optional; defaults to the module name
      module: Project                # required
      type: bar                      # bar | line | donut | table; default bar
      group_by: status               # optional column; omit for one total
      aggregate: count               # count | sum | avg; default count
      column: budget                 # required for sum/avg
      date_column: due_date          # optional: enables the from/to filter
      label: {en: Projects by status, ar: المشاريع حسب الحالة}
```

Validation rules:

- `module` must exist.
- `type` must be `bar`, `line`, `donut` or `table`.
- `aggregate: sum` and `aggregate: avg` require `column`.
- `name` is normalised to `snake_case`; duplicate names are not merged, so keep
  them unique for readable navigation.

Reports use the module's `*.view` permission and live at
`/craft/advanced-reports`, separate from the free Reports Lite dashboard at
`/craft/reports`. See [advanced-reports.md](advanced-reports.md).

## License settings

The license is **not** configured in `craft.yaml`; it is deployment
configuration, read from the environment or the stored key file:

| Env var | Config key | Default |
|---|---|---|
| `CRAFTPANEL_PRO_LICENSE_KEY` | `craft.pro.license.key` | `null` |
| `CRAFTPANEL_PRO_LICENSE_FILE` | `craft.pro.license.path` | `storage/craftpanel/license.key` |
| `CRAFTPANEL_PRO_LICENSE_PUBLIC_KEY` | `craft.pro.license.public_key` | bundled public key |
| `CRAFTPANEL_PRO_LICENSE_GRACE_DAYS` | `craft.pro.license.grace_days` | `14` |
| `CRAFTPANEL_PRO_LICENSE_ENFORCE` | `craft.pro.license.enforce` | `false` (alpha) |

The environment key wins over the file. Verification is offline, and an expired
key keeps working for the grace window. See [license activation](licensing.md)
for the commands, JSON status output and key issuance.

## Validation summary

`php artisan craft:validate` and `craft:generate` fail before writing files when:

- `import_export`, `approvals` or `tree` reference a module that is not loaded;
- an advanced report references an unknown module, uses an unsupported type, or
  asks for `sum`/`avg` without `column`;
- `audit_ui` is enabled while `project.activity_log` is false.

The `api` stack ignores these checks and all PRO output by design.

## Disabling and removing features

Remove the key (or set it to `false`) and regenerate. PRO stops planning that
feature's files, but the generator does not delete files it no longer plans:
the previously written paths stay in `.craft/manifest.json`. Delete those PRO
files yourself (the module-owned ones can be removed with
`craft:rollback Module`); they are not required by the rest of the app once the
feature is off. Hand-written custom blocks in hybrid files survive as usual
whenever a file is regenerated.

## Complete example

See [`demo-app-pro/craft.yaml`](../../demo-app-pro/craft.yaml) for a
kitchen-sink blueprint used by the E2E suite: notifications, audit UI, Client
import/export, Project approvals, Category tree, tenant scoping and two
advanced reports, all over the free demo modules.
