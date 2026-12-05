# B9a Warehouses (issue #135, part 1)

Legacy: `Rest/Routes.php` 578-596, `WarehouseController`, `WmsAdminController`, `WarehouseService`, `WarehouseAccess`, `Warehouse` model, four Wms requests, `WarehouseResource`, migrations `2026_09_22_081818`, `2026_10_03_000001` (default backstop), `2026_10_06_000001` (soft deletes), `2026_10_17_000001`, `resources/lang/{en,ar}/wms.php`.

New module `Warehouse`. 12 routes ported (index, store, show, update, set-default, activate, deactivate, destroy, users index/assign/remove-bulk/remove), names and permission gates verbatim.

## Deviations
1. Migrations consolidated into one (warehouses with soft deletes, single-default backstop, warehouse_users). The legacy default-dedupe data repair is not needed on a fresh schema.
2. `users.warehouse_id` keeps no foreign key (already a documented v2 deviation in the users migration).
3. `GET warehouses/permissions`, `GET warehouses/dashboard`, `GET warehouses/{id}/dashboard` move to B9b: the dashboard reads fulfillment and picking tables.
4. `locations()` and `productLocations()` relations arrive with the Location models.
5. Controller base extends CoreController; `HasFactory` dropped.
