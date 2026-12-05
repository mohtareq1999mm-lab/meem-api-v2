# B9b: locations (part of #135)

Legacy: `packages/marvel/src/Rest/Routes.php` 597-607, `LocationController` (400 lines), `Location`, `ProductLocation`,
`LocationEmptyService`, `LocationOccupancyService`, Create/Update/CheckLocationOccupancy requests, `LocationResource`,
migrations 2026_09_22_081824, 2026_09_22_081825, 2026_09_23_000002, 2026_10_15_000001 (location and placement parts).

Ported into `Modules/Warehouse`: nine routes under `v1/admin/locations` (same URLs, gates and names), models, services, requests,
resource, migration `2026_12_06_000002_create_locations_tables.php`, tests `LocationRoutesTest.php` (helpers `loc*`).
The `lang/*/wms.php` location keys and `MESSAGE.WMS_LOCATION_DELETED` already existed.
The Warehouse model gets `locations()` and `productLocations()`.

## Deviations
1. One consolidated migration with the final shape (barcode, `allocated_hint`, variant column, SKU unique key, MySQL check constraints). The `inventory_operations` variant column belongs to the inventory ticket.
2. `picking_tasks`, `fulfillment_items`/`fulfillments` and `return_items` do not exist in v2 yet (B8/B9c). The delete and empty guards that read them run only when the table exists (`Schema::hasTable`). Once those tickets land, the guards activate with no code change and their tests are added there.
3. Those guards use `DB::table` instead of the legacy `PickingTask`, `FulfillmentItem` and `ReturnItem` models for the same reason.
4. `!empty($data['parent_id'])` became `(int) ($data['parent_id'] ?? 0) > 0` (same result for ids).
5. In the occupancy service the `method_exists(..., 'getTranslations')` probes are direct calls: v2 Attribute and AttributeValue both use `HasTranslations`.
6. The comment in legacy `emptyProducts` mentions an alias `/api/v1/admin/wms/locations/{location}/products`. It is not registered in legacy routes, so it is not ported.
