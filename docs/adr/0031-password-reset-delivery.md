# 0031: Password reset delivery (legacy email-token flow)

Date: 2026-12-03. Status: accepted (parity port; supersedes nothing).

Context: ADR 0011 (spec phase) decided a reset by SMS OTP to the verified phone, with email as an option.
The owner's parity direction keeps legacy behavior and defers every grill decision that changes it
(`docs/specs/accounts-auth/parity.md`, row 0011: DEFERRED). Legacy has a live email-token reset flow, so this
ticket ports that flow as-is and leaves ADR 0011 for Phase 2.

Decision:
- The legacy `password_resets` table is created as-is (`email` indexed, `token`, nullable `created_at`). The
  framework password broker is not used, so Laravel's default `password_reset_tokens` table is never created;
  `config/auth.php` keeps `passwords.users` only for `expire` (60 minutes), which `checkResetToken` reads.
- The reset token is a 6-digit number (`random_int(100000, 999999)`), stored with `Hash::make` and replaced on
  every request (`updateOrInsert` per email).
- Delivery is queued: `App\Jobs\SendPasswordResetEmailJob` (queue `medium`, 3 tries, backoff 30/120/300s,
  request locale captured at dispatch) sends `App\Mail\ForgetPassword`, a markdown mailable on
  `resources/views/emails/forget-password.blade.php`. Legacy namespaces change only (`Marvel\Mail` -> `App\Mail`);
  the legacy job already lived in `app/Jobs`.
- Verification is lockout-protected per identity, not per IP: 5 failed attempts per email per kind
  (`pwd_verify`, `pwd_reset`) in a 15-minute cache window, answered with the legacy 429 envelope
  (`status`, `success`, `message`, `data`). The IP-based `throttle:sensitive` middleware stays on the routes.
- A successful reset and a successful change-password both revoke every token of the user (`tokens()->delete()`),
  so a stolen session does not survive a password change.
- `lang/ar.json` is added for the three strings the reset email renders; English falls back to the keys, which is
  what legacy does (legacy ships `resources/lang/ar.json` and no `en.json`).

Alternatives rejected: implementing ADR 0011 now (deferred by the parity decision); sending the mail inline in the
request (legacy queues it, and a slow transport must not block or fail the endpoint); reusing the framework
password broker (would change the table, the token format and the response shape).
