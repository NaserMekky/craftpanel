# Tree / Nested Manager

A single screen for hierarchical modules (categories, folders, departments,
menus). PRO stores the hierarchy in the module itself with `parent_id` and
`sort_order`, so there is no second tree table and normal CRUD screens keep
working.

## Enable

```yaml
project:
  pro:
    tree: [Category]
```

```bash
php artisan craft:generate
php artisan migrate
```

The module does not need to declare `parent_id` or `sort_order`: PRO adds the
missing columns in a migration. If the module already defines one of them, only
the missing column is added (and only that column is dropped on rollback).
If it defines both, no tree migration is written.

Recommended blueprint additions when you want the fields visible in normal
forms/lists as well:

```yaml
fields:
  - name: parent_id
    type: integer
    nullable: true
    list: {show: false}
    form: {colSpan: 6}
    label: {en: Parent, ar: الأب}

  - name: sort_order
    type: integer
    default: 0
    list: {show: true, sortable: true}
    form: {colSpan: 6}
    label: {en: Order, ar: الترتيب}
```

`parent_id` is intentionally **not** declared as a relation: the tree screen
does not assume a specific relation name or display column, and adding a
self-referencing relation would change the generated module forms.

## What is generated

| File | Purpose |
|---|---|
| `database/migrations/*_add_tree_columns_to_{table}_table.php` | Missing `parent_id`/`sort_order` columns (when needed) |
| `app/Http/Controllers/CraftTreeController.php` | Tree loading, reorder and reparent |
| `resources/views/craft/tree/index.blade.php` | Module switcher and tree shell |
| `resources/views/craft/tree/branch.blade.php` | Recursive branch partial |
| `routes/craft/pro-tree.php` | `craft.pro.tree.*` routes |
| `tests/Feature/Craft/TreeManagerTest.php` | Generated Pest coverage |

The tree renders recursively from `parent_id`, ordered by `sort_order` then id,
and displays the module's usual display field (for example `name`). Reorder and
re-parent controls live on each row; normal editing stays on the module's own
screens.

## Moving nodes

The screen posts one of four actions:

| Action | Effect |
|---|---|
| `up` / `down` | Swap `sort_order` with the previous/next sibling |
| `parent` | Re-parent under the supplied `parent_id` |
| `root` | Move back to the top level (`parent_id = null`) |

Sibling order is normalised before a swap, and re-parenting appends the node at
the end of the destination's siblings, so repeated moves stay deterministic.
The controller prevents cycles by refusing to make a node a child of itself or
one of its descendants.

## Routes and permissions

| Method | URI | Name |
|---|---|---|
| GET | `/craft/tree/{module}` | `craft.pro.tree.show` |
| POST | `/craft/tree/{module}/move` | `craft.pro.tree.move` |

`{module}` is the module's route slug (for example `categories`). The route
uses `whereIn` so only opt-in modules are reachable. Viewing requires
`{module}.view`; moving requires `{module}.update`. Guests are redirected to
login by the usual `auth` middleware.

## Programmatic use

The migration and model stay ordinary Eloquent:

```php
$root = Category::query()->whereNull('parent_id')->orderBy('sort_order')->get();
$children = Category::query()->where('parent_id', $root->first()->id)->get();

$node->parent_id = $other->id;
$node->sort_order = 99;
$node->save();
```

For a drop-in tree API, wrap the controller's `tree()` helper or add a scope in
the model's `@craft:custom` region.

## Tests

```bash
php artisan test --filter=TreeManagerTest
```

The generated test builds a two-level tree, reorders siblings, moves a node
between branches, moves it back to the root and checks guest access.
