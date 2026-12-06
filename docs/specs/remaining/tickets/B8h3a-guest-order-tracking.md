# B8h3a — Guest order reads and public tracking

Part of #134 (B8 orders, cart, refunds, invoices, shipments), sub-ticket of the B8h split (#165).
Builds on B8h1 (guest identity) and B8h2 (guest cart).

B8h3 as scoped in the B8h ticket doc covered four different surfaces at once. It is split here:

- **B8h3a (this ticket):** guest order reads, credential re-issue, public tracking by token, and the admin
  revocation of a guest tracking link.
- **B8h3b (next):** session-bound tracking-link re-delivery, the analytics claim, and the whole cancellation
  link path (cancellation link state, the policy gate, the possession-proof OTP and the cancel endpoint). That
  path depends on `PaymentAttemptLifecycleService::hasUnresolvedAttempt()`, which is payment-domain work and the
  owner's payment stop point, so it is not ported here.

## Legacy surface (verbatim)

| Route | Legacy | Controller |
| --- | --- | --- |
| `POST /api/v1/guest/orders/track` | `routes/api.php` 231-233 (`GuestSurface::ORDER_TRACK`) | `Api\General\Guest\GuestPublicOrderController::track` |
| `GET /api/v1/guest/orders/{orderId}` (`whereNumber`) | `routes/api.php` 238-241 (`ORDER_READ`) | `Api\General\Guest\GuestOrderController::show` |
| `POST /api/v1/guest/orders/{orderId}/access-tokens` (`whereNumber`) | `routes/api.php` 246-249 (`ORDER_PAYMENT`) | `GuestOrderController::accessTokens` |
| `DELETE /api/v1/admin/orders/{orderId}/guest-tracking` (`whereNumber`) | `routes/api.php` 386-390 (`permission:update-order-status`) | `Api\Admin\GuestTrackingController::revoke` |

`ORDER_READ` mounts `guest.session` + `guest_cart_read`; `ORDER_TRACK` mounts only its limiter (the token is the
possession proof and is sent in the POST body, never the URL); `ORDER_PAYMENT` mounts `guest.session` +
`guest.csrf` + `guest_payment`.

Read in full at port time: `app/Http/Controllers/Api/General/Guest/GuestOrderController.php` (113),
`GuestPublicOrderController.php` (96), `app/Http/Controllers/Api/Admin/GuestTrackingController.php` (38),
`app/Services/Guest/GuestTrackingService.php` (113), `GuestOrderTokenService.php` (194, ported with B8h1),
`app/Services/Tracking/TrackingAggregateService.php` (196, ported with B8h1),
`app/Http/Resources/Order/OrderResource.php` (193), `OrderItemResource.php`, `OrderProductVariantResource.php`,
`app/Http/Resources/Tracking/CustomerShipmentDetailResource.php` (27),
`app/Exceptions/GuestCheckoutConflictException.php` (44), and the `Order` relations
(`orderItems`, `invoices`, `latestInvoice`, `digitalEntitlements`, `pickupLocation`, `flow`, `currentStatus`).

## Ported

- `app/Services/Guest/GuestTrackingService.php` — verbatim: status-only public payload (`order`, `aggregate`,
  `estimated_delivery`, per-shipment allowlist, customer-visible `timeline`, `tracking_expires_at`), the
  no-oracle invalid/revoked/expired answer, and `publicTimeline()` (the single renderer the authenticated
  tracking fallback will reuse in B8h3b).
- `Modules/Order/Http/Resources/Order/OrderResource.php`, `OrderItemResource.php`,
  `OrderProductVariantResource.php` — verbatim; the money/currency/tax/flow projection and the historical item
  snapshot. `Modules/Order/Http/Resources/Tracking/CustomerShipmentDetailResource.php` — verbatim allowlist.
- `Modules/Order/Http/Controllers/Guest/GuestOrderController.php` — `show` + `accessTokens` verbatim, with the
  ownership scope (`guest_id` match AND `user_id` null, so a claimed order leaves the guest surface).
- `Modules/Order/Http/Controllers/Guest/GuestPublicOrderController.php` — `track` verbatim.
- `Modules/Order/Http/Controllers/Admin/GuestTrackingController.php` — `revoke` verbatim.
- `app/Exceptions/GuestCheckoutConflictException.php` — verbatim; rendered by the existing `ApiRejection`
  branch with its own status (404 invalid link, 422 used/expired, 409 payment in flight).
- `Modules/Order/app/Models/Order.php`: `invoices()`, `latestInvoice()` (`latestOfMany`), `digitalEntitlements()`
  relations required by `OrderResource`.
- `Modules/Order/routes/api.php`: the three guest routes and the admin revocation route.
- `tests/Feature/Order/GuestOrderTrackingTest.php` — 4 tests, 40 assertions.

## Deviations (numbered)

1. **Namespaces.** `App\Http\Resources\Order\*` → `Modules\Order\Http\Resources\Order\*`;
   `App\Http\Resources\Tracking\CustomerShipmentDetailResource` → `Modules\Order\Http\Resources\Tracking`;
   `Marvel\Database\Models\Order` → `Modules\Order\Models\Order`; controllers under `Modules\Order\Http\Controllers`.
2. **`OrderResource::fallbackBaseCode()` returns `string`.** Legacy declares `?string` but
   `CurrencyService::getBaseCode()` never returns null; PHPStan rejects the nullable return as unreachable.
3. **Unused legacy imports dropped** from `OrderResource` (`OrderTransactionResource`, `ShopResource`): shops are
   excluded from this port and neither was used by the projection.
4. **Sub-split of B8h3.** `payment`, `resendTrackingLink`, `requestCancellationOtp` and `cancel` are NOT in this
   ticket (see the split note above); the controllers here carry only the methods in scope, so nothing references
   the payment-domain service yet.

## Behaviour pinned by the tests

- The owning guest reads its own order (`data.order.id`, `order_number`, `can_cancel`); another guest gets 404
  `order_not_found`; an order claimed by a registered account (non-null `user_id`) is 404 for the old cookie.
- `access-tokens` re-issues a tracking token and a cancellation token for the owner only, stores only the keyed
  hash, and another guest gets 404.
- `orders/track` with a valid token returns the status-only payload (`order`, `aggregate`, `timeline`,
  `tracking_expires_at`) and leaks no phone, email or item data; an unknown token is 404 `tracking_link_invalid`.
- Admin revocation needs authentication and `update-order-status`, kills an already-shared link (the public track
  call turns 404), and the owning session can never resurrect it (`tracking_token: null`, `tracking_revoked: true`).

## Verification

- `pest tests/Feature/Order/GuestOrderTrackingTest.php` — 4 passed, 40 assertions.
- `phpstan analyse` (whole app, level 5) and `pint --test`: clean.
