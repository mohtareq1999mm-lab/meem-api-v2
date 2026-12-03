# 0040. Shipping module boundary: move the shipping price pieces out of Geo

- Status: accepted
- Date: 2026-12-03
- Owner answer: "ج" to question 5 (confirmed "تمام ايوه" 6:25 PM, relayed by main)

## Context

G1 ported the `ShippingPrice` model, its resource, the shared `BulkStatusRequest` and the
`shipping_prices` table inside `Modules/Geo`, because governorate create/update nest a
shipping price and `GovernorateResource` renders it. When S1 started, the 5 shipping-price
routes needed a home, and the pieces were already in Geo.

Three placements were offered. The owner chose ج: a new `Modules/Shipping`, with the shipping
pieces moved out of Geo, and Geo importing from Shipping.

## Decision

- Create `Modules/Shipping` (enabled in `modules_statuses.json`).
- Move into it: `ShippingPrice` model, `ShippingPriceResource`, `BulkStatusRequest`, and the
  `2026_05_23_100004_create_shipping_prices_table.php` migration.
- Geo keeps the governorate flow and now imports `Modules\Shipping\Models\ShippingPrice`,
  `Modules\Shipping\Http\Resources\ShippingPriceResource` and
  `Modules\Shipping\Http\Requests\BulkStatusRequest` (countries and governorates both use the
  bulk-status request, whose table resolution already has a `shipping-prices` branch).
- S1 lands the 5 shipping-price routes, the controller, the repository and the two form
  requests in Shipping. S2 (fast shipping settings) follows in the same module.

## Consequences

- One module owns everything shipping; Geo owns geography. The governorate flow reaching into
  Shipping is deliberate and is the shape the owner picked.
- The `shipping_prices` migration keeps its timestamp, so it still runs after governorates
  regardless of module load order.
- `tests/Feature/Geo/GovernorateRoutesTest.php` imports `Modules\Shipping\Models\ShippingPrice`
  and stays green; the Geo route count is unchanged at 20, so the Geo+Currency parity gate is
  unaffected.
