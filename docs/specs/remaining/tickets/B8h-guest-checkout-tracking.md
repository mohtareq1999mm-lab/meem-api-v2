# B8h — Guest checkout and order tracking

Part of #134 (B8 orders). Legacy `routes/api.php` 169-262 (guest group) plus the authenticated tracking reads
at 297-299 and `orders/{orderId}/invoice` at 292.

**STOP POINT (owner/plan):** `POST guest/orders/{orderId}/payment`, `POST checkout`, `POST checkout/callback`,
`POST checkout/error-callback` and every gateway path are payment-adjacent. Port up to them, report, and do not
implement them in this ticket.

## Route inventory (verbatim, with legacy surface tokens)

Public, no auth, `throttle.failclosed:public-tracking`:

| Route | Controller | Legacy |
| --- | --- | --- |
| `POST api/v1/track-order` | `General\OrderTrackingController::trackByOrderNumber` | 173 |

Guest group (`Route::prefix('guest')->middleware(['guest.origin'])`, legacy 181-262). Every route declares
exactly one `GuestSurface` case that names its limiter; `guest.origin` is validated once on the group.

| Route | Controller method | Surface token |
| --- | --- | --- |
| `POST guest/session` | `GuestSessionController::store` | `SESSION_OPEN` |
| `DELETE guest/session` | `GuestSessionController::destroy` | `SESSION_REVOKE` |
| `POST guest/mobile/session` | `GuestMobileSessionController::store` | `MOBILE_SESSION` |
| `POST guest/mobile/session/rotate` | `GuestMobileSessionController::rotate` | `MOBILE_SESSION` |
| `DELETE guest/mobile/session` | `GuestMobileSessionController::destroy` | `MOBILE_SESSION` |
| `GET guest/cart` | `GuestCartController::show` | `CART_READ` |
| `POST guest/cart/items` | `GuestCartController::store` | `CART_WRITE` |
| `PUT guest/cart/items` | `GuestCartController::update` | `CART_WRITE` |
| `DELETE guest/cart/items/{itemId}` | `GuestCartController::destroyItem` | `CART_WRITE` |
| `DELETE guest/cart` | `GuestCartController::destroy` | `CART_WRITE` |
| `POST guest/orders/cancellation-otp` | `GuestPublicOrderController::requestCancellationOtp` | `ORDER_CANCEL_OTP` |
| `POST guest/orders/track` | `GuestPublicOrderController::track` | `ORDER_TRACK` |
| `POST guest/orders/cancel` | `GuestPublicOrderController::cancel` | `ORDER_CANCEL` |
| `GET guest/orders/{orderId}` | `GuestOrderController::show` | `ORDER_READ` |
| `POST guest/orders/{orderId}/payment` | `GuestOrderController::payment` | `ORDER_PAYMENT` — **STOP** |
| `POST guest/orders/{orderId}/access-tokens` | `GuestOrderController::accessTokens` | `ORDER_PAYMENT` |
| `POST guest/orders/{orderId}/analytics-claim` | `OrderAnalyticsClaimController::claimForGuest` | `ORDER_PAYMENT` |
| `POST guest/orders/{orderId}/resend-tracking-link` | `GuestOrderController::resendTrackingLink` | `ORDER_RESEND` |
| `POST guest/checkout` | `GuestCheckoutController::checkout` | `CHECKOUT` — **STOP** |

Authenticated (`api`, `auth:sanctum`, `throttle:authenticated`):

| Route | Controller method | Legacy |
| --- | --- | --- |
| `GET api/v1/my-orders` | `General\OrderTrackingController::listUserOrders` | 298 |
| `GET api/v1/orders/{orderId}/track` | `General\OrderTrackingController::trackAuthenticatedOrder` | 299 |
| `GET api/v1/orders/{orderId}/invoice` | `OrderController::invoiceByOrderId` | 292 |

Also in scope: `DELETE api/v1/admin/orders/{orderId}/guest-tracking`
(`Admin\GuestTrackingController::revoke`, legacy 386-391), moved here from B8g because it needs
`GuestOrderTokenService` (see the B8g ticket doc, deviation 9).

## Sub-split

| Sub-ticket | Scope |
| --- | --- |
| B8h1 | guest identity foundation: `guest_identities`, `GuestSurface` enum + middleware, `guest.origin`, the limiter registrations, `GuestOrderTokenService`, cookie and mobile Bearer sessions (`guest/session`, `guest/mobile/session*`) |
| B8h2 | guest cart (`guest/cart*`, 5 routes) over the B8a cart domain |
| B8h3 | guest order reads and public tracking: `track-order`, `guest/orders/track`, `guest/orders/cancel`, `guest/orders/cancellation-otp`, `guest/orders/{orderId}` (show), `guest/orders/{orderId}/access-tokens`, `guest/orders/{orderId}/analytics-claim`, `guest/orders/{orderId}/resend-tracking-link`, `admin/orders/{orderId}/guest-tracking` (revoke), plus the authenticated `my-orders`, `orders/{orderId}/track`, `orders/{orderId}/invoice` |
| B8h4 | guest checkout up to the payment boundary: `guest/checkout` order creation and the pre-payment half of `guest/orders/{orderId}/payment` — **stops before any gateway call** |

## Legacy files to read in full at port time (owner rule)

`app/Http/Controllers/Api/Guest/{GuestSessionController,GuestMobileSessionController,GuestCartController,GuestOrderController,GuestPublicOrderController,GuestCheckoutController}.php`,
`app/Http/Controllers/Api/General/OrderTrackingController.php`,
`app/Http/Controllers/Api/Admin/GuestTrackingController.php`,
`app/Http/Controllers/Api/OrderAnalyticsClaimController.php`,
`app/Http/Middleware/Guest*`, `app/Enums/GuestSurface.php`, `app/Services/Guest/*`
(`GuestIdentityService`, `GuestOrderTokenService`, `GuestCartService`, notifier),
`app/Models/GuestIdentity.php` and the guest migrations (`guest_identities`, the guest columns on `orders` /
`carts`), `config/guest_checkout.php`, `lang/{en,ar}/guest_checkout.php`, and the legacy tests
`tests/Feature/Guest/*` and `tests/Feature/PublicTracking*.php`.
