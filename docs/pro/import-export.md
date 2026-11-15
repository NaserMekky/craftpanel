# Import / Export

CSV import and export for selected modules, with a generated template, a
preview and a column-mapping step before anything is written.

## Enable

```yaml
project:
  pro:
    import_export: [Client, Project]
```

```bash
php artisan craft:generate
```

Equivalent forms (`import_export: Client`, `{modules: [...]}`) are accepted; see
the [configuration reference](configuration.md).

## What is generated

| File | Purpose |
|---|---|
| `app/Http/Controllers/CraftImportExportController.php` | Index, template, export, preview and import |
| `resources/views/craft/import-export/*.blade.php` | Landing, per-module screen, preview and result report |
| `routes/craft/pro-import-export.php` | Per-module routes under `craft.pro.import-export.*` |
| `tests/Feature/Craft/ImportExportTest.php` | Generated Pest coverage |

The controller bakes in a definition per module: the model class, display
column, permission prefix and the persisted, non-password columns. That keeps
import/export available with zero runtime dependency and avoids leaking fields
that should never be imported.

## Workflow

1. **Template** — download a one-row CSV containing the accepted headers.
2. **Export** — stream every record, ordered by id, with the same headers.
3. **Import** — upload a CSV (max 4 MB, `.csv`/`.txt`), see the first five rows,
   map each expected column to a source header, then import.
4. **Report** — see how many rows were created and every rejected row with its
   validation messages.

The uploaded file is stored temporarily on the `local` disk under
`pro-imports/`, and the pending import is tied to a one-time session token. The
preview is capped at five rows; the import reads the whole file.

## Import rules

- The first CSV row is the header row. A UTF-8 BOM is stripped automatically.
- Only mapped columns are imported; unmapped ones are skipped.
- Each row is validated with the module's required/nullable flags.
- Empty cells become `null`.
- Translatable columns accept either JSON (`{"en":"…","ar":"…"}`) or a plain
  value, which is stored under the app locale.
- Rows are **created**, not updated. Duplicate detection and upsert are not
  generated; add that in the `@craft:custom` region if your import is
  idempotent.
- Password columns are never included, and model events/casts still run.

## Routes and permissions

Routes use the module slug:

| Method | URI | Permission |
|---|---|---|
| GET | `/craft/import-export` | any module `*.view` to see the card |
| GET | `/craft/import-export/{module}` | `{module}.view` |
| GET | `/craft/import-export/{module}/template` | `{module}.view` |
| GET | `/craft/import-export/{module}/export` | `{module}.view` |
| POST | `/craft/import-export/{module}/preview` | `{module}.create` |
| POST | `/craft/import-export/{module}/import` | `{module}.create` |

The route names are `craft.pro.import-export.index`, `.show`, `.template`,
`.export`, `.preview` and `.import`. `craft:generate` adds per-module routes so
`route('craft.pro.import-export.projects.export')` works directly.

## Customisation

The controller and views are hybrid files. Common extensions:

- switch to Excel/JSON by replacing the CSV stream methods;
- add an `updateOrCreate` strategy with a unique key;
- enforce a maximum row count or per-user rate limit;
- add a `status` or `tenant_id` default when importing.

Keep changes inside `@craft:custom` blocks so regeneration is safe.

## Tests

```bash
php artisan test --filter=ImportExportTest
```

The generated test downloads the template, exports records, previews an upload
and imports a row through the real controller.
