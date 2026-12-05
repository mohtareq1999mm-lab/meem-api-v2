# B8d2a — Dynamic flow-input validation + persistence (domain only)

Part of #134 (B8 orders). No HTTP surface: this is the validation half the status-transition writer needs.

## Legacy surface

| Layer | Legacy file | Lines |
| --- | --- | --- |
| Validator | `app/Services/OrderFlow/FlowInputValidator.php` | 1-230 (all) |
| Exception | `app/Exceptions/FlowInputValidationException.php` | 1-34 (all) |
| Flow authority | `app/Services/OrderFlow/OrderFlowService.php` | `activeInputs`, `requiredInputsFor`, `validateFlowValues`, `FLOW_VALUE_ORDER_COLUMNS`, `persistValidatedValues` |
| Model contract | `app/Models/OrderFlow/FlowInput.php` | `isRequiredInContext` (109-116), `TYPES`, `SOURCES` |

Both files were read in full at port time. The v2 `FlowInput` model already carried the identical
`isRequiredInContext` contract from B8b, so no model change was needed.

## Ported

- `Modules\Order\Exceptions\FlowInputValidationException` — per-key error bag, extends
  `InvalidArgumentException` so every legacy catch site that treats it as a 422 keeps working.
- `Modules\Order\Services\FlowInputValidator` — the full validator: unknown keys fail, inactive inputs are
  ignored (neither validated nor persisted), required-in-context check, per-type rules
  (text/number/boolean/date/select/multi_select), source visibility against active
  countries/governorates/warehouses/pickup locations, option allow-lists, text min/max/pattern, number
  min/max, and type normalization (`number` cast, `boolean` via `filter_var`, `multi_select` re-indexed,
  sourced `select` cast to int).
- `Modules\Order\Services\OrderFlowService` gains `activeInputs`, `requiredInputsFor`,
  `validateFlowValues` (thin delegation, so callers depend on the flow authority) and
  `persistValidatedValues` plus the `FLOW_VALUE_ORDER_COLUMNS` map
  (`from_country`→`origin_country_id`, `to_country`→`destination_country_id`,
  `customs_reference`→`customs_reference`).
- `lang/{en,ar}/checkout.php`: the `flow_input_*` message family, `invalid_flow_transition`,
  `status_batch_updated` / `status_batch_partial` and `flow_values_unknown_order` (exact legacy strings;
  the batch and transition keys are consumed by B8d2b).
- Tests `tests/Feature/Order/FlowInputValidationTest.php` (12 tests, 38 assertions).

## Persistence contract (kept verbatim)

`persistValidatedValues` writes the business copy to the order row only for the three mapped keys and
snapshots EVERY validated value to `order_flow_values` as `{"value": <value>}` under
`(order_id, input_key, context)` via `updateOrCreate`, so a re-submitted context overwrites the audit row
instead of appending. It runs inside the caller's transaction and never commits. `governorate`, `address`,
`pickup` and `warehouse` keys deliberately do not write to the orders row: they reuse their existing
checkout columns.

## Deviations (numbered)

1. No routes in this ticket. The validator is dead code until B8d2b's `OrderTransitionService` calls it
   from the transition pipeline; it is split out because it is a self-contained domain port and the
   transition writer is large.
2. `sourceAllowed()` has no shop arm. The legacy validator's row-level hook was never populated, and shops
   are excluded from the port entirely (owner decision, ADR 0039 era).
3. `Warehouse` is `Modules\Warehouse\Models\Warehouse` with the same `status = 'active'` filter the legacy
   `App\Models\Fulfillment\Warehouse` used; `Country`/`Governorate` are `Modules\Geo`, `PickupLocation` is
   `Modules\Shipping`.
4. The legacy `@preg_match($rules['pattern'], '')` guard (invalid regex ⇒ rule silently skipped) is kept
   as-is; a malformed admin pattern must not 500 a customer request.
5. `persistValidatedValues` keeps the legacy availability guards (`orderFlowColumnsAvailable()`,
   `tablesAvailable()`, `Schema::hasTable('order_flow_values')`) even though the v2 migrations always create
   these tables, so the method is safe in partial-schema contexts (migration ordering, tests).
6. `OrderFlowService::validateFlowValues` is a delegation to `FlowInputValidator` exactly as legacy: the
   flow authority stays the single entry point, the validator stays testable on its own.
