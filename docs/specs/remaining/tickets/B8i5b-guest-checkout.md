# B8i5b — guest checkout

Part of #134 (epic B8). Legacy surface: `app/Services/Guest/GuestCheckoutService.php` (all 187 lines),
`app/Services/Guest/GuestIdempotencyService.php` (all lines), `app/Models/GuestIdempotencyKey.php`,
`app/Http/Controllers/Api/General/Guest/GuestCheckoutController.php` (all 41 lines) and the route
`routes/api.php` lines 261-263 (`POST /api/v1/guest/checkout`, `GuestSurface::CHECKOUT`).

## What landed

| Legacy | v2 |
| --- | --- |
| `GuestCheckoutService` | `App\Services\Guest\GuestCheckoutService` |
| `GuestIdempotencyService` | `App\Services\Guest\GuestIdempotencyService` |
| `App\Models\GuestIdempotencyKey` | `App\Models\GuestIdempotencyKey` |
| `GuestCheckoutController` | `Modules\Order\Http\Controllers\Guest\GuestCheckoutController` |
| `POST /api/v1/guest/checkout` | same path, `GuestSurface::CHECKOUT` middleware, name `api.guest.checkout` |

The `guest_idempotency_keys` table already existed from B8h1
(`Modules/Order/database/migrations/2026_12_06_000009_create_guest_identity_tables.php`, ported from
legacy `2026_11_11_000001_create_guest_checkout_schema.php`), so no migration was needed; only the
model and the service were missing.

Flow (legacy order preserved): payment-method allow-list (`online`, `cod` only — Cashier/POS and
unknown methods are refused with `guest_checkout.payment_method_not_supported` 422) → guest cart gate
(`CartEmptyException` → `CART_NOT_FOUND` 400) → per-line guest eligibility re-check with a constant
number of queries (`guest_checkout.<reason>` 422) → optional idempotency claim → the canonical
`OrderService::addItemsInOrder($request, $cart, $guest->id)` → tracking + cancellation tokens and the
after-response tracking-link notification for the owning guest → `OrderResource` payload with
`payment.next = initiate_payment` → claim completion storing **only** `order_id` + `payment`
(raw credentials are never persisted for replay).

## Idempotency semantics (verbatim)

`UNIQUE(guest_id, scope, idempotency_key)` is the arbiter. A completed claim replays its stored
response (`idempotent_replay: true`, no tokens); a fresh `processing` claim is 409
(`guest_checkout.checkout_in_progress`); a `failed` claim or a stalled `processing` claim older than
10 minutes is re-takeable by the same key, conditional on the request hash; a different payload under
the same key is `guest_checkout.idempotency_mismatch` 422. Keys longer than 191 characters are
rejected up front (`guest_checkout.invalid_idempotency_key` 422).

## Deviations

1. The guest identity is resolved through `GuestIdentityService::current($request)` (the verified
   cookie or mobile Bearer credential) instead of legacy's route-model-bound `GuestIdentity $identity`;
   no credential answers `CART_NOT_FOUND` 400 exactly as a cartless guest does, and no identity is
   minted. Ownership semantics are unchanged: the service still re-checks `order->guest_id === guest->id`
   before issuing tokens.
2. `GuestCheckoutConflictException` keeps its legacy statuses but is rendered by the v2 API rejection
   renderer (`ApiRejection`), so the controller only maps `CartEmptyException`,
   `FlowInputValidationException` and `InvalidArgumentException`, as legacy did.
3. `CartEmptyException` is imported from `Modules\Order\Exceptions` (the v2 home of the ported class).

## Tests

`tests/Feature/Order/GuestCheckoutTest.php` (6 tests, prefix `gchk`): order creation with tracking and
cancellation tokens and the guest-owned order row, `CART_NOT_FOUND` without a cart, the guest payment
allow-list (Cashier refused by the service, unknown methods by the form request), the credential
requirement, a full idempotent replay that creates no second order and stores no credentials, and the
same-key/different-payload rejection.
