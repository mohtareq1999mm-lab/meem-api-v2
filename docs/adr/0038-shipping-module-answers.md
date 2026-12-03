# 0038. Shipping / pricing module: owner answers and code shape

- Status: accepted
- Date: 2026-12-03
- Owner answer: five "أ" in reply to the shipping breakdown (relayed by main 5:09 PM)

## Context

Before writing the shipping module I traced the legacy shipping surface and asked four
questions with lettered options. The owner answered all four with option أ.

## Decisions

1. **Scope**: S1 (shipping prices, 5 routes) and S2 (fast shipping settings, 2 routes) now.
   Shipping provider status, quote/breakdown and the delivery-attempt services wait for the
   carrier and orders modules, because they depend on the Shipment/carrier stack and on
   orders respectively.
2. **Fast shipping surface**: port only the settings read/write surface
   (`getSettings`, `updateSettings`, the setting keys and the working-hours helpers). The
   product and governorate availability helpers stay with the products module. The ported
   repository must not import a `Product` model.
3. **Settings storage**: reuse the v2 `App\Models\Settings` options JSON that the currency
   module already reads and writes. The legacy `Marvel\Database\Models\Settings` model is
   not ported a second time.
4. **Code shape**: port the legacy `ShippingPriceRepository` as a thin repository rather
   than moving the logic into a service or into the controller. This matches ADR 0024 and
   keeps the port line-for-line.

## Consequences

- S1 and S2 ship without inventing product or order schema.
- The unrouted `bulkStatus` method in `ShippingPriceController` is ported and documented as
  unrouted rather than exposed as a new route.
- `GET /fast-shipping/settings` and `PUT /fast-shipping/settings` keep their legacy lack of
  permission middleware, pinned by a test.
- The provider-status routes and the quote/breakdown services are explicitly out of scope
  until their modules land.
