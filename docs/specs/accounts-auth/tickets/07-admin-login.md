# T7: Auth: admin login (issue #12)

Status: implemented.

## What
`POST /api/v1/admin-login` (legacy `Rest/Routes.php` line 76, inside the `throttle:login` + `lang` group),
plus the legacy admin-login side effects: the `AdminLoggedIn` event, its listener and its notification.
Route count after this ticket: 33 of 45.

## Legacy sources read

| Legacy | Lines | New file |
|---|---|---|
| `Http/Controllers/UserController.php` | 524-553 (`adminToken`) | `Modules/Auth/app/Http/Controllers/AuthController.php` |
| `Rest/Routes.php` | 76 | `Modules/Auth/routes/api.php` |
| `app/Events/AdminLoggedIn.php` | 1-end | `app/Events/AdminLoggedIn.php` |
| `app/Listeners/SendAdminLoginNotification.php` | 1-end | `app/Listeners/SendAdminLoginNotification.php` |
| `app/Notifications/AdminLoggedInNotification.php` | 1-end | `app/Notifications/AdminLoggedInNotification.php` |
| `app/Providers/EventServiceProvider.php` | 132-134 (registration) | none: Laravel event discovery finds `app/Listeners` |
| `resources/lang/{en,ar}/notifications.php` | 135-138 | `lang/{en,ar}/notifications.php` |
| `database/migrations/2026_07_05_080106_create_notifications_table.php` | 1-end | `database/migrations/2026_12_03_000000_create_notifications_table.php` |

## Deviations
- S30: the method lives in `Modules\Auth\Http\Controllers\AuthController` (ADR 0018), name unchanged.
- S31: delivery infrastructure is stubbed, not dropped (ADR 0030, owner's option أ): the `fcm` channel is bound
  to `App\Notifications\Channels\NullFcmChannel`, and `config/broadcasting.php` runs the `pusher` connection on
  the `log` driver because `AdminLoggedIn::broadcastConnections()` forces `pusher` and there is no Pusher account
  yet. The database notification is real.
- S32: the listener is not registered explicitly. Laravel's event discovery covers `app/Listeners`, so
  `SendAdminLoginNotification::handle(AdminLoggedIn $event)` is found automatically.

## Legacy quirks pinned by tests
- Admin login returns **404** with three different messages: `Invalid credentials` for a wrong password or an
  inactive account, `User not found` for a customer email (the query does not filter on type; the type check
  happens after the password check), and `User not verified` for an admin without a verified email.
- The admin token expires after **one week** (`addWeek()`, customers get 14 weekdays), and the payload carries
  `token`, `permissions`, `email_verified`, `role` and `expires_at`.
- `AdminLoggedIn` is dispatched with the request IP and user agent, forces the `pusher` connection, broadcasts on
  the private channel `admin.notifications` as `admin.logged.in`, and its payload carries id, name, email, type
  and `login_time`.
- The listener notifies **every active admin, including the one who just logged in**; inactive admins and
  customers get nothing. The notification is queued on the `medium` queue.
- The notification payload keeps the bilingual title and body from `notifications.admin.login.*`, with
  `resource_type: admin`, `action_url: /admin/admins` and the login IP and user agent.

## Tests
`tests/Feature/Auth/AdminLoginTest.php` (feature, validation, database, integration): successful login with the
event asserted, token expiry, the four rejection paths, payload validation, the real listener writing database
notifications to every active admin (no fakes, so the `fcm` no-op and the `log` broadcaster are exercised), the
faked notification targets, and the event's broadcast contract.

Line-by-line check: `adminToken` copied from legacy and compared after Pint; the event, listener and notification
are copies with only namespace and style differences.

User model parity checklist: no change in this ticket.
