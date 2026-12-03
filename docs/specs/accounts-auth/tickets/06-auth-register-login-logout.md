# T6: Auth: register, customer login, logout (issue #11)

Status: implemented.

## What
Three legacy auth routes under `/api/v1`, in the `Auth` module (ADR 0018):

| Method | URL | Legacy route line | Middleware |
|---|---|---|---|
| POST | `/api/v1/register` | 74 | `throttle:login` + `lang` |
| POST | `/api/v1/token` | 75 | `throttle:login` + `lang` |
| POST | `/api/v1/logout` | 83 | `auth:sanctum` + `lang` |

Route count after this ticket: 32 of 45.

## Legacy sources read

| Legacy | Lines | New file |
|---|---|---|
| `Http/Controllers/UserController.php` | 490-523 (`token`) | `Modules/Auth/app/Http/Controllers/AuthController.php` |
| `Http/Controllers/UserController.php` | 637-650 (`logout`) | same |
| `Http/Controllers/UserController.php` | 685-740 (`register`) | same |
| `Http/Requests/UserAuthEmailAndPasswordRequest.php` | 1-end | `Modules/Auth/app/Http/Requests/UserAuthEmailAndPasswordRequest.php` |
| `Http/Requests/UserCreateRequest.php` | 1-end | `Modules/Auth/app/Http/Requests/UserCreateRequest.php` |
| `app/Services/Customer/PostAuthenticationService.php` | 46-51 (eligibility), 60-93 (after auth) | `Modules/Auth/app/Contracts/PostAuthentication.php`, `Modules/Auth/app/Services/NullPostAuthentication.php` |
| `Rest/Routes.php` | 73-75, 83 | `Modules/Auth/routes/api.php` |

## Deviations
- S27: the methods live in `Modules\Auth\Http\Controllers\AuthController` instead of the legacy `UserController`,
  because ADR 0018 gives login flows, tokens and OTP to the Auth module. Method names (`token`, `logout`,
  `register`) are unchanged, and the bodies are copied line for line.
- S28: `app(PostAuthentication::class)` replaces `app(\App\Services\Customer\PostAuthenticationService::class)`
  (ADR 0029). The default binding ports `isEligibleCustomer()` exactly and returns null from
  `afterAuthentication()`, so no `guest_cart_merge` key appears, which is also what legacy does when there is no
  guest cart.
- S29: the two FormRequests move to `Modules\Auth\Http\Requests` with the same rules, including
  `email:rfc,dns`.

## Post-authentication parity checklist (owner decision, option أ)
| Legacy call site | Ticket | v2 status |
|---|---|---|
| `UserController:499` eligibility in `token` | T6 | ported (contract) |
| `UserController:515` `afterAuthentication` in `token` | T6 | ported (no-op returns null) |
| `UserController:607`, `622` OTP verify login | T9 | open |
| `UserController:1051`, `1069` OTP login | T9 | open |
| `UserController:1269`, `1286` social callback | T10 | open |
| `SocialController:115`, `191`, `209` social redirect/exchange | T10 | open |
| currency adoption (`UserCurrencyPreferenceService`) | Currency module | open (bound in the real implementation) |
| guest cart merge (`GuestCartMergeService`) | Cart module | open (bound in the real implementation) |

## Legacy quirks pinned by tests
- `token` returns **404** `Invalid credentials` for a wrong password, an inactive account, and an admin email.
  The query filters `type = user` and `is_active = true`, so an admin never authenticates through this route.
- `token` issues a Sanctum token named `auth_token` that expires after **14 weekdays** (`addWeekdays(14)`), and
  the response carries `token`, `email_verified`, `permissions`, `role` and `expires_at`.
- Login works with an email or a phone number (`required_without` on both fields), and neither is required when
  the other is present.
- `logout` deletes only the current access token; other tokens of the same user keep working. The route is
  behind `auth:sanctum`, so the legacy `USER_NOT_FOUND` branch is unreachable, exactly as in legacy.
- `register` does **not** authenticate: no token is issued (legacy comment on lines 720-723).
- `register` with an email sends the one-time password and returns `otp_status: true` with 200. If sending
  throws, it returns **201** `ACCOUNT_CREATED_BUT_OTP_FAILED` with `requires_resend: true`, `email`,
  `phone_number` and `otp_status: false`; the account stays created.
- `register` without an email skips the OTP entirely and returns 200.
- `register` requires `policy` to be `1` or `true`, and a password with `confirmed`.
- `email:rfc,dns` means registration with an email needs a resolvable MX record. `example.com` publishes a null
  MX (RFC 7505) and is rejected, so the tests use a domain with a real MX. Production behavior is legacy's.

## Tests
`tests/Feature/Auth/AuthRoutesTest.php` (feature, validation, database): login by email and by phone, token
expiry, wrong password / inactive / admin, login validation, 401 on logout without a token, current-token-only
deletion, registration with and without an email, OTP send and OTP failure, and registration validation.

Line-by-line check: `token`, `logout` and `register` were copied from legacy and compared after Pint; only
namespaces, the `PostAuthentication` call and style differ.

User model parity checklist: no change in this ticket.
