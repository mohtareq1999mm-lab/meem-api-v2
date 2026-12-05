# B9b: warehouse workflow (part of #135)

Legacy: `Routes.php` 614-623, `WarehouseWorkflowController` (84), `WarehouseWorkflowSwitchController` (77), `WarehouseWorkflowService` (196),
`WarehouseWorkflowSwitchService` (214), `WarehouseWorkflowVersion` (59), `WarehouseWorkflowVersionResource`,
migration `2026_10_16_000001`, `config/warehouse.php`.

Ported into `Modules/Warehouse`: five routes under `v1/admin/warehouse-workflow` (show, history, publish, status, status update; same gates and names),
two services, the version model, resource, migration `2026_12_06_000003`, `config/warehouse.php`, tests `WarehouseWorkflowTest.php` (helpers `wwf*`).
Lang keys `wms.workflow.*` and `activity.warehouse_workflow_switch_updated` already existed.

## Deviations
1. `versionForFulfillment`, `isShippingEnabledForFulfillment` and `assertShipmentAllowedFor` take `object` instead of the legacy `Fulfillment` model (not ported yet). Behavior is the same; they read `warehouse_workflow_version_id` through `data_get` and return the legacy default while the `fulfillments.warehouse_workflow_version_id` column does not exist. The column migration (legacy `2026_10_16_000002`) ships with the fulfillments table.
2. The switch controller records the audit on `Settings::query()->firstOrFail()` (legacy used `->first()`, which would have thrown a TypeError on a missing row after `update()` already required it).
3. The switch controller keeps the legacy base class (`WmsAdminController`). The workflow controller uses `CoreController` plus `ApiResponse` because it needs `$this->middleware`.
4. The service methods avoid `!` negation for the repo's Pint rules.
