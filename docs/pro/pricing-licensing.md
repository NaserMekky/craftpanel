# Pricing and licensing

CraftPanel is **open core**. The generator, the Livewire/Blade/API stacks, the
themes and the local UI Builder are MIT licensed. PRO is a separate,
proprietary package that adds the workflows agencies usually bill for.

## Plans

| Plan | Price | Includes |
|---|---|---|
| **Community** | $0, forever | MIT core, all three stacks, Asil + AdminLTE 4 themes, CLI, UI Builder, every free feature (relations, media, reports lite, settings, activity log, calendar, impersonation, i18n, safe regeneration) |
| **PRO Individual** | **$79 / year** or **$149 lifetime** | Every PRO feature, one developer seat, one production application, updates for the license term |
| **PRO Agency** | **$199 / year** | PRO for 5 seats, unlimited client applications, priority support (48 h) |
| **Enterprise** | from **$1,500 / year** | Support SLA, onboarding/training, custom module work, invoice/PO handling |

Prices are compared with cloud generators that charge per year and keep your
project on their servers. CraftPanel runs locally, and the generated code is
yours.

> "Production application" means one deployed app per seat. Local, staging,
> testing and CI environments for that app are unlimited. An agency plan covers
> client work; an individual plan covers your own product.

## What the PRO license allows

- Install `craftpanel/pro` on the licensed number of developer machines.
- Generate files into any number of local/staging/test copies of the licensed
  production application.
- Read, modify, commit and deploy the **files the package generates**. Those
  files are your application code and have no runtime dependency on
  `craftpanel/pro`.
- Keep using generated code after the license term ends; the term governs
  updates and new generations with the PRO package.

## What it does not allow

- Redistributing, reselling, sublicensing or publishing the `craftpanel/pro`
  source, its stubs, or a derivative generator built from them.
- Sharing license credentials or a private Composer repository URL.
- Removing copyright/license notices from the package itself.

The generated application code is not restricted by the PRO license. The free
packages remain MIT and are unaffected. See
[`packages/pro/LICENSE.md`](../../packages/pro/LICENSE.md) for the binding text.

## Distribution and activation

- PRO is delivered through an authenticated private Composer repository.
- **Activation is offline.** The license key is self-contained: a small JSON
  payload (licensee, plan, seats, expiry) signed with Ed25519. The package
  ships only the public key, so the signature is checked locally.
- Activate with `php artisan craft:license --key="CPRO1...."` (stored in
  `storage/craftpanel/license.key` with `0600`), or set
  `CRAFTPANEL_PRO_LICENSE_KEY` in the environment. See
  [license activation](licensing.md).
- There is **no phone-home**, no per-request activation check and no hidden
  telemetry. The package works offline and on air-gapped machines.
- An expired license keeps working for a **14-day offline grace window**, so a
  renewal never interrupts a sprint.
- Updating is a normal `composer update craftpanel/pro` while the license is
  active.
- The generated app can be handed to a client without exposing your
  credentials; it contains no PRO runtime code and needs no license.

During the alpha, enforcement is soft by default: missing, expired or invalid
keys print warnings but do not block generation. Agencies and commercial builds
can opt into strict mode with `CRAFTPANEL_PRO_LICENSE_ENFORCE=true`; the `api`
stack is never affected because it ignores `project.pro`.

This keeps the developer experience identical to the free packages: no login
screen inside the panel, no build-time network call, no vendor lock after
generation.

## Why this split

The free tier protects the thing every project needs: CRUD, relations,
permissions, translations, themes, media, a local builder and safe
regeneration. PRO charges for work that saves professional teams hours:
tenancy, CSV import/export, approvals, notifications, audit browsing, nested
content and advanced reports.

No CRUD fundamental is ever moved behind the paid tier. If a PRO feature
becomes table stakes for the community, it can move to the free core in a later
release.

## Buying and support

- Checkout and invoicing run through a merchant of record (Lemon Squeezy or
  Paddle) so VAT and sales tax are handled globally.
- License keys and repository credentials are issued by email after purchase.
- Support covers installation, generation errors and documented PRO behaviour.
  Custom application work is available under Enterprise or a separate quote.
- Security reports should go to the private address published on the commercial
  site, not a public issue tracker.

## Alpha note

CraftPanel `0.1.0-alpha.1` is the first public alpha. Pricing above is the
launch plan and may change before the stable `1.0` release; licenses purchased
during alpha keep the terms they were sold with.
