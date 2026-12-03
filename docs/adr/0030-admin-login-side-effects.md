# 0030: Admin login keeps the legacy event, listener and notification, with stubbed delivery

Date: 2026-12-03. Decided for ticket T7 (option أ, relayed through main). The owner delegated the T7/T9/T10
package and structure choices on 2026-12-03 ("always look at the original project's files and choose the best"),
so the legacy files are the deciding source and this ADR records what they show.

Decision: `POST /api/v1/admin-login` ports the legacy side effects exactly: `App\Events\AdminLoggedIn` is
dispatched with the admin, the client IP and the user agent, `App\Listeners\SendAdminLoginNotification` sends
`App\Notifications\AdminLoggedInNotification` to every active admin, and the notification keeps legacy's channels
`['database', 'fcm', 'broadcast']`.

Three pieces of delivery infrastructure do not exist in v2 yet, so they are stubbed rather than dropped:
- **`notifications` table** — added by `database/migrations/2026_12_03_000000_create_notifications_table.php`
  (the standard Laravel table). The in-app notification is real and stored.
- **`fcm` channel** — `App\Notifications\Channels\NullFcmChannel` bound to the channel name in
  `AppServiceProvider::boot()`. Push delivery does nothing until the Notifications module registers its own
  driver under the same name.
- **`pusher` broadcast connection** — `config/broadcasting.php` defines the `pusher` connection on Laravel's
  `log` driver, because `AdminLoggedIn::broadcastConnections()` forces `pusher` (legacy parity) and there is no
  Pusher account yet. Real-time delivery arrives with the Pusher credentials.

Why: parity. Legacy admin login notifies admins in-app on every login, and the admin panel reads those
notifications. Dropping the listener would silently remove behavior the client already relies on. Stubbing only
the delivery that needs missing infrastructure keeps everything observable today.

Consequences:
- Admin login runs the real listener; each active admin gets a database notification with the legacy payload
  (titles and bodies in English and Arabic from `lang/{en,ar}/notifications.php`).
- FCM pushes and Pusher broadcasts are no-ops until their infrastructure lands. A test asserts the database
  notification is written with no fakes, so the stubs cannot silently swallow a broken channel.
- The `notifications` table and the `fcm` channel driver move to the Notifications module when it is built; the
  migration and the binding are the only two places to change.

Alternative rejected: put the event dispatch behind a contract with a no-op default (option ب, the T6 seam). That
is the right shape when the work belongs to another module, but here the notification is admin-login behavior
itself, and the client would lose it.
Alternative rejected: controller and route only (option ج). That removes a working legacy feature.
