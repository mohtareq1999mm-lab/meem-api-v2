# B7a — dashboard (16 read-only endpoints)

Part of #133 (B7 dashboard and analytics). Legacy sources, all read in full at port time:

- `app/Http/Controllers/Api/General/DashboardController.php` (315 lines)
- `app/Services/Dashboard/DashboardService.php` (1216 lines)
- routes: `packages/marvel/src/Rest/Routes.php` lines 429-445

## What was ported

`Modules\Order\Services\Dashboard\DashboardService` — verbatim, including every cache key (`dashboard_overview`,
`dashboard_revenue`, `dashboard_order_stats`, `dashboard_recent_orders_{limit}`, `dashboard_top_products_{limit}`,
`dashboard_category_stats`, `dashboard_low_stock_{limit}`, `dashboard_sales_analytics`,
`dashboard_customer_analytics`, `dashboard_product_analytics`, `dashboard_order_analytics`,
`dashboard_category_analytics`, `dashboard_coupon_analytics`, `dashboard_cart_analytics`,
`dashboard_finance_analytics`; reconciliation is uncached) and every bucket helper:

- `BASE_REVENUE_RAW` = `COALESCE(converted_total_price, total_price)`, never a raw SUM across currencies.
- `revenueByCurrency()` (NULL → `BASE` for backward compatibility), `revenueByBaseCurrency()` (NULL → `UNKNOWN`),
  `revenueCurrencyContext()` (`revenue_currency`, `revenue_by_base_currency`, `mixed_base_eras`).
- `refundByCurrency()`, `refundCurrencyContext()` (`refund_by_currency`, `gateway_refund_by_currency`,
  `mixed_refund_currencies`), `gatewayRefundByCurrency()` reading each transaction's `gateway_response._refunds`
  ledger in the transaction's own currency.
- `dateFormat()` (MySQL-only `DATE_FORMAT`/`YEARWEEK`, as legacy documents), `percentageChange()`,
  `getDigitalAnalytics()` (counts only — no license secrets, no PII), `getReconciliationSummary()`.

`Modules\Order\Http\Controllers\DashboardController` — verbatim: each method caches through `HasCache::remember()`
under `FrontendResource::DASHBOARD` with `md5($request->fullUrl())`, answers the legacy envelope
(`success`/`message`/`data`), and its local `errorResponse()` keeps the 409 + `DASHBOARD.DATABASE_ERROR` contract
for `QueryException`.

Routes (`Modules/Order/routes/api.php`): `v1/dashboard/{overview,revenue,order-stats,recent-orders,top-products,
category-stats,low-stock,sales,customers,products,orders,categories,coupons,cart,finance,reconciliation}` behind
`api`, `auth:sanctum`, `throttle:analytics`, `permission:view-analytics`, `lang`.

## Supporting additions

- `app/Models/DigitalDownloadLog.php` and `database/migrations/2026_12_06_000060_create_digital_download_logs_table.php`
  — copied from legacy (`app/Models/DigitalDownloadLog.php`, migration `2026_08_23_120500`): the digital analytics
  block counts download rows and the table did not exist in v2 yet. Nothing writes to it until the digital
  download-logging feature is ported; the counts read zero.
- `Modules\Users\Models\User::orders()` — legacy `packages/marvel/src/Database/Models/User.php` lines 176-179.
  Customer analytics use `withCount(['orders' => ...])` and `whereHas('orders')`, which need the relation.
- `RateLimiter::for('analytics')` — legacy `AppServiceProvider` documents 60/minute per user (IP fallback) with a
  JSON 429 body but leaves the definition commented out, so `throttle:analytics` resolved to nothing. Registered
  with the documented budget and body so the dashboard actually throttles (deviation D3).

## Deviations

- **D1** — `getLowStockProducts()` drops the legacy `Product::with('type')` eager load: v2 models the
  physical/digital split with the `type` column and the `physical()`/`digital()` scopes, and has no `type`
  relation to embed. Filtering and columns are otherwise identical.
- **D2** — legacy imports `Marvel\Database\Models\{Order,Product,Transaction,User}` and
  `App\Models\PaymentReconciliationResult`; v2 uses `Modules\Order\Models\Order`, `Modules\Product\Models\Product`,
  `Modules\Order\Models\Transaction`, `Modules\Users\Models\User`, `Modules\Order\Models\PaymentReconciliationResult`
  and `Modules\Currency\Services\CurrencyService::getBaseCode()`.
- **D3** — the analytics rate limiter is now registered (see above).
- **D5** — legacy ran MySQL with `'strict' => false`, which disables ONLY_FULL_GROUP_BY. v2 keeps strict mode
  (CI is MySQL 8.4 strict), and `Modules\Order\Models\Order` carries a default `order` global scope
  (`orderBy('created_at', 'desc')`), so every grouped/aggregate Order query in the service clears that scope with
  `withoutGlobalScope('order')` — otherwise MySQL rejects `ORDER BY created_at` in a grouped statement. Ordering is
  irrelevant to these aggregates and each query keeps its own explicit `orderBy`, so the payloads are unchanged.
  CI caught this; the local sqlite run tolerated the stale ordering.
- **D4** — `dateFormat()` stays MySQL-only. Local sqlite runs cannot execute `DATE_FORMAT`/`YEARWEEK`; the tests
  skip the three date-bucketed endpoints off MySQL and CI (MySQL 8.4) covers them.

## Tests

`tests/Feature/Dashboard/DashboardEndpointsTest.php` (prefix `dash`): the overview envelope and keys, the five
canonical order-status buckets, the reconciliation summary, the `view-analytics` gate (403 without it), and a
sweep of all 16 routes asserting 200 + `success: true` (the date-bucketed three only on MySQL).

Local: `tests/Feature/Dashboard` + `tests/Feature/Order` — 251 tests, no failures. Cold PHPStan clean with one
scoped ignore block (dynamic select aliases); Pint clean.
