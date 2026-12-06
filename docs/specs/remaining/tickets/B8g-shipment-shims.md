# B8g — Legacy shipment compatibility shims

Part of #134 (B8 orders, cart, refunds, invoices, shipments).

## Legacy surface (verbatim)

| Route | Legacy | Controller |
| --- | --- | --- |
| `GET /api/v1/shipments` | `packages/marvel/src/Rest/Routes.php` 491-497 | `App\Http\Controllers\Api\ShipmentController::index` |
| `GET /api/v1/shipments/uuid/{uuid}` (`whereUuid`) | same group | `showByUuid` |
| `GET /api/v1/shipments/{id}` (`whereNumber`) | same group | `show` |
| `POST /api/v1/shipments` | same group | `store` |
| `PUT /api/v1/shipments/{id}/status` (`whereNumber`) | same group | `updateStatus` |
| `PUT /api/v1/shipments/{id}` (`whereNumber`) | same group | `update` |
| `GET /api/v1/admin/orders/{orderId}/shipment` | `Rest/Routes.php` 534 | `Api\Admin\ShipmentController::show` |
| `POST /api/v1/admin/orders/{orderId}/shipment/update-status` | `Rest/Routes.php` 535 | `Api\Admin\ShipmentController::updateStatus` |
| `POST /api/v1/admin/orders/{orderId}/cancel` | `Rest/Routes.php` 539 | `Api\Admin\Wms\OrderCancellationController::cancel` |

Group middleware: `shipments` = `auth:sanctum`, `lang`; permissions in the controller constructor
(`view-shipments`, `view-shipment`, `create-shipment`, `update-shipment`). `admin/orders` =
`api`, `auth:sanctum`, `throttle:admin`; per-route `orders.shipment.show`, `orders.shipment.update-status`,
`order.cancel-during-fulfillment`.

Read in full at port time: `app/Http/Controllers/Api/ShipmentController.php` (103),
`app/Http/Controllers/Api/Admin/ShipmentController.php` (112),
`app/Http/Controllers/Api/Admin/Wms/OrderCancellationController.php` (108),
`app/Services/Shipment/ShipmentService.php` (1355), `app/Models/Shipment.php` (193),
`app/Enums/ShipmentStatus.php`, `app/Models/OrderTrackingEvent.php`,
`app/Events/Shipment/ShipmentStatusChanged.php`, `app/Http/Resources/Shipment/ShipmentResource.php`,
`app/Http/Requests/Shipment/{Create,Update,UpdateStatus}Shipment*Request.php`,
`app/Http/Requests/Admin/Wms/BatchCommandRequest.php`, and the schema of `shipments`
(`2026_07_28_000004`, `2026_09_22_191253`, `2026_09_23_000005`, `2026_10_08_000001`,
`2026_11_23_000001/4/5`, `2026_11_23_235951`, `2026_11_24_000001`) and `order_tracking_events`
(`2026_09_20_194034`, `2026_11_24_000001/2`).

## Ported

- `Modules/Order/database/migrations/2026_12_06_000008_create_shipment_tables.php`: `shipments` with the
  legacy FINAL column set (create + every later alter, merged), the legacy indexes, the
  `uq_ship_provider_shipment_identity` unique triple, `shipments_external_booking_reference_unique`, and
  the MySQL-only `active_fulfillment_id` VIRTUAL generated column + `shipments_active_fulfillment_unique`
  backstop, exactly as `2026_10_08_000001` builds it. Plus `order_tracking_events` with its final shape
  (including the nullable `shipment_id` FK and `order_tracking_events_shipment_event_ts_idx`).
- `Modules/Order/app/Enums/ShipmentStatus.php`, `Modules/Order/app/Models/Shipment.php` (uuid boot,
  returned-row immutability guards, `TERMINAL_STATUSES`, external-booking constants, single transition DAG)
  and `Modules/Order/app/Models/OrderTrackingEvent.php`.
- `Modules/Order/app/Services/ShipmentService.php`: the shim surface — `list`, `find`, `findByUuid`,
  `findByTrackingNumber`, `create`, `update`, `updateStatus`, `recordOrderStatusChange`, the order-mirror
  aggregate (`syncOrderMirror` and its precedence/ETA rules) and `maybeCompleteOrder`.
