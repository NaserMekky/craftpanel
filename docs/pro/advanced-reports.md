# Advanced Reports

A second reporting layer for metrics that need a date range or a different
shape than the free Reports Lite dashboard. Reports are ordinary controller
code with inline SVG — no Chart.js, no external JS.

## Enable

```yaml
project:
  pro:
    advanced_reports:
      - name: projects_by_status
        module: Project
        type: bar
        group_by: status
        aggregate: count
        label: {en: Projects by status, ar: المشاريع حسب الحالة}

      - name: estimates_by_priority
        module: Task
        type: bar
        group_by: priority
        aggregate: sum
        column: estimate_hours
        date_column: due_date
        label: {en: Estimates by priority, ar: التقديرات حسب الأولوية}
```

```bash
php artisan craft:generate
```

A single mapping, a list, or `{reports: [...]}` is accepted. Keys normalise to
snake_case and module names to StudlyCase; see the
[configuration reference](configuration.md).

## What is generated

| File | Purpose |
|---|---|
| `app/Http/Controllers/CraftAdvancedReportController.php` | Definitions, date filter, aggregate queries |
| `resources/views/craft/pro-reports/index.blade.php` | Inline SVG charts and tables |
| `routes/craft/pro-reports.php` | `craft.pro.reports.index` |
| `tests/Feature/Craft/AdvancedReportTest.php` | Generated Pest coverage |

The controller bakes the definitions in at generation time (model, label,
group-by, aggregate, column, date column and permission), so the dashboard has
no runtime dependency on `craftpanel/pro`.

## Options

| Key | Required | Values |
|---|---|---|
| `name` | no | snake_case identifier; defaults to the module name |
| `module` | yes | a loaded module |
| `type` | no | `bar` (default), `line`, `donut`, `table` |
| `group_by` | no | a module column or `created_at`/`updated_at`; omit for a single total |
| `aggregate` | no | `count` (default), `sum`, `avg` |
| `column` | for `sum`/`avg` | numeric column |
| `date_column` | no | enables the from/to filter on that date column |
| `label` | no | per-locale label map (`label.en`, `label.ar`, …) |

Validation rejects unknown modules, unsupported types and `sum`/`avg` without a
column before writing any files.

## Rendering

- `bar` — vertical SVG bars with value labels.
- `line` — SVG polyline with points and truncated category labels.
- `donut` — SVG ring with a colour legend and total.
- `table` — accessible HTML table with label/value rows.

Every non-table report also renders the underlying table below the chart, and
each report shows its total and aggregate metadata. Grouped queries are ordered
by value descending and capped at 20 buckets; totals without `group_by` render a
single row. The date range uses `whereDate` on `date_column` and applies to every
report that defines it.

## Routes and permissions

| Method | URI | Name |
|---|---|---|
| GET | `/craft/advanced-reports` | `craft.pro.reports.index` |

The page is separate from the free `/craft/reports` dashboard, so both can be
enabled together. Each report is only rendered when the signed-in user has the
module's `*.view` permission. Guests are redirected to login.

## Customising

Add charts, filters or exports inside the controller/view `@craft:custom`
blocks. Common patterns:

- add a `date_granularity` and group by `DATE_FORMAT(...)` for monthly series;
- add a tenant filter when `project.pro.tenancy` is enabled;
- add a CSV download that reuses the same aggregate queries.

Disabling `advanced_reports` leaves the free Reports Lite files untouched.

## Tests

```bash
php artisan test --filter=AdvancedReportTest
```

The generated test renders the report with factory data, applies a date range
and checks guest access.
