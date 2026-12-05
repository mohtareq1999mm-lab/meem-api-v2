# B8d1 — Per-order available status transitions (read-only)

Part of #134 (B8 orders). Legacy: `packages/marvel/src/Rest/Routes.php` line 216.

## Legacy surface (verbatim)

| Method | URL | Controller action | Middleware |
| --- | --- | --- | --- |
| GET | api/v1/admin/orders/{id}/statuses (`whereNumber`) | Api\General\OrderStatusOptionsController@index | `api`, `auth:sanctum`, `throttle:admin`, plus the controller's own `auth:sanctum` |

Files read in full at port time: `app/Http/Controllers/Api/General/OrderStatusOptionsController.php` (241),
`app/Http/Resources/OrderStatusOptionsResource.php` (99), `app/Services/OrderFlow/OrderFlowService.php` lines
300-600 (the transition half: `userCanTransitionTo`, `assertUserCanTransitionTo`, `statusIdForCode`,
`allowsFlowTransition`, `flowlessAdvisoryTargets`, plus the ordering helpers `orderedStatuses`, `firstStatus`,
`nextStatus`), `app/Support/LocalizedName.php`.

## Ported

- `Modules\Order\Services\OrderFlowService` gains the read half of the transition authority:
  `orderedStatuses`, `firstStatus`, `nextStatus`, `statusIdForCode`, `userCanTransitionTo`,
  `assertUserCanTransitionTo`, `allowsFlowTransition` (with the supervised exits for
  completed/cancelled/failed_delivery/returned) and the static `flowlessAdvisoryTargets` map.
- `Modules\Order\Http\Resources\OrderStatusOptionsResource` (payload/candidate builders, `allowed` is the
  AND of flow validity and actor permission).
- `Modules\Order\Http\Controllers\OrderStatusOptionsController` + the route
  `GET api/v1/admin/orders/{id}/statuses` (`api.admin.orders.statuses`).
- `lang/{en,ar}/checkout.php`: `flow_not_configured` and `status_target_forbidden`, needed by the new
  flow-service helpers (exact legacy strings).
- Tests `tests/Feature/Order/OrderStatusOptionsTest.php` (6 tests, 36 assertions): auth gate, 404 for an
  unknown order, 403 for an unrelated caller, owner read shape (current stage + flow + full candidate
  list from the local flow), flow-validity x granular-permission intersection, inactive status and
  required-input surfacing, and advising from the current stage rather than from `pending`.

## Deviations (numbered)

1. The transition authority that mutates orders (`transitionTo`, flow-input validation/persistence, payment
   guards, status history, side effects) is NOT in this ticket. It lands in B8d2 together with
   `OrderTransitionService`, `OrderStatusBatchService` and the two PATCH endpoints. This ticket is the
   read-only advisory surface only, exactly as the legacy controller is.
2. The flow-less advisory branch is unreachable in v2: `orders.flow_id` and `orders.current_status_id` are
   NOT NULL from the orders foundation, so every order has a flow. `flowlessAdvisoryTargets` is ported
   verbatim and the branch is kept as a defensive path only.
3. Sort order is read from the `order_flow_statuses` memberships (typed `OrderFlowStatus` model) instead of
   the raw pivot accessor the legacy controller used. Same values, no behaviour change.
4. The legacy `catalogMap()` / `currentStatusName()` try-catch fallbacks are kept even though the catalog
   tables always exist in v2; they only affect behaviour when the tables are missing.
5. The route gate stays `api` + `auth:sanctum` + `throttle:admin` with no permission middleware, matching
   legacy: authorization is the controller's view-orders/view-order-or-owner check.
6. `Permission::VIEW_ORDERS` / `Permission::VIEW_ORDER` are the existing v2 enum constants (`view-orders`,
   `view-order`), not new permission rows.