- `Modules/Order/app/Events/ShipmentStatusChanged.php` (`ShouldDispatchAfterCommit`, `forTransition`).
- `Modules/Order/app/Http/Controllers/ShipmentController.php` (legacy shim, verbatim response shapes),
  `Modules/Order/app/Http/Controllers/Admin/AdminShipmentController.php` (order shipment show/update-status
  with the legacy `success`/`message`/`data` envelope), `Modules/Order/app/Http/Controllers/Admin/OrderCancellationController.php`,
  `ShipmentResource`, the three shipment requests, `BatchCommandRequest`.
- `OrderTransitionService::cancelByStaff()` — the legacy one-liner over `execute()` with an audit reason.
- Routes in `Modules/Order/routes/api.php` (same URLs, verbs, middleware, names and `whereUuid`/`whereNumber`).

## Deviations (numbered)

1. `shipments.fulfillment_id` and `shipments.packing_task_id` are plain nullable integers without foreign
   keys: the `fulfillments` / `packing_tasks` tables are not ported. The MySQL `active_fulfillment_id`
   backstop is still created verbatim; it stays inert while every row has a null fulfillment.
2. The `Shipment` model drops `fulfillment()` and `packingTask()`; `cancelledBy()` targets
   `Modules\Users\Models\User`.
3. `ShipmentService` carries the shim surface only. Not ported because their surface has no v2 ticket:
   `createForFulfillment`, `bulkCreateForFulfillments`, `bulkDispatch`, `bulkDeliver`, `dispatch`,
   `markDelivered`, `cancelShipment`, `reconcileExternalBookingResult`, the provider assignment snapshot
   (`ProviderAssignmentService`), the shipping outbox and the `FulfillmentTransition` /
   `FulfillmentOrderSyncService` calls. The `admin/fulfillments/*`, `admin/shipments/*` and
   `admin/shipping-outbox/*` route families are outside this ticket's route list.
4. Because assignment is stripped, `create()` never writes `provider_code`, `provider_mode`,
   `mapping_version`, `provider_service_level`, `provider_override`, `awb_created_at` or
   `provider_shipment_id`: in legacy those values only ever came from the assigning gateway, and client
   input could never forge them. The columns stay in the schema.
5. `create()`'s fulfillment branch (fulfillment must exist, be creatable, carry no active shipment, and pass
   the warehouse-workflow gate) is stripped for the same reason: there is no fulfillment model, and
   `CreateShipmentRequest` never accepted `fulfillment_id`.
6. `updateStatus()` keeps the lock order (order row first, then shipment), the transition DAG refusal and the
   mirror sync, but does not call `FulfillmentOrderSyncService::announce()` (deviation 3).
7. `ShipmentStatusChanged` is dispatched with the legacy payload and after-commit contract, but has no
   listeners: the notification recorder and the Tamara capture listeners belong to the carrier/notification
   phases that are not ported.
8. `POST admin/orders/{orderId}/cancel` keeps the legacy fail-closed warehouse scope: an actor without
   `manage-warehouse` whose order has no non-cancelled fulfillments is refused (403). In v2 every order has
   no fulfillment rows yet, so the response's `fulfillments` array is always empty and the cascade stays
   behind `OrderTransitionConsequences::fulfillmentsCancelled()` (already a no-op in v2, see B8d2b2).
9. `DELETE admin/orders/{orderId}/guest-tracking` (guest-tracking revoke, `routes/api.php` 386-391) moves to
   B8h: it needs `GuestOrderTokenService`, the guest-identity layer that ticket ports. Recorded here so the
   route is not lost; the `B8-plan.md` B8g row lists it.
10. `order_tracking_events` is created here rather than in B8h because the shipment timeline writer is its
    first writer; B8h's guest-tracking reads reuse it.
11. Mechanical, no behaviour change: the three controllers' constructor permission middleware is registered
    per route instead (the v2 convention since K6c S35), so the same gate applies to the same methods.
12. The legacy `ShipmentController::trackShipment()` method has no live route (its route line is commented
    out at `routes/api.php` 421) and is not ported.

## Tests

`tests/Feature/Order/ShipmentShimTest.php`, `tests/Feature/Order/AdminOrderShipmentTest.php`,
`tests/Feature/Order/OrderCancellationTest.php`.
