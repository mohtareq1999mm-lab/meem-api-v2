# T9: Auth: OTP login and update contact (issue #14)

Status: implemented.

## What
Three legacy routes under `/api/v1`, in the `Auth` module (ADR 0018):

| Method | URL | Legacy route line | Middleware |
|---|---|---|---|
| POST | `/api/v1/send-otp-code` | 105 | `throttle.failclosed:otp` + `lang` |
| POST | `/api/v1/otp-login` | 106 | `throttle.failclosed:otp` + `lang` |
| POST | `/api/v1/update-contact` | 113 | `auth:sanctum` + `throttle:sensitive` + `lang` |

Route count after this ticket: 41 of 45.

## Legacy sources read

| Legacy | Lines | New file |
|---|---|---|
| `Http/Controllers/UserController.php` | 554-590 (`sendUserOtp`) | `Modules/Auth/app/Http/Controllers/AuthController.php` |
| `Http/Controllers/UserController.php` | 591-637 (`verifyLoginOtp`) | same |
| `Http/Controllers/UserController.php` | 1146-1165 (`isMasterOtpAccepted`) | same |
| `Http/Controllers/UserController.php` | 1167-1190 (`verifyOtp`) | same |
| `Http/Controllers/UserController.php` | 1196-1232 (`sendOtpCode`) | same |
| `Http/Controllers/UserController.php` | 1253-1301 (`otpLogin`) | same |
| `Http/Controllers/UserController.php` | 1304-1331 (`updateContact`) | same |
| `Traits/SmsTrait.php` | 122-128 (`getOtpGateway`) | same (one-line wrapper) |
| `Http/Requests/UpdateContactRequest.php` | 1-60 | `Modules/Auth/app/Http/Requests/UpdateContactRequest.php` |
| `Otp/OtpInterface.php`, `Otp/Result.php`, `Otp/StaticBypass.php`, `Otp/FailingGateway.php` | 1-end | `app/Otp/*` |
| `Otp/Gateways/{Local,Twilio,Messagebird}Gateway.php` | 1-end | `app/Otp/Gateways/*` |
| `app/Providers/AppServiceProvider.php` | 77-106 | `app/Providers/AppServiceProvider.php` |
| `config/auth.php` | 113-133 | `config/auth.php` |
| `packages/marvel/config/services.php` | 45-56 | `config/services.php` |
| `Database/Models/Profile.php` | 1-27 | `Modules/Users/app/Models/Profile.php` |
| `database/migrations/2020_06_02_051901_create_marvel_tables.php` | 406-415 (`user_profiles`) | `Modules/Users/database/migrations/2026_12_03_120000_create_user_profiles_table.php` |
| `Database/Models/User.php` | 184-187 (`profile()`) | `Modules/Users/app/Models/User.php` |
| `Rest/Routes.php` | 104-106, 113 | `Modules/Auth/routes/api.php` |

## Deviations
- S42: the OTP stack lives under `App\Otp` (legacy `Marvel\Otp`); class names and bodies unchanged (ADR 0032).
- S43: `getOtpGateway()` is a one-line wrapper on the controller instead of the whole legacy `SmsTrait`, which
  carries order/SMS-event code that belongs to other modules.
- S44: legacy `sendOtpCode` catches `GuestCheckoutConflictException | MarvelException`; v2 has no guest module, so
  only `MarvelException` and `Throwable` are caught. Behavior for the OTP paths is identical.
- S45: the MessageBird SDK is not installed, matching legacy (no legacy composer.json requires it); the class is
  ported as-is and PHPStan ignores its unknown classes with that reason recorded in `phpstan.neon`.
- S46: `EMPTY_MOBILE_NUMBER` was missing from `app/Support/constants.php`; added with the legacy key
  `ERROR.EMPTY_MOBILE_NUMBER` (already present in both language files).
- S47: the legacy `user_profiles` table and `Profile` model are ported into the Users module because
  `update-contact` writes `profile.contact`. The `notifications` cast on the legacy model is kept as-is even
  though the table has no such column (legacy has the same mismatch).
- S48: the Twilio and MessageBird credential keys come from the legacy package config file; v2 has one
  `config/services.php`, so they are added there.

## Legacy quirks pinned by tests
- `send-otp-code` answers `OTP sent successfully` with 200 for a known **and** an unknown phone/email (SEC-001
  anti-enumeration); nothing is created for an unknown account and `data` is null.
- The email path creates a spatie one-time password and sends the configured notification; a send failure answers
  **201** `ACCOUNT_CREATED_BUT_OTP_FAILED` with `otp_status: false` and `requires_resend: true`.
- The phone path returns the gateway id in `data.otp_id` (the local gateway returns `local-verification-id`).
- `otp-login` with an email goes through `verifyLoginOtp` (404 `USER_NOT_FOUND` for an unknown or ineligible
  account, 400 `INVALID_OTP` for a wrong code, and the email is marked verified on success).
- `otp-login` with a phone answers 404 **`REQUIRED_INFO_MISSING`** (not `USER_NOT_FOUND`) for an unknown account,
  and 400 `OTP_VERIFICATION_FAILED` for a wrong code.
- The OTP routes use the **fail-closed** limiter (3 per minute per IP), so the 4th call in a minute is 429 even
  with global rate limiting disabled; the per-identity lockout (`otp_phone`, `otp_email`, 5 failures / 15 minutes)
  sits behind it and answers the same 429 envelope.
- `update-contact` ignores a client-supplied `user_id` (SEC-002 self-only) and answers the **untranslated** key
  `MESSAGE.CONTACT_UPDATE_SUCCESSFUL` on success, because it returns a plain array rather than going through the
  ApiResponse translator. A wrong code answers 400 `CONTACT_UPDATE_FAILED`.
- The static bypass (`StaticBypass`) is hard-blocked in production and gated on `auth.local_otp_enabled`; the
  local gateway accepts only `auth.local_otp_code` and is inert in production.
- With the committed default gateway (`twilio`) and no credentials, the container falls back to the local gateway
  outside production, exactly as legacy does.

## Tests
`tests/Feature/Auth/OtpLoginTest.php` (15 tests): phone and email send, anti-enumeration, notification send,
validation, phone login success and wrong code, unknown phone, fail-closed throttling, per-identity lockout, email
login with verification stamp, unknown email, update-contact success, wrong code, 401 and validation.

Line-by-line check: every ported method and class was copied from legacy and compared after Pint; only namespaces,
the `getOtpGateway` wrapper, the exception catch list and the added constants/config differ.
