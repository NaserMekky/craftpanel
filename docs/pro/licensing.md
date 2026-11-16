# License activation

CraftPanel PRO uses a **self-contained, offline license key**. The key carries
a small JSON payload signed with Ed25519; the package ships only the matching
public key. Verification happens locally, so activation works on an air-gapped
machine and nothing is sent anywhere.

There is **no phone-home**, no per-request check and no telemetry. A key only
gates PRO generation with `craftpanel/pro`; the code PRO generates stays
unrestricted and keeps working forever without the package.

## The key format

```
CPRO1.<payload>.<signature>
```

- `CPRO1` is the format version.
- `<payload>` is base64url-encoded JSON: licensee, plan, seats, issue/expiry
  dates and optional feature list.
- `<signature>` is the base64url Ed25519 signature over `CPRO1.<payload>`.

Keys are long; paste them whole. Whitespace and line breaks are ignored.

## Activate

Either keep the key in the environment (best for CI and servers):

```dotenv
CRAFTPANEL_PRO_LICENSE_KEY=CPRO1.eyJ2IjoxLCJpZCI6...
```

or store it once in the application:

```bash
php artisan craft:license --key="CPRO1.eyJ2IjoxLCJpZCI6..."
```

The command verifies the signature **before** writing anything, then stores the
key in `storage/craftpanel/license.key` with `0600` permissions. The storage
directory is usually already ignored by git, so the key is not committed.

Read the key from a file instead:

```bash
php artisan craft:license --key-file=/secure/path/license.key
```

The environment variable always wins over the stored file.

## Check the status

```bash
php artisan craft:license
php artisan craft:license --json
```

The table shows state, licensee, plan, seats, expiry, remaining days, grace
days, key source, file path, enforcement and grace window.

`--json` is designed for CI:

```json
{
  "state": "valid",
  "usable": true,
  "licensee": "Acme Ltd",
  "plan": "agency",
  "seats": 5,
  "features": ["*"],
  "issued_at": "2026-11-16T00:00:00+00:00",
  "expires_at": "2027-11-16T23:59:59+00:00",
  "days_left": 365,
  "grace_days_left": null,
  "reason": null,
  "summary": "PRO license active — Acme Ltd (agency). 365 day(s) left (expires 2027-11-16).",
  "source": "file",
  "file": "/app/storage/craftpanel/license.key",
  "enforced": false,
  "grace_days": 14
}
```

Exit codes:

| Situation | Exit code |
|---|---|
| Active or in the grace window | `0` |
| Missing key while enforcement is off | `0` (warning only) |
| Missing key while enforcement is on | `1` |
| Invalid signature, malformed key, expired beyond grace | `1` |

Check a deployment:

```bash
php artisan craft:license --json | jq -e '.usable'
```

## Expiry and the 14-day offline grace window

Licenses have an `expires_at` date, or `null` for lifetime keys. A date-only
license is valid through the end of that day in UTC.

When the date passes, the license enters a **14-day offline grace window**:

| Time | State | Behaviour |
|---|---|---|
| Before `expires_at` | `valid` | Works normally |
| Up to 14 days after | `grace` | Works normally, prints a renewal warning |
| More than 14 days after | `expired` | Warning in soft mode, blocked in strict mode |
| Signature or payload wrong | `invalid` | Warning in soft mode, blocked in strict mode |

Grace is deliberately soft: renewals never interrupt a sprint, and a license
that expired mid-project can be renewed without touching generated code.

Change the window with `CRAFTPANEL_PRO_LICENSE_GRACE_DAYS` (default `14`).

## Enforcement modes

During the alpha, enforcement is **off** by default. A missing, expired or
invalid key prints a warning before `craft` commands but does not stop them.
This matches the project's
[licensing philosophy](pricing-licensing.md): commercial control comes from the
private distribution channel and support, not from locking developers out.

Strict mode is available for agencies or commercial builds that want it:

```dotenv
CRAFTPANEL_PRO_LICENSE_ENFORCE=true
```

In strict mode, `craft:validate` and `craft:generate` refuse to generate PRO
features when the license is missing, invalid or expired beyond grace. The API
stack is unaffected: it ignores `project.pro` entirely, so the same blueprint
still produces a clean JSON API.

When a key enters grace, every `craft:*` command (except `craft:license`)
prints one warning line. A missing key stays silent unless enforcement is on.

## Plans, seats and features

The key payload carries `plan`, `seats` and an optional `features` list:

