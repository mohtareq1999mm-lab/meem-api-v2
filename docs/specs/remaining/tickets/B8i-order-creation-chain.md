# B8i — Order-creation engine (chain plan)

Part of #134. Follow-on to B8h4: guest checkout cannot land without the canonical order-creation path, and v2
had none of it. The owner ruled (Dec 6) that the engine is in scope, ported verbatim, stopping only at real
gateway calls, webhooks and secrets.

Legacy sizes measured at plan time:

| Legacy file | Lines |
| --- | --- |
| `app/Services/General/OrderService.php` | 918 |
| `app/Services/Checkout/OrderCreationService.php` | 712 |
| `app/Services/Inventory/OrderReservationService.php` | 233 |
| `app/Services/Coupon/CouponOrchestrator.php` | 227 |
| `app/Services/Coupon/CouponReservationService.php` | 131 |
| `app/Services/Shipping/ShippingQuoteService.php` | 137 |
| `app/Services/Guest/GuestIdempotencyService.php` | 164 |
| `packages/marvel/src/Http/Requests/OrderCreateRequest.php` | 147 |
| `app/DTOs/CheckoutTotals.php`, `app/DTOs/Tax/TaxBreakdown.php` | 106 |

## Tickets

| Ticket | Scope | Depends on |
| --- | --- | --- |
| **B8i1** | Checkout money primitives: `CheckoutTotals`, `TaxBreakdown`, `ShippingQuoteService` (the single shipping-quote authority). | — (done) |
| **B8i2** | Order creation core: `OrderCreationService`, `OrderService` (`addItemsInOrder`, `calcInvoicePrice`, totals assembly), `OrderCreateRequest`, `CartEmptyException`. Stops at the payment boundary. | B8i1 |
| **B8i3** | Coupon chain: `CouponOrchestrator`, `CouponReservationService` (reserve/release/claim), `DiscountType` wiring. | B8i2 |
| **B8i4** | Inventory reservation: `OrderReservationService` (reserve on order, release on cancel). | B8i2 |
| **B8i5** | Checkout endpoints on top: guest checkout (`POST /api/v1/guest/checkout`) with `GuestIdempotencyService`, plus the authenticated checkout routes. | B8i2-B8i4 |
| **B8i6** | Payment-attempt lifecycle up to the gateway call only (`PaymentAttemptLifecycleService` + attempt model/schema); real gateway calls, webhooks and secrets stay out. | B8i2 |

## Boundaries

- Money math is ported verbatim. No rounding rule, waiver order or discount precedence is "improved".
- Every ticket stops before a real gateway call, a webhook handler or any secret handling; those are reported to
  the parent, not implemented.
- Each ticket ships its own doc, tests, PR ("Part of #134") and squash merge, as every other ticket in this port.
