# B8 remaining work — ticket split

Issue #134. Legacy: `packages/marvel/src/Rest/Routes.php` 208-216, 483-515, 527-577, 539, `routes/api.php` 169-259.
B8a (cart) and B8b (order flows) are merged. This file is the running plan for what is left.

## Tickets

| Ticket | Surface | Notes |
| --- | --- | --- |
| B8c | orders schema + models + admin order read (`GET admin/orders`, `GET admin/orders/{id}`) | foundation: `orders`, `order_products`, `order_status_history`, `order_flow_values` |
| B8d | status transitions (`PATCH admin/orders/status`, `PATCH admin/orders/{id}/status`, `GET admin/orders/{id}/statuses`) | `OrderTransitionService`, `OrderStatusBatchService`, transition listeners |
| B8e | refunds (`apiResource refunds`, `admin/refunds` index/show/approve/reject) | MONEY: stop-point report before porting |
| B8f | invoices (12 routes) | invoice sequences, PDF/render, verify |
| B8g | shipment shims (`shipments` 6 routes, `admin/orders/{id}/shipment*`, `admin/orders/{id}/cancel`, guest-tracking revoke) | depends on the shipments table |
| B8h | guest checkout + tracking (`api.php` 169-259) | STOP at `orders/{id}/payment`, `checkout/callback`, `error-callback` |

## `orders` final schema (reconstructed from the legacy migrations)

Base `packages/marvel/database/migrations/2020_06_02_051901_create_marvel_tables.php` lines 179-217, then:
2026_07_08_141643, 2026_07_11_000001, 2026_07_14_103540, 2026_07_27_081603, 2026_07_28_000007, 2026_08_10_000004,
2026_08_11_000001, 2026_08_23_130000, 2026_08_26_100001, 2026_08_31_120000, 2026_08_31_130000, 2026_09_08_000002,
2026_09_09_000001, 2026_09_21_074300, 2026_09_21_121356, 2026_09_22_000001, 2026_09_28_000002, 2026_09_29_000001,
2026_09_30_000003, 2026_10_02_000001, 2026_10_02_000002, 2026_10_04_000001, 2026_10_15_000002, 2026_11_23_200000.

Columns (final): id, parent_id, order_number(20), user_id (FK users nullOnDelete), governorate_id (FK governorates
nullOnDelete), origin_country_id (FK countries restrict), destination_country_id (FK countries restrict),
customs_reference(100), name, user_phone, user_email (nullable), address (json, nullable), notes, shipping_method
(default SCHEDULED), shipping_type(30, default local), flow_id (FK order_flows restrict, NOT NULL after backfill),
current_status_id (FK order_statuses restrict, NOT NULL after backfill), fulfillment_type(20, default delivery),
payment_method(30), payment_gateway(50), status (catalog enum, default pending), order_status(50, legacy),
payment_status, fulfillment_status, shipment_status, tracking_number, courier_name, estimated_delivery_at,
actual_delivery_at, cancellation_reason, cancellation_trigger (enum auto|manual), coupon_consumed, promotion_consumed,
paid_at, completed_at, cancelled_at, price(8,3), total_price(8,3), currency_code(3), catalog_currency_code(3),
base_currency_code(3), currency_rate(20,10), currency_rate_date (date), converted_total_price(10,3),
legacy_currency_status(32, indexed), shipping_price(8,3, default 0), cod_fee(12,3), shipping_breakdown (json),
coupon, coupon_discount(10,3), coupon_discount_type, coupon_discount_max_amount(10,3), promotion_id (FK promotions
nullOnDelete), promotion_code, promotion_type, promotion_discount(10,3, default 0), expected_delivery_at,
fast_shipping_fee(12,2, default 0), pickup_location_id, pickup_location_name, pickup_location_address (text),
pickup_location_phone, pickup_location_coordinates, product_taxable_amount(10,3), order_tax_rate(8,3),
order_taxable_amount(10,3), order_tax_amount(10,3, default 0), product_tax_amount(10,3, default 0),
inventory_state (enum none|active|released|committed, default none), inventory_reserved_at, reservation_expires_at,
inventory_state_restored_at, inventory_restored_at, timestamps, softDeletes.

Indexes: (user_id, created_at), status, shipping_method, shipping_type, (status, reservation_expires_at),
legacy_currency_status, UNIQUE pending order per user (`status = 'pending'` partial index; MySQL used a generated
`pending_user_id` column, sqlite/pgsql a partial unique index — 2026_09_26 repairs the partial index).

`order_products` final: id, order_id (FK orders cascade), product_id (FK products, nullable, nullOnDelete),
product_variant_id (FK product_variants nullOnDelete), product_name, product_sku, attributes (json), product_quantity,
restored_quantity (default 0), product_price(8,3), product_total_price(8,3), product_discount_price(10,3),
product_flash_sale_price(10,3), promotion_discount_amount(10,2, default 0), is_gift, promotion_id (FK promotions
nullOnDelete), currency_code(3), catalog_currency_code(3), catalog_price(8,3), catalog_total_price(8,3),
item_type(16, default PHYSICAL), product_tax_rate(8,3), product_tax_amount(10,3, default 0),
product_taxable_amount(10,3), timestamps. Indexes: order_id, (order_id, is_gift), (order_id, item_type).

Tax note: 2026_09_09 replaced the tax-class model with direct rates (`products.tax_enabled`/`products.tax_rate`,
`settings.order_tax_enabled`/`settings.order_tax_rate`) and dropped `tax_classes`; the order snapshot columns are
`product_taxable_amount`, `order_tax_rate`, `order_taxable_amount`, `order_tax_amount`, `product_tax_amount`.
