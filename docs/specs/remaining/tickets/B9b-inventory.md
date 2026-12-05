# B9b: inventory intake, transfers, placements, overview and operations ledger (part of #135)

Legacy: `packages/marvel/src/Rest/Routes.php` 726-742, `app/Http/Controllers/Api/Admin/Wms/InventoryController.php` (429 lines), `app/Services/Inventory/StockOperationService.php` (1076 lines), `app/Services/Warehouse/ProductLocationService.php`, `app/Models/Inventory/InventoryOperation.php`, `app/Http/Requests/Admin/Wms/{ReceiveStockRequest,TransferStockRequest,ListInventoryOperationsRequest}.php`, `app/Http/Resources/Wms/{StockOperationResource,ProductPlacementsResource,InventoryOperationResource}.php`, `app/Http/Resources/Wms/Traits/FormatsWmsProductVariant.php`, migrations `2026_10_13_000001_create_inventory_operations_table` and `2026_10_15_000001_add_variant_to_wms_inventory` (inventory half).

Ported into `Modules/Warehouse`:

- `POST /api/v1/admin/locations/{location}/stock-receipts` (gate `inventory.receive`, name `api.admin.locations.stock-receipts`)
- `POST /api/v1/admin/stock-transfers` (gate `inventory.transfer`, name `api.admin.stock-transfers`)
- `GET /api/v1/admin/products/{product}/placements` (gate `inventory.product-placements`, name `api.admin.products.placements`)
- `GET /api/v1/admin/inventory/overview` (gate `inventory.overview`, name `api.admin.inventory.overview`)
- `GET /api/v1/admin/inventory/operations` (gate `inventory.operations.index`, name `api.admin.inventory.operations.index`)
- `GET /api/v1/admin/inventory/operations/{key}` (gate `inventory.operations.show`, name `api.admin.inventory.operations.show`)

Pieces: `InventoryOperation` model, `ProductLocationService`, `StockOperationService`, the three requests, the three resources, the `FormatsWmsProductVariant` trait (in `Resources/Concerns`), `InventoryController`, migration `2026_12_06_000004_create_inventory_operations_table`, tests `tests/Feature/Warehouse/InventoryRoutesTest.php` (helpers `inv*`).

## Deviations
1. The migration consolidates legacy `2026_10_13_000001` plus the `inventory_operations` half of `2026_10_15_000001` (nullable `product_variant_id`, FK `nullOnDelete`); product/warehouse/location columns keep no FKs, exactly as legacy (ledger rows are immutable history).
2. The `picking_tasks`, `fulfillment_items` and `fulfillments` tables arrive with the fulfillment tickets (B9c). The guards `hasOpenPickingTask` / `hasOpenCommitment` and `autoAllocatePendingFulfillments` + `insertSplitItem` are ported in full but run only when those tables exist (`Schema::hasTable`, `DB::table`), the same dormant-guard pattern as B9a/B9b. Until then transfers never hit the open-task/open-commitment 422s and receipts never auto-allocate.
3. `lockAuthority` is typed `Model` (the authority row is a Product for simple SKUs, a ProductVariant for variants); stock fields on Product/ProductVariant are read with `getAttribute` for PHPStan. Values are the same.
4. `assertConsistent` reads `->location->warehouse_id ??` where legacy used the nullsafe `?->` (PHPStan-unsafe against the typed relation); same outcome because the placement's location always exists.
5. Legacy `AssignPlacementRequest` (20 lines) exists but no route or controller uses it: not ported.
6. `ProductPlacementsResource` keeps its own private `variantAttributes` (no `attribute_id`/`attribute_value_id` keys) while the shared trait's `variantAttributes` includes them: both shapes kept exactly as legacy.
7. The controller re-declares the per-method `permission:*` middleware in its constructor on top of the route middleware, as legacy does.
8. `lang/{en,ar}/wms.php` already carried the full `wms.stock.*` and `wms.placement.*` blocks from the earlier B9 tickets, so no new lang keys were needed.
