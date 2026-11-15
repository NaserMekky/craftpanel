# Notification Center

An in-panel inbox for the people who use the generated admin. PRO writes the
table, model, controller, Blade view, routes and a feature test; there is no
email, broadcast or queue integration to configure.

## Enable

```yaml
project:
  pro:
    notifications: true
```

```bash
php artisan craft:generate
php artisan migrate
```

## What is generated

| File | Purpose |
|---|---|
| `database/migrations/*_create_craft_notifications_table.php` | `user_id`, `title`, `body`, `url`, `read_at`, timestamps |
| `app/Models/CraftNotification.php` | Model, `unread()` scope, `markAsRead()`, `notify()` helper |
| `app/Http/Controllers/CraftNotificationController.php` | Inbox, mark one read, mark all read |
| `resources/views/craft/notifications/index.blade.php` | Paginated list with unread count |
| `routes/craft/pro-notifications.php` | `craft.notifications.*` routes |
| `tests/Feature/Craft/NotificationCenterTest.php` | Generated Pest coverage |

The navigation partial gets a **Notifications** link through
`@includeIf('craft.pro-navigation')`, so the free navigation stays unchanged.

## Sending a notification

```php
use App\Models\CraftNotification;

CraftNotification::notify(
    userId: $user->id,
    title: __('Your export is ready'),
    body: 'projects-2026-11-15.csv',
    url: route('craft.projects.index'),
);
```

`url` is optional. Clicking a notification marks it read and redirects to that
URL, or back to the inbox when it is empty.

Useful model helpers:

```php
CraftNotification::query()->where('user_id', $user->id)->unread()->count();

$notification->isRead();
$notification->markAsRead();
```

## Routes and access

| Method | URI | Name |
|---|---|---|
| GET | `/craft/notifications` | `craft.notifications.index` |
| POST | `/craft/notifications/read-all` | `craft.notifications.read-all` |
| POST | `/craft/notifications/{notification}/read` | `craft.notifications.read` |

All routes require authentication. The controller only lists the signed-in
user's rows and refuses to mark somebody else's notification as read.

## Regeneration and ownership

The model, controller and view are **hybrid** files: add helpers, columns or
markup inside the `@craft:custom` / `// @craft:custom` blocks and they survive
regeneration. The migration is generated; edit it only if you also add a new
migration for existing installs. Removing `notifications` from `craft.yaml` and
regenerating removes the generated files using the normal safe-regeneration
rules.

## Tests

The generated test covers the per-user inbox, marking one notification as read,
read-all and guest access. Run it with the rest of the panel:

```bash
php artisan test --filter=NotificationCenterTest
```
