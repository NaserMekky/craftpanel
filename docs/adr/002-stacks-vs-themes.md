# ADR 002: Stacks and themes are orthogonal; one stack per project in v1

- **Status:** Accepted (2026-11)
- **Context:** Different teams want different code shapes for the same
  blueprint: Livewire components, classic Blade controllers, JSON APIs,
  Filament plugins, Inertia pages. Separately, they want different looks
  (RTL admin, Tabler-like, dark). Mixing the two axes in one setting — as
  some generators do — makes "switch UI kit" mean "rewrite everything".
- **Decision:**
  - A **stack** defines the code shape and owns generation:
    `CraftPanel\Support\Stack` implementations (`livewire`, `blade` and
    `api` in alpha 0.1; `filament`/`inertia` Phase 5). Stacks register themselves
    into `CraftPanel\Support\StackRegistry` via their own service
    providers.
  - A **theme** defines only the visual layer (layout + CSS), published
    under `craft-theme-{name}` tags; contract in THEMES.md.
  - In v1 the stack is chosen **per project** (`craft.yaml`), not per
    module; the theme can be switched at any time by re-publishing assets.
- **Consequences:**
  - Switching themes never regenerates PHP; switching stacks regenerates
    everything (accepted, rare event).
  - New stacks can't break existing ones — one stack at a time is
    implemented and tested.
  - Every stack must work with every theme (both honor
    `craft.layouts.app`).
