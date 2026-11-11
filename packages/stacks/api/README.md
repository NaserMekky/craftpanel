# craftpanel/stack-api

The **headless JSON API** stack: REST controllers, API Resources, Sanctum
authentication and feature tests. It generates no Blade views, navigation or
translation files — any frontend (SaaS SPA, mobile app, another service) can
consume the panel over HTTP.

Status: **shipped in alpha 0.1**. It follows the same `Stack` contract as
[`craftpanel/stack-livewire`](../livewire) and [`craftpanel/stack-blade`](../blade):

- registers into `CraftPanel\Support\StackRegistry`,
- generates per-module file sets through `ModuleFileSet` / `ProjectFileSet`,
- reuses the same models, policies, FormRequests, enums, factories and
  permissions seeder as the other stacks.

## Generated files per module

| File | Purpose |
|---|---|
| `app/Http/Controllers/Api/{Module}Controller.php` | `index/store/show/update/destroy` (+ soft-delete `restore`) |
| `app/Http/Resources/{Module}Resource.php` | JSON shape, including `whenLoaded` relations |
| `app/Http/Requests/Store{Module}Request.php` | Store validation |
| `app/Http/Requests/Update{Module}Request.php` | Update validation |
| `routes/api-craft/{modules}.php` | Resourceful API routes guarded by Sanctum + permissions |
| `tests/Feature/Craft/Api/{Module}ApiTest.php` | JSON feature tests |

Migrations, models, policies, enums, factories, the permissions seeder and the
test helper are shared with the other stacks via the core codegen traits.

## Endpoints

All routes are registered by the generated `CraftPanelServiceProvider` under
`/api` with the `auth:sanctum` middleware:

| Method | Path | Action |
|---|---|---|
| `GET` | `/api/craft/{resources}` | Paginated list (`search`, `sort`, `direction`, filters, `trashed`) |
| `POST` | `/api/craft/{resources}` | Create (201) |
| `GET` | `/api/craft/{resources}/{id}` | Show |
| `PUT/PATCH` | `/api/craft/{resources}/{id}` | Update |
| `DELETE` | `/api/craft/{resources}/{id}` | Delete (204) |
| `POST` | `/api/craft/{resources}/{id}/restore` | Restore a soft-deleted record |

Each action is guarded by the same `permission:{module}.{ability}` middleware as
the web stacks, and the controller additionally calls `Gate::authorize()`.

## Usage

```bash
php artisan craft:install --stack=api
php artisan craft:generate
```

Set `stack: api` in `craft.yaml` (or pass `--stack=api` to `craft:install` when
creating it). One stack per project.

Issue a token for a user:

```php
$user->createToken('mobile')->plainTextToken;
```

Then call the API with `Authorization: Bearer {token}`.

See [`docs/quick-start.md`](../../../docs/quick-start.md) for the full flow.
