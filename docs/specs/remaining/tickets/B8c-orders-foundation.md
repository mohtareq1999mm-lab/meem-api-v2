# B8c — Orders foundation (schema + models)

Part of #134 (B8 orders, cart, refunds, invoices, shipments). No routes in this ticket: it lays the
`orders` data model the rest of B8 (and B9 fulfillment, B10 finance) build on.

## Legacy surface (verbatim)

Schema only. `orders`, `order_products`, `transactions` come from
`packages/marvel/database/migrations/2020_06_02_051901_create_marvel_tables.php` (orders 179-217,
order_products 219-240, transactions 241-259) and are then altered by 24 later migrations, all read at
port time and listed with the reconstructed final column set in `B8-plan.md`:
2026_07_08_141643, 2026_07_11_000001, 2026_07_14_103540, 2026_07_27_081603, 2026_07_28_000007,
2026_08_10_000004, 2026_08_11_000001, 2026_08_11_000003, 2026_08_23_120100, 2026_08_23_130000,
2026_08_26_100001, 2026_08_31_120000, 2026_08_31_130000, 2026_09_08_000002, 2026_09_08_000003,
2026_09_09_000001, 2026_09_11_000001, 2026_09_21_074300, 2026_09_21_121356, 2026_09_22_000001,
2026_09_23_000006, 2026_09_28_000002, 2026_09_29_000001, 2026_09_30_000002, 2026_09_30_000003,
2026_10_02_000001, 2026_10_02_000002, 2026_10_04_000001, 2026_10_15_000002, 2026_11_11_000001,
2026_11_23_200000.

Models read in full at port time: `packages/marvel/src/Database/Models/Order.php` (469),
`OrderProduct.php` (74), `Transaction.php`, `app/Models/OrderStatusHistory.php`,
`app/Models/OrderFlow/OrderFlowValue.php`.

## Ported

- `Modules/Order/database/migrations/2026_12_06_000007_create_order_tables.php`: `orders`,
  `order_products`, `transactions`, `order_status_history`, `order_flow_values` with the legacy FINAL
  column set (the tax columns are the direct-rate ones from 2026_09_09, not the tax-class pair that
  migration dropped), the legacy indexes, the one-pending-order-per-user unique constraint (partial
  index on sqlite/pgsql; generated `pending_user_id` column on MySQL, exactly as 2026_08_31_130000 /
  2026_09_26_000001) and the matching per-guest constraint from 2026_11_11_000001.
- Models `Order`, `OrderProduct`, `Transaction`, `OrderStatusHistory`, `OrderFlowValue`, including the
  legacy model behaviour: global `created_at desc` scope, `ORD-%08d` order-number accessor plus the
  `created` backstop that persists it, the `creating` hook that assigns the active flow and stage from
  `shipping_type` (delegating to `OrderFlowService`), `saving` rejection of a non-null `cod_fee`, the
  derived `payment_status` accessor (newest transaction, else status), `recordStatusChange`, the
  `forUser/scheduled/fast/delivery/pickup` scopes and `Transaction`'s uuid boot hook.
- `docs/specs/remaining/tickets/B8-plan.md`: the reconstructed final schema and the split of the rest of
  B8 into tickets.
- Tests `tests/Feature/Order/OrderFoundationTest.php` (8 tests, 42 assertions): table/column presence,
  flow + stage assignment and order-number derivation, `cod_fee` rejection, one-pending-order-per-user,
  payment-status derivation, immutable status history, legacy scopes and default ordering, line and
  transaction relations.

## Deviations (numbered)

1. Relations whose target domain is not ported yet are deferred: `guest()` (guest identities, B8h),
   `digitalEntitlements()`, `invoices()`/`latestInvoice()` (B8f) and `fulfillments()` (B9).
2. The `saving` hook keeps the `cod_fee` rejection but the `shipping_breakdown` normalisation and
   validation against order totals (`ShippingBreakdownService::build`/`validateAgainstOrder`) lands with
   the shipments ticket; until then only the object-shape guard runs.
3. `transactions` is ported schema-only: the payment-attempt columns added by later payment migrations
   (`idempotency_key`, `attempt_state`, `dispatch_reference`, `capture_state`, `capture_attempted_at`)
   and every writer belong to the payment tickets. `invoice_id` stays a plain nullable integer until the
   invoices ticket creates that table.
4. The guest columns on `orders` (guest link, tracking/cancellation token hashes and timestamps) exist
   from the start, but the `guest_identities` foreign key and the guest-order behaviour land with the
   guest-checkout ticket, which creates that table.
5. `orders.status` is a Laravel enum column built from `OrderFlowService::ALL_STATUS_CODES` (MySQL ENUM
   parity) rather than the legacy sequence of raw `ALTER ... MODIFY` statements; the catalog table stays
   the source of truth and the code list is the same 22 values.
6. The legacy `creating` hook's `orderFlowColumnsAvailable()` guard is dropped: the flow columns and
   tables exist from this migration onward, so the guard can never be false in v2.
7. `order_status_history` immutability is enforced in the model (`updating`/`deleting` return false),
   matching legacy; there is no database trigger.
8. The legacy `Marvel\Enums\PaymentStatus` constants are mirrored as `Order::PAYMENT_STATUS_*` so the
   orders foundation does not depend on the payment enum, which arrives with the payment tickets.
