# T8: Auth: password reset and change password (issue #13)

Status: implemented.

## What
Four legacy auth routes under `/api/v1`, in the `Auth` module (ADR 0018):

| Method | URL | Legacy route line | Middleware |
|---|---|---|---|
| POST | `/api/v1/forget-password` | 93 | `throttle:sensitive` + `lang` |
| POST | `/api/v1/verify-forget-password-token` | 94 | `throttle:sensitive` + `lang` |
| POST | `/api/v1/reset-password` | 95 | `throttle:sensitive` + `lang` |
| POST | `/api/v1/change-password` | 110 | `auth:sanctum` + `throttle:sensitive` + `lang` |

Route count after this ticket: 36 of 45.

## Legacy sources read

| Legacy | Lines | New file |
|---|---|---|
| `Http/Controllers/UserController.php` | 809-833 (`forgetPassword`) | `Modules/Auth/app/Http/Controllers/AuthController.php` |
| `Http/Controllers/UserController.php` | 834-855 (`verifyForgetPasswordToken`) | same |
| `Http/Controllers/UserController.php` | 857-878 (`checkResetToken`) | same |
| `Http/Controllers/UserController.php` | 881-937 (`resetPassword`) | same |
| `Http/Controllers/UserController.php` | 942-965 (`changePassword`) | same |
| `Http/Controllers/UserController.php` | 1105-1140 (auth-verify lockout helpers) | same |
| `Http/Requests/ChangePasswordRequest.php` | 1-50 | `Modules/Auth/app/Http/Requests/ChangePasswordRequest.php` |
| `Database/Repositories/UserRepository.php` | 102-110 (`sendResetEmail`) | `Modules/Users/app/Repositories/UserRepository.php` |
| `app/Jobs/SendPasswordResetEmailJob.php` | 1-60 | `app/Jobs/SendPasswordResetEmailJob.php` |
| `packages/marvel/src/Mail/ForgetPassword.php` | 1-38 | `app/Mail/ForgetPassword.php` |
| `resources/views/emails/forget-password.blade.php` | 1-9 | `resources/views/emails/forget-password.blade.php` |
| `database/migrations/2014_10_12_100000_create_password_resets_table.php` | 1-36 | `Modules/Auth/database/migrations/2014_10_12_100000_create_password_resets_table.php` |
| `resources/lang/ar.json` | 26-28 | `lang/ar.json` |
| `Rest/Routes.php` | 92-95, 110 | `Modules/Auth/routes/api.php` |

## Deviations
- S33: the five methods and the lockout helpers live in `Modules\Auth\Http\Controllers\AuthController`
  (ADR 0018), names unchanged, bodies copied line for line.
- S34: `App\Mail\ForgetPassword` replaces `Marvel\Mail\ForgetPassword`; namespace only (ADR 0031).
- S35: `UserRepository::sendResetEmail` dispatches the job with `(string)` token casts. Legacy passes the int and
  relies on PHP coercion into the job's `string $token`; the cast keeps PHPStan level 5 quiet without changing
  behavior.
- S36: `password_resets` is created in the Auth module's migrations, and the framework's `password_reset_tokens`
  table is never created (ADR 0031). `config/auth.php` keeps `passwords.users.expire` = 60, which
  `checkResetToken` reads.
- S37: Pint normalization only in the copied bodies (`! $x` spacing, chained-call indentation). Logic unchanged.

## Legacy quirks pinned by tests
- `forget-password` answers `Check your inbox for password reset email` with **200 for every email**, known or not,
  so the endpoint cannot be used to enumerate accounts.
- `forget-password` has **no validation**: a malformed email still gets the same 200 generic answer.
- Asking twice replaces the stored token (`updateOrInsert` per email); only one row per email exists.
- The token is 6 digits, stored hashed, and is delivered by a queued job on the `medium` queue.
- The token expires after `auth.passwords.users.expire` minutes (60), measured from `created_at`.
- Verification and reset are locked per email after **5 failed attempts** for **15 minutes** (cache), answered with
  the legacy 429 envelope. The lockout outranks a correct token. `pwd_verify` and `pwd_reset` are separate keys.
- `reset-password` requires `password` + `password_confirmation`, min 8, max 50 (stricter than change-password's 6).
- A successful reset deletes the user's tokens and the `password_resets` row; a wrong token leaves both alone.
- `change-password` uses the legacy camelCase body (`oldPassword`, `newPassword`, `newPassword_confirmation`),
  rejects a new password equal to the old one, and answers `Old password is incorrect` with **400**.
- Both success paths answer `Password reset successfully` with 200 (legacy reuses `PASSWORD_RESET_SUCCESSFUL`).
- `change-password` is behind `auth:sanctum`, so an unauthenticated call is 401 before any password check.

## Tests
`tests/Feature/Auth/PasswordResetTest.php` (21 tests): generic answers for unknown and malformed emails, hashed
6-digit token + queued job, token replacement, mailable send and render, valid / wrong / missing / expired token,
per-email lockout on verify and on reset, reset success (password, tokens, row), reset validation, change-password
success, wrong old password, 401, and the two validation rules.

Line-by-line check: the five controller methods, `checkResetToken`, the lockout helpers, the job, the mailable, the
migration and the blade were copied from legacy and compared after Pint; only namespaces, the `(string)` casts and
style differ.
