# ADR 003: Zero runtime dependency — generated code must live without us

- **Status:** Accepted (2026-11)
- **Context:** Generators that leave helper traits, base classes or view
    partials inside the vendor folder trap users: pull the package and the
    admin breaks. QuickAdminPanel notably ships runtime dependencies.
- **Decision:** After `craft:generate`, the generated app **must work with
  the CraftPanel packages removed**. Rules:
  - Generated files land in the app's own namespaces
    (`App\Models`, `App\Livewire`, `App\Policies`, …).
  - No generated file imports anything from `CraftPanel\*`.
  - The only third-party runtime requirements are mainstream packages the
    app already owns (Livewire, spatie/laravel-permission).
  - The theme is *published into the app* (copy, not reference).
  - `.craft/manifest.json` is an inert audit file — deleting it never breaks
    the app, only disables crafty diffs/rollbacks.
- **Consequences:**
  - Uninstall = delete the package; the panel keeps working.
  - CI enforces this: the E2E suite removes the packages (or runs the
    generated tests in a plain app) before asserting the panel passes.
  - CraftPanel is a **build-time** dependency, like a code generator, not a
    framework.
