# Remaining legacy surface (after the CMS spec)

Source of truth: legacy `packages/marvel/src/Rest/Routes.php` (line numbers below) and `routes/api.php`.
Owner rules: shops excluded everywhere; no class named HomeService; Phase E not ported (attribute-values
Rest 205, users/make-admin Rest 390, add-points Rest 392, shippings Rest 453). Payment, checkout, webhook
and secret handling are stop points: they are listed, never ported without the owner.

| Batch | Family | Legacy | Module | Notes |
| --- | --- | --- | --- | --- |
| B1 | Flash sale (admin + storefront) | Rest 298-302, api.php flash-sale routes | Marketing | non-payment |
| B2 | Coupons: CRUD, assignments, rules, config helpers, targeting, distribution | Rest 307-333 | Marketing | distribution uses a message broker, review at ticket time |
| B3 | Wishlists | Rest 334-342 | Marketing or Users | non-payment |
| B4 | Product reviews (admin + product reviews) | Rest 240-243, api.php 325-326 | Product | non-payment |
| B5 | Product google-ads | api.php 395-403 | Marketing | uses Google config ported in ST1; Ads credentials are secrets: stop |
| B6 | Notifications | Rest 456-468 | new Notifications | non-payment |
| B7 | Dashboard and analytics (+ export) | Rest 429-455, 516 | new Analytics | read-only reports, depend on orders data |
| B8 | Orders, cart, order flows and statuses, refunds, invoices, shipments, guest checkout, track-order | Rest 418-427, 483-515, 527-577 | new Orders | payment-adjacent: stop-point review before each ticket |
| B9 | Warehouses, locations, barcode, workflow, fulfillments, picking, batches, packing, packages, placements, inventory | Rest 578-744, products placements 730-737 | new Warehouse | large |
| B10 | Finance: statements, COD settlements, reconciliation | Rest 745+ | new Finance | money handling: stop-point review |
| B11 | Payment gateways admin, checkout callbacks, 5 payment webhooks, PaymentCheckoutHandler | Rest 522-526, api.php | Payments | PAYMENT: not ported without the owner |

Each batch is split into tickets with the usual order: issue, ticket doc with numbered deviations, Pest tests,
PR with `Closes #N`, green CI, squash merge.
