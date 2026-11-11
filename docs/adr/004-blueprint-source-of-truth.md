# ADR 004: Blueprint as the single source of truth + safe regeneration

- **Status:** Accepted (2026-11)
- **Context:** Generated code drifts from its definition. Two classic
  answers are "never regenerate" (QuickAdminPanel's weakness — no
  round-trip) or "regenerate everything" (destroys user edits).
- **Decision:**
  - YAML blueprints in the repo (`craft.yaml` +
    `craft/modules/<module>.yaml`, `schema: 1`) are the **only** source of
    truth; a field is declared once and drives the migration column,
    validation rules, factory, view widget, lang keys and permissions.
  - Generation is a pipeline: **Load → Validate → Resolve → Plan → Diff →
    Render**.
  - Every planned file gets a **classification**:
    - `generated` — owned by CraftPanel, safely overwritten,
    - `hybrid` — regenerated but regions between
      `@craft:custom start/end` markers are preserved,
    - `user-owned` — written once, never touched again.
  - `.craft/manifest.json` (sha256 per file + classification) enables
    `craft:diff`, drift detection and `craft:rollback`.
  - Migrations get deterministic increasing timestamps so re-running
    generation does not create duplicate migrations.
- **Consequences:**
  - Editing the blueprint then re-running `craft:generate` is the normal
    workflow; hand-edits inside custom markers survive.
  - Users commit blueprints + generated files; a CI job can assert
    `craft:generate` produces no diff (like `openapi generate`).
  - Schema versioning (`schema: 1`) leaves room for format evolution
    without breaking user files.
