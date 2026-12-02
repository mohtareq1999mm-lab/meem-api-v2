# Email OTP login uses spatie/laravel-one-time-passwords

The owner approved `spatie/laravel-one-time-passwords` on 2026-12-02 (7:52 PM relay) after asking what the package actually does at runtime. Recorded by the agent from the owner's relayed answer.

Runtime evidence from the legacy source (read 2026-12-02): both OTP systems are live, split by channel.

- Email OTP login is powered by this package. `UserController::sendUserOtp` (`UserController.php:573-576`) calls `$user->createOneTimePassword()` and notifies with `config('one-time-passwords.notification')`; `verifyLoginOtp` (`UserController.php:612`) verifies through `$user->verifyOneTimePassword()`, which delegates to the package's `consumeOneTimePassword()` (`User.php:358-362`). Both routes are active (`Rest/Routes.php:104-106`).
- Phone OTP is Twilio Verify end to end (ADR 0005) through the Marvel OTP gateway (`sendOtpCode` at `UserController.php:1192-1231`, `verifyOtp` at 1167-1188) and does not touch this package.

Installed version: 1.1.2 (legacy requires ^1.0). Ported with it:

- `config/one-time-passwords.php` (namespace swap only: the notification class becomes `App\Notifications\OneTimePasswordNotification`). Legacy values kept: 2-minute expiry, one active OTP per user, same-origin enforcement, 6-digit numeric generator, rate limit 5 attempts per 60 seconds.
- `App\Notifications\OneTimePasswordNotification` (legacy `Marvel\Notifications\OneTimePasswordNotification`, namespace swap only): queued on `queue.queues.high`, backoff `[300, 900, 1800, 3600]`, markdown view `emails.one-time-passwords` ported byte-identical.
- The `one_time_passwords` table migration, ported line for line from legacy `database/migrations/2026_06_01_065407_create_one_time_passwords_table.php` into the Auth module.

Consequences:

- The `HasOneTimePasswords` trait lands on the User model with the User model ticket; nothing else consumes the package.
- `verifyOneTimePassword()` on the User model keeps the legacy boolean wrapper so the controller stays line-for-line.
