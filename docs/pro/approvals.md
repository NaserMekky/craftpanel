# Approval Workflows

A lightweight review queue for modules that need sign-off before a record is
considered published. Approvals are stored beside the records in
`craft_approvals`; module tables are not altered.

## Enable

```yaml
project:
  pro:
    approvals: [Project]
```

```bash
php artisan craft:generate
php artisan migrate
```

## What is generated

| File | Purpose |
|---|---|
| `database/migrations/*_create_craft_approvals_table.php` | Polymorphic approvals table |
| `app/Models/CraftApproval.php` | Status scopes, `submit()`, `approve()`, `reject()` |
| `app/Http/Controllers/CraftApprovalController.php` | Queue, submit, approve, reject |
| `resources/views/craft/approvals/index.blade.php` | Workflow screen |
| `routes/craft/pro-approvals.php` | `craft.pro.approvals.*` routes |
| `tests/Feature/Craft/ApprovalWorkflowTest.php` | Generated Pest coverage |

## Lifecycle

```
draft (no row) ──submit──▶ pending ──approve──▶ approved
                              └─────reject───▶ rejected
rejected / approved ──submit──▶ pending   (resubmission resets the review)
```

Each record has one row per submit action (`approvable_type` +
`approvable_id`), with `submitted_by`, `reviewed_by`, `notes`, `submitted_at`
and `reviewed_at`. The latest row is the current state:

```php
use App\Models\CraftApproval;

CraftApproval::submit($project, auth()->id(), 'Ready for review');
CraftApproval::forRecord($project)?->status;     // pending
CraftApproval::query()->pending()->count();

$approval->approve(auth()->id(), 'Approved');
$approval->reject(auth()->id(), 'Missing budget');
$approval->statusLabel();                        // translated label
```

The model exposes `pending()` / `approved()` scopes and
`submittedBy` / `reviewedBy` relations. Add your own helpers in the
`@craft:custom` block.

## Routes and permissions

| Method | URI | Name | Permission |
|---|---|---|---|
| GET | `/craft/approvals` | `craft.pro.approvals.index` | module `*.update` |
| POST | `/craft/approvals/submit/{module}/{record}` | `craft.pro.approvals.submit` | module `*.update` |
| POST | `/craft/approvals/{approval}/approve` | `craft.pro.approvals.approve` | module `*.update` |
| POST | `/craft/approvals/{approval}/reject` | `craft.pro.approvals.reject` | module `*.update` |

The original record permissions are reused; there is no separate
`approvals.manage` permission. A user who can update the module can submit and
review. Approve/reject validate that the approval belongs to a module the user
is allowed to review.

## Approving in the module screen

The approval queue shows the latest records for each enabled module so a
reviewer can submit them without leaving the page. To add a status badge to the
module's own list/detail screen, extend the generated module view inside its
`@craft:custom` block:

```blade
@php($approval = \App\Models\CraftApproval::forRecord($project))
<span class="craft-badge">{{ $approval?->statusLabel() ?? __('craft/pro.draft') }}</span>
```

Blocking edits until approval is an application policy decision, not something
the generator enforces. Add it to the module policy or a model observer.

## Tests

```bash
php artisan test --filter=ApprovalWorkflowTest
```

The generated test covers submitting, approving, rejecting and guest access.
