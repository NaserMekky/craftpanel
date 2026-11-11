# craftpanel/ui-builder (Phase 2 — placeholder)

The **local UI Builder**: a bundled Livewire app (`php artisan craft:ui`)
that edits the YAML blueprints visually — modules, fields, relations,
permissions — and triggers generation. Local-first: no SaaS, the blueprint
files stay the single source of truth on disk.

Status: **not implemented yet**. This package reserves the namespace
(`CraftPanel\Builder\`).

Planned shape (see `docs/plan/05-roadmap.md`):

- route `/craft-builder` (config-gated, local-only by default),
- Livewire 3 components that read/write `craft/modules/*.yaml`,
- zero magic: saving in the UI produces the exact YAML a developer would
  write by hand.
