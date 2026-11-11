# craftpanel/stack-blade (Phase 3 — placeholder)

The classic **Blade + controllers** stack: server-rendered CRUD with Blade
views, FormRequests and controllers — no JavaScript framework required.

Status: **not implemented yet**. This package exists to reserve the name and
the autoloading namespace (`CraftPanel\Stacks\Blade\`).

When it ships it will follow the same `Stack` contract as
[`craftpanel/stack-livewire`](../livewire):

- register into `CraftPanel\Support\StackRegistry`,
- generate per-module file sets through `ModuleFileSet` / `ProjectFileSet`,
- honor the same theme contract (`craft.layouts.app`) and permission model.

See `docs/plan/05-roadmap.md` for the roadmap.
