# B8d2c — Order status mutation endpoints (batch + single)

Part of #134 (B8 orders). Legacy: `packages/marvel/src/Rest/Routes.php` lines 208-215.

## Legacy surface (verbatim)

| Method | URL | Handler | Middleware |
| --- | --- | --- | --- |
| PATCH | api/v1/admin/orders/status | Api\General\OrderStatusBatchController@update | `api`, `auth:sanctum`, `throttle:admin`, `permission:update-order-status` |
| PATCH | api/v1/admin/orders/{id}/status (`whereNumber`) | Marvel\...\OrderController@updateStatus (adapter) | same |

Files read in full at port time: `app/Services/General/OrderStatusBatchService.php` (218),
`app/Http/Controllers/Api/General/OrderStatusBatchController.php` (51),
`packages/marvel/src/Http/Controllers/Order/OrderController.php` (158, the `updateStatus` adapter),
`app/Http/Requests/Admin/OrderStatusBatchRequest.php`, `packages/marvel/src/Http/Requests/OrderStatusUpdateRequest.php`.

## Ported

- `Modules\Order\Services\OrderStatusBatchService` — `MAX_BATCH = 50`; `updateStatuses()` loops the ids,
  merges `flow_values_by_order` over the common `flow_values` per order, and calls `updateSingle()`:
  order lookup → `assertUserCanTransitionTo` (granular target permission) → `transitionTo()` with
  `TransitionActor::user($actor)` → per-order result. One order per transaction (owned by the executor), so a
  failure never rolls back the batch. Machine-readable error codes: `order_not_found`, `missing_permission`,
  `missing_flow_input`, `unknown_flow_input`, `invalid_flow_input`, `payment_permission_required`,
  `forbidden_transition`, `internal_error`, with `details.errors` on input failures. Flow-input classification
  compares the RENDERED validator strings, so it is locale-safe.
- `OrderStatusBatchRequest` (order_ids 1..50 distinct, status in the catalog, `flow_values`,
  `flow_values_by_order` keyed by ids in the batch) and `OrderStatusUpdateRequest` (status + flow_values).
- `OrderStatusBatchController` (200 always for a well-formed call, `checkout.status_batch_updated` /
  `checkout.status_batch_partial`, `success = succeeded > 0`) and `AdminOrderStatusController` (single-order
  adapter: 404 / 403 / 422 mapping, `MESSAGE.ORDER_STATUS_UPDATED_SUCCESSFULLY` on success).
- Routes `api.admin.orders.status.batch` and `api.admin.orders.status` inside the existing
  `v1/admin/orders` group with `permission:update-order-status`.
- Tests `tests/Feature/Order/OrderStatusBatchTest.php` (10 tests, 55 assertions).

## Deviations (numbered)

1. The single-order success payload is the compact transition result (`order_id`, `status`,
   `current_status{code, sort_order}`) instead of legacy's full `OrderResource`. The admin order read surface
   (`OrderResource` / `OrderCollection` with its relation set) is its own ticket; response codes, messages and
   the failure mapping are unchanged.
2. The legacy `MarvelBadRequestException` arm is dropped: v2 has no such exception, and the general
   `RuntimeException` arm already maps to `forbidden_transition` with the same message.
3. `ModelNotFoundException` is caught BEFORE `RuntimeException` (it extends it). Legacy ordered that arm after
   the runtime one, where it was unreachable; the outcome for a vanished order is unchanged
   (`order_not_found`).
4. `flow_values_by_order` values are merged with `array_merge` exactly as legacy, so per-order keys win over
   the shared ones; keys not in the batch are rejected at the FormRequest layer with
   `checkout.flow_values_unknown_order`.
5. The batch ceiling stays synchronous (`MAX_BATCH = 50`); no queueing was introduced.
6. Both endpoints keep only the general `permission:update-order-status` route gate plus the per-order
   granular target permission inside the orchestrator. There is deliberately no ownership or view check:
   staff roles hold the update permission without view permissions, so both endpoints behave identically.
7. The consequences seam from B8d2b2 is unchanged: the endpoints mutate status, mirrors and history, while
   invoice/inventory/coupon/fulfillment/metrics effects remain documented no-ops until their tickets land.
