# B8b — Order statuses catalog, order flows and flow inputs

Part of #134 (B8 orders, cart, refunds, invoices, shipments).

## Legacy surface (verbatim)

`packages/marvel/src/Rest/Routes.php` lines 550-566 — 12 admin routes, middleware `auth:sanctum`, `lang`,
constructor-level `permission:` gates in the legacy controllers:

| Method | URL | Controller action | Permission |
| --- | --- | --- | --- |
| GET | api/v1/admin/order-statuses | OrderStatusCatalogController@index | order-statuses.index |
| GET | api/v1/admin/order-statuses/{id} (`whereNumber`) | OrderStatusCatalogController@show | order-statuses.show |
| PUT | api/v1/admin/order-statuses/{id} (`whereNumber`) | OrderStatusCatalogController@update | order-statuses.update |
| GET | api/v1/admin/order-flows | OrderFlowController@index | order-flows.index |
| POST | api/v1/admin/order-flows | OrderFlowController@store | order-flows.create |
| GET | api/v1/admin/order-flows/{id} (`whereNumber`) | OrderFlowController@show | order-flows.show |
| PUT | api/v1/admin/order-flows/{id} (`whereNumber`) | OrderFlowController@update | order-flows.update |
| GET | api/v1/admin/order-flows/{flowId}/inputs (`whereNumber`) | FlowInputController@index | order-flows.inputs.index |
| POST | api/v1/admin/order-flows/{flowId}/inputs (`whereNumber`) | FlowInputController@store | order-flows.inputs.create |
| PUT | api/v1/admin/order-flow-inputs/{id} (`whereNumber`) | FlowInputController@update | order-flow-inputs.update |
| DELETE | api/v1/admin/order-flow-inputs/{id} (`whereNumber`) | FlowInputController@destroy | order-flow-inputs.delete |

`routes/api.php` lines 141 and 144 — 2 public discovery routes inside `Route::prefix('v1/general')` + `['api','throttle:public-api']`:

| Method | URL | Controller action |
| --- | --- | --- |
| GET | api/v1/general/order-flows/available | Api\General\FlowDefinitionController@available |
| GET | api/v1/general/order-flows/by-shipping-type/{shippingType} | Api\General\FlowDefinitionController@byShippingType |

Files read in full at port time: `app/Http/Controllers/Api/Admin/OrderStatusCatalogController.php`,
`app/Http/Controllers/Api/Admin/OrderFlowController.php`, `app/Http/Controllers/Api/Admin/FlowInputController.php`,
`app/Http/Controllers/Api/General/FlowDefinitionController.php`, `app/Models/OrderFlow/OrderStatus.php`,
`app/Models/OrderFlow/OrderFlow.php`, `app/Models/OrderFlow/FlowInput.php`, `app/Http/Resources/OrderStatusResource.php`,
`app/Http/Resources/OrderFlowResource.php`, `app/Http/Resources/FlowInputResource.php`,
`app/Http/Resources/AvailableOrderFlowResource.php`, `app/Http/Requests/Admin/OrderStatusCatalogUpdateRequest.php`,
`app/Http/Requests/Admin/OrderFlowUpsertRequest.php`, `app/Http/Requests/Admin/FlowInputUpsertRequest.php`,
`app/Http/Requests/Admin/FlowInputBulkStoreRequest.php`, `app/Services/OrderFlow/OrderFlowService.php`,
`app/Support/LocalizedName.php`, `resources/lang/{en,ar}/checkout.php`, migrations `2026_09_28_000001_create_order_statuses_table`,
`2026_09_30_000001_create_order_flows_tables`, `2026_10_01_*` (JSON names), `2026_10_12_*` (flow/status ordering + defaults).

## Ported

- `app/Support/LocalizedName.php` — the shared `{en, ar}` normalizer used by every request that accepts either a plain string
  or a localized array (legacy `App\Support\LocalizedName`, unchanged semantics).
- Migration `2026_12_06_000006_create_order_flow_tables.php` — `order_statuses`, `order_flows`, `order_flow_statuses`,
  `flow_inputs`, plus the 22-status catalog and the two seeded flows (`local`, `international`) from the legacy seeders.
- Models `OrderStatus`, `OrderFlow`, `OrderFlowStatus`, `FlowInput` (JSON-cast `name`/`label`, `sort_order` ordering, relations).
- `Modules\Order\Services\OrderFlowService` — the definition half: seeding, `TERMINAL_STATUSES`/`ALL_STATUS_CODES`,
  `resolveFlowForShippingType`, `resolveCheckoutFlow`, `validateFlowStatuses`, `validateFlowInputDefinition`,
  `targetStatusPermission`.
- Requests `OrderStatusCatalogUpdateRequest`, `OrderFlowUpsertRequest`, `FlowInputUpsertRequest`, `FlowInputBulkStoreRequest`;
  resources `OrderStatusResource`, `OrderFlowResource`, `AvailableOrderFlowResource`, `FlowInputResource`;
  controllers `OrderStatusCatalogController`, `OrderFlowController`, `FlowInputController`, `FlowDefinitionController`.
- `lang/en/checkout.php` + `lang/ar/checkout.php` with the flow/input message keys the legacy controllers throw.
- Tests `tests/Feature/Order/OrderFlowRoutesTest.php` (12 tests, 86 assertions): auth + permission gates on all 12 admin routes,
  status catalog list/filter/show/update, flow list/store/show/update, single-default enforcement, last-active-flow guard,
  bulk input creation (ordering, intra-request duplicate, existing-key collision), input update/destroy with immutable key,
  and both public discovery routes (sanitized payload, shipping-type resolution, unknown type 422).

## Deviations (numbered)

1. The in-flight guards that read the `orders` table (status deactivation while orders sit in that status, flow-status removal while
   orders use it, changing a required input while orders exist) are dormant behind `Schema::hasColumn('orders', ...)` until the
   orders ticket creates the table; the guards' code paths and messages are already in place.
2. `OrderFlowService` is ported as its definition half only. Transition authority (`userCanTransitionTo`, `allowsFlowTransition`,
   `assignFlowToOrder`, flow value validation/persistence, `syncTargetStatusPermissions`, `activeInputs`, `requiredInputsFor`)
   lands with the orders + statuses transition ticket, which is the first consumer of the `orders` table.
3. `order_flows.shipping_type` carries no unique index (the legacy 2026-10-12 migration replaced the original unique with a plain
   index to allow several flows per shipping type), and `name` is JSON from the start — the 2026-10-01 conversion is folded into
   the consolidated CREATE.
4. The four legacy migrations are consolidated into one `2026_12_06_000006_create_order_flow_tables` migration.
5. `lang/{en,ar}/checkout.php` carry only the flow/input keys this ticket needs; the rest of the legacy checkout file arrives with
   the checkout ticket.
6. Route-level `permission:` middleware replaces the legacy controllers' constructor `->middleware()` calls; behaviour is identical
   (403 for a missing permission, 401 unauthenticated).
7. In-flight guard queries use `DB::table('orders')` instead of the `Order` model, because the model does not exist until the
   orders ticket.
