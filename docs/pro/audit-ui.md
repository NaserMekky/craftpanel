# Audit UI

The free activity log records changes but only exposes a simple timeline. PRO
adds a searchable, filterable audit browser over that same `Activity` data: no
second audit table, no duplicate listeners, no extra dependency.

## Enable

```yaml
project:
  activity_log: true   # free feature — required
  pro:
    audit_ui: true
```

```bash
php artisan craft:generate
php artisan migrate
```

`craft:validate` fails when `audit_ui` is on and `activity_log` is off. Both
visual stacks are supported; the API stack ignores the block.

## What is generated

| File | Purpose |
|---|---|
| `app/Http/Controllers/CraftAuditController.php` | Filtering, pagination and detail view |
| `resources/views/craft/audit/index.blade.php` | Searchable activity list |
| `resources/views/craft/audit/show.blade.php` | One entry with its old/new diff |
| `routes/craft/pro-audit.php` | `craft.audit.*` routes |
| `tests/Feature/Craft/AuditUiTest.php` | Generated Pest coverage |

The list filters by free-text search (subject type/id), event
(`created`/`updated`/`deleted`/`restored`) and subject type. Each row links to a
detail page that renders the `field => {old, new}` diff stored by the free
`LogsActivity` trait.

## Routes and access

| Method | URI | Name | Permission |
|---|---|---|---|
| GET | `/craft/audit` | `craft.audit.index` | `activity.view` |
| GET | `/craft/audit/{activity}` | `craft.audit.show` | `activity.view` |

The seeder grants `activity.view` to the `admin` role. The audit browser is
read-only: it never edits or deletes entries.

## Relationship to the free activity page

- `/craft/activity` (free) is a quick timeline for day-to-day reference.
- `/craft/audit` (PRO) is the investigation screen: filters, subject lookup and
  a per-entry diff.

Both read the same `craft_activity_log` table, so there is no data migration
when PRO is enabled.

## Customisation

The controller and both views are hybrid files with `@craft:custom` regions.
Typical additions:

- a causer filter (`causer_id` / `causer_type`);
- links from a subject type to its module screen;
- retention controls in a scheduled command using `Activity::query()`.

Disabling `audit_ui` leaves the activity log (and `/craft/activity`) untouched.

## Tests

```bash
php artisan test --filter=AuditUiTest
```

The generated test exercises the filtered index, the detail page and guest
redirection.
