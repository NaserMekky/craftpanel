# ADR 001: Open Core distribution model

- **Status:** Accepted (2026-11)
- **Context:** CraftPanel competes with closed/subscription generators
  (QuickAdminPanel, Laravel Generator tools). Competitors either die with
  their maintainers (losing users' ability to regenerate) or push users to
  SaaS builders where the schema lives in the vendor's database.
- **Decision:** Ship as an **open-core monorepo**:
  - `craftpanel/core`, `craftpanel/stacks/*`, `craftpanel/themes`,
    `craftpanel/ui-builder` — **MIT**, free forever.
  - A future `craftpanel/pro` (closed, paid license) may add premium
    *stacks/themes/field types* that are additive, never required for a
    working panel.
- **Consequences:**
  - Trust: local-first + MIT core is our wedge against dead/locked-in
    competitors.
  - The engine, blueprint format and generation contract **must** remain
    fully usable with only MIT packages — PRO may only extend.
  - Bundled themes may carry MIT/Apache-2.0 assets only (see THEMES.md).
  - Paid features cannot live on the critical generation path.
