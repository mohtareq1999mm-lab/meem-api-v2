# Shipping / pricing module

Status: complete. S1 and S2 shipped 2026-12-03; owner answers in ADR 0038 (scope, settings, repository) and ADR 0040 (module boundary).

## Why this module comes next

The Geo + Currency layer is complete (33/33 routes, parity gate green). In the legacy
dependency graph the next layer is shipping: `shipping_prices` is keyed by governorate
and is written from the governorate create/update flow, and checkout totals read it
before anything in the catalog is priced. The Geo module already ships the
`ShippingPrice` model, table and resource because governorates nest a shipping price.

## What this module covers

| Ticket | Scope | Legacy routes |
|---|---|---|
| S1 | Shipping prices (5 routes) | `packages/marvel/src/Rest/Routes.php` line 238 |
| S2 | Fast shipping settings (2 routes) | `packages/marvel/src/Rest/Routes.php` lines 145-146 |

## What it deliberately does not cover

| Deferred | Why | Lands with |
|---|---|---|
| `GET /admin/shipping/providers`, `GET /admin/shipping/providers/{provider}` (legacy lines 544-546) | `ShippingProviderStatusController` depends on `CarrierGatewayFactory`, which pulls in the whole Shipment/carrier stack (Shipment model, carrier DTOs, enums, contracts) | carrier/shipment module |
| `ShippingQuoteService`, `ShippingBreakdownService`, `DeliveryAttemptService`, `ProofOfDeliveryService`, `RepresentativeAccessService` (no routes of their own) | read orders, order items and shipments | orders + shipment modules |
| `ShippingController` (the old `shippings` resource) | commented out in the legacy routes file (line 453) | not ported unless the owner asks |

## Placement (settled)

The owner chose a new `Modules/Shipping` with the shipping pieces moved out of Geo (ADR 0040):
`ShippingPrice`, `ShippingPriceResource`, `BulkStatusRequest` and the `shipping_prices`
migration now live in Shipping, and the Geo governorate flow imports them from there.

## Route table

The route table for this spec is written when S1 lands, in the same shape as
`docs/specs/geo-currency/routes.md`, and gated by its own parity test.
