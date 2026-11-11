# craftpanel/ui-builder

The **local UI Builder**: a bundled Livewire app that edits the YAML blueprints
visually — modules, fields, relations, permissions — and can trigger
generation. Local-first: no SaaS, the blueprint files stay the single source of
truth on disk.

```bash
php artisan craft:ui           # print the builder URL
php artisan craft:ui --serve   # also start `php artisan serve`
```

The builder is mounted at `/craft-builder` and is **enabled in the `local`
environment only** by default. It writes `craft.yaml` and
`craft/modules/*.yaml`; nothing else is stored anywhere.

```php
// config/craft-builder.php (publish with --tag=craft-builder-config)
return [
    'enabled' => env('CRAFT_BUILDER_ENABLED'), // null = local-only
    'path' => env('CRAFT_BUILDER_PATH', 'craft-builder'),
    'middleware' => ['web'],                   // add 'auth' when exposing it
];
```

## What it does

- Lists the modules in `craft/modules/` and creates new blueprints.
- Edits module settings: table, soft deletes, timestamps, permissions.
- Edits fields: name, type, rules, options, defaults, length/precision/scale,
  list flags (show/searchable/sortable/badge/filter), column span and
  per-locale labels.
- Edits relations: `belongsTo`, `hasMany`, `hasOne`, `belongsToMany` (with
  pivot columns), `morphMany` and `morphTo`.
- Shows a live YAML preview of exactly what **Save** will write.
- Runs `craft:generate` (all modules, or just the current module with
  **Save & generate**) and shows the generator output.
- Validates before writing: invalid blueprints are reported and the files are
  left untouched.

## Zero magic

Saving produces the same compact YAML a developer would write by hand:

```yaml
schema: 1
module: Project
softDeletes: true
permissions: [view, create, update, delete, restore]
fields:
  - name: name
    type: string
    rules: [required, 'max:120']
    list: {show: true, searchable: true, sortable: true}
```

`YamlWriter` preserves key order and quotes scalars correctly; the files remain
plain, reviewable, git-friendly YAML. Comments in an existing file are not
preserved when that module is saved from the UI — edit by hand if you need
them.

## Deliberate limitations (v0.2)

- Module names cannot be renamed in the UI (relations would need rewriting).
- Navigation overrides (`navigation:`) are preserved but not edited.
- `unique`, `help`, `placeholder` and `rows` are preserved but not edited.
