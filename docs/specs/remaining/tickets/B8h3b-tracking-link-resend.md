# B8h3b — Session-bound tracking-link re-delivery

Part of #134 (B8 orders, cart, refunds, invoices, shipments), sub-ticket of the B8h split (#165).
Continues B8h3a (guest order reads and public tracking).

The recovery path for a guest whose tracking SMS or email never arrived: the owning browser asks the API to
re-deliver the link. The server rotates the tracking credential (so an old link dies) and hands delivery to the
existing notifier; the raw token travels only through SMS/email, never in the response, storage or logs.

## Legacy surface (verbatim)

| Route | Legacy | Controller |
| --- | --- | --- |
| `POST /api/v1/guest/orders/{orderId}/resend-tracking-link` (`whereNumber`) | `routes/api.php` 256-259 (`GuestSurface::ORDER_RESEND`) | `Api\General\Guest\GuestOrderController::resendTrackingLink` |

`ORDER_RESEND` mounts `guest.session` + `guest.csrf` + `guest_resend` + `guest.cookie_refresh`-free write stack,
so a token-only caller can never reach this service: the credential must be a verified session.

Read in full at port time: `app/Services/Guest/GuestTrackingLinkResendService.php` (76),
`GuestTrackingLinkNotifier.php` (153), `app/Services/Notifications/SMSService.php` (112),
`app/Http/Controllers/Api/General/Guest/GuestOrderController.php::resendTrackingLink` (113 total),
`config/guest_checkout.php` (`tracking_link.*`), `config/services.php` (`twilio.*`).

## Ported

- `app/Services/Notifications/SMSService.php` — verbatim: simulated delivery when disabled or when the Twilio SDK
  is absent, real Twilio send otherwise, recipient masking in every log line, and a rethrow that carries no
  provider text.
- `app/Services/Guest/GuestTrackingLinkNotifier.php` — verbatim: `notifyAfterResponse()` schedules on the
  terminating callback, only the tracking token is ever placed in a link, the cancellation token never is, an
  https-only base URL is enforced in production, and every channel failure is isolated and logged without the
  token or the recipient.
- `app/Services/Guest/GuestTrackingLinkResendService.php` — verbatim: ownership re-asserted in the service,
  409 when admin-revoked tracking must not be resurrected, fresh token via `GuestOrderTokenService`, delivery
  delegated to the notifier.
- `Modules/Order/app/Http/Controllers/Guest/GuestOrderController.php`: `resendTrackingLink()` restored verbatim.
- `Modules/Order/routes/api.php`: the resend route with its single `GuestSurface` case.
- `config/services.php`: the legacy `services.twilio.sid` / `token` / `enabled` keys the SMS service reads, kept
  alongside the keys v2 already had.
- `tests/Feature/Order/GuestTrackingResendTest.php` — 4 tests, 15 assertions.

## Deviations (numbered)

1. **Namespaces.** `Marvel\Database\Models\Order` → `Modules\Order\Models\Order`; the controller stays in
   `Modules\Order\Http\Controllers\Guest`.
2. **Twilio config keys.** v2's `services.twilio` block used `account_sid` / `auth_token` / `verification_sid` /
   `from`; the ported SMS service reads legacy `sid` / `token` / `enabled`, so those three keys are added (no key
   removed). SMS stays disabled unless `TWILIO_ENABLED` is explicitly on.
3. **No secrets handled.** The service reads configuration only; no credential value is read, written or logged
   by this ticket.
4. **Cancellation still out of scope.** The possession-proof OTP and the cancel endpoint remain unported: their
   policy gate needs `PaymentAttemptLifecycleService::hasUnresolvedAttempt()`, which is payment-domain work and
   the owner's payment stop point.

## Behaviour pinned by the tests

- Re-delivery rotates the credential: the stored hash is a new token, the raw value never appears in the
  response, and the previously issued link stops working.
- Another guest gets 404 `order_not_found`, and so does a claimed order (non-null `user_id`).
- An admin-revoked link is 409 `tracking_revoked` and the stored hash is left untouched.
- No verified session is 401 `session_required`.

## Verification

- `pest tests/Feature/Order/GuestTrackingResendTest.php` — 4 passed, 15 assertions.
- `phpstan analyse` (whole app, level 5) and `pint --test`: clean.