| Plan | Meaning |
|---|---|
| `individual` | One developer seat, one production application |
| `agency` | Five seats, unlimited client applications |
| `enterprise` | Contractual seats and SLA |
| `trial` | Time-limited evaluation key |
| `development` | Internal/CraftPanel development key |

`features` is normally `["*"]` (all PRO features). A key may list a subset
(`["tenancy", "advanced_reports"]`) for a custom contract; the generator is
otherwise feature-complete for every plan. Seats are governed by the license
terms and the private Composer repository, not enforced by the local runtime.

## Remove a key

```bash
php artisan craft:license --remove
```

This deletes the stored file. If `CRAFTPANEL_PRO_LICENSE_KEY` is set, remove it
from the environment as well; it takes precedence over the file.

## CI and servers

- Store the key as a secret (`CRAFTPANEL_PRO_LICENSE_KEY`) in your CI provider.
- Do not bake keys into Docker images you distribute.
- Generated apps need no key at all — only runs of `craftpanel/pro` do.
- `php artisan craft:license --json` is a cheap health check in deployment
  pipelines.

## Issuing keys (maintainers)

The signing private key never belongs in the repository. Keep it in a password
manager or secret store and expose it only on the release machine as
`CRAFTPANEL_PRO_SIGNING_KEY` (base64 Ed25519 secret key).

Generate a keypair once:

```bash
php packages/pro/tools/generate-signing-key.php \
    --private=/secure/craftpanel/pro-signing.key \
    --public=/secure/craftpanel/pro-signing.pub
```

Publish the public key in `packages/pro/config/pro.php` (or through
`CRAFTPANEL_PRO_LICENSE_PUBLIC_KEY`). Issue a license:

```bash
php packages/pro/tools/issue-license.php \
    --licensee="Acme Ltd" --plan=agency --seats=5 --expires=2027-11-16
```

Options:

| Option | Meaning |
|---|---|
| `--licensee="Acme Ltd"` | Required; appears in status output |
| `--plan=individual\|agency\|enterprise\|trial\|development` | Default `individual` |
| `--expires=2027-11-16` / `lifetime` | Required; date-only is valid through that day (UTC) |
| `--seats=5` | Default `1` |
| `--features=tenancy,advanced_reports` | Default `*` |
| `--id=LIC-...` | Optional stable identifier |
| `--issued=2026-11-16` | Defaults to today (UTC) |
| `--key=/path/pro-signing.key` | Defaults to `CRAFTPANEL_PRO_SIGNING_KEY` |
| `--out=/path/license.key` | Also write the key to a `0600` file |

Both tools use only PHP's bundled Sodium extension; no dependencies.

Rotation: issue a new keypair, publish the new public key, and keep the old
public key available only if you need to accept old keys during a transition.
Rotating invalidates every previously issued key.

## Troubleshooting

| Message | Cause | Fix |
|---|---|---|
| `the signature does not match the payload` | Key was edited, truncated or issued for another product | Re-copy the whole key |
| `the payload has an unknown 'plan'` | Payload changed or a typo during issuance | Re-issue the key |
| `no signing public key is configured` | `craft.pro.license.public_key` is empty/invalid | Restore the bundled public key or set the env var |
| `Grace period, N day(s) left` | License expired recently | Renew; generation still works |
| `grace period has ended` | More than 14 days after expiry | Renew and re-activate |
| Key ignored after activation | `CRAFTPANEL_PRO_LICENSE_KEY` is set | Update or unset the environment variable |
| `could not create the license directory` | Permissions on `storage/` | Fix ownership/permissions, or set `CRAFTPANEL_PRO_LICENSE_FILE` |

## Configuration reference

| Env var | Config key | Default |
|---|---|---|
| `CRAFTPANEL_PRO_LICENSE_KEY` | `craft.pro.license.key` | `null` |
| `CRAFTPANEL_PRO_LICENSE_FILE` | `craft.pro.license.path` | `storage/craftpanel/license.key` |
| `CRAFTPANEL_PRO_LICENSE_PUBLIC_KEY` | `craft.pro.license.public_key` | bundled public key |
| `CRAFTPANEL_PRO_LICENSE_GRACE_DAYS` | `craft.pro.license.grace_days` | `14` |
| `CRAFTPANEL_PRO_LICENSE_ENFORCE` | `craft.pro.license.enforce` | `false` (alpha) |

See also [pricing and licensing](pricing-licensing.md) for the commercial terms.
