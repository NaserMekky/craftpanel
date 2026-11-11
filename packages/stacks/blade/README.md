# craftpanel/stack-blade

The classic **Blade + controllers** stack: server-rendered CRUD with Blade
views, FormRequests and resource controllers — no JavaScript framework is
required to use the generated panel.

Status: **shipped in alpha 0.1**. It follows the same `Stack` contract as
[`craftpanel/stack-livewire`](../livewire):

- registers into `CraftPanel\Support\StackRegistry`,
- generates per-module file sets through `ModuleFileSet` / `ProjectFileSet`,
- honors the same theme contract (`craft.layouts.app`) and permission model.

## Generated files per module

| File | Purpose |
|---|---|
| `app/Http/Controllers/{Module}Controller.php` | `index/create/store/show/edit/update/destroy` (+ soft-delete `restore`) |
| `app/Http/Requests/Store{Module}Request.php` | Store validation |
| `app/Http/Requests/Update{Module}Request.php` | Update validation |
| `resources/views/craft/{modules}/*.blade.php` | List, create, edit, show and shared form views |
| `routes/craft/{modules}.php` | Resourceful routes with per-action permissions |
| `tests/Feature/Craft/{Module}Test.php` | HTTP feature tests |

Migrations, models, policies, enums, factories, translations, the permissions
seeder, navigation and the test helper are shared with the Livewire stack via
the core codegen traits.

## Usage

```bash
php artisan craft:install --stack=blade
php artisan craft:generate
```

Set `stack: blade` in `craft.yaml` (or pass `--stack=blade` to
`craft:install` when creating it). One stack per project.

See [`docs/quick-start.md`](../../../docs/quick-start.md) for the full flow.
