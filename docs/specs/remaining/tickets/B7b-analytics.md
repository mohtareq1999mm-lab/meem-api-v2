# B7b — admin analytics and CSV exports

Part of #133 (B7 dashboard and analytics). Legacy sources, all read in full at port time:

- `app/Http/Controllers/Api/Admin/AnalyticsController.php` (163 lines)
- `app/Services/Analytics/OrderAnalyticsService.php` (398 lines)
- `app/Http/Controllers/Api/Admin/AnalyticsExportController.php` (88 lines)
- `app/Services/Analytics/AnalyticsExportService.php` (141 lines)
- routes: `packages/marvel/src/Rest/Routes.php` lines 446-450 (analytics) and 516-520 (exports)

The multivendor `Marvel\Http\Controllers\AnalyticsController` (836 lines) is **not** ported: it is the
shop/vendor analytics surface (shops, vendors, `shop_id`, parent/child order revenue) and the owner excluded
Shops from the port. The dashboard route group imports the Admin controller, not that one.

## What was ported

`Modules\Order\Services\Analytics\OrderAnalyticsService` — verbatim: `getDashboardOverview()`,
`getTimeSeries()` (orders / revenue / avg_order_value with the hour|day|week|month `DATE_FORMAT` granularities),
`getTopCustomers()`, `getCustomerSegmentation()`, `clearCache()`, and the private metric builders
(`getOrderMetrics`, `getRevenueMetrics`, `getPerformanceMetrics`, `getCustomerMetrics`, `getNotificationMetrics`)
with their cache keys (`analytics:dashboard:overview:{period}`, `analytics:timeseries:{metric}:{period}:{granularity}`,
`analytics:top_customers:{limit}`, `analytics:customer_segmentation`) and the 300s TTL. The financial contract is
kept: revenue buckets per `currency_code`, `mixed_currencies` flag, NULL currency → `UNKNOWN` in the time series.

`Modules\Order\Http\Controllers\AnalyticsController` — verbatim: `dashboard`, `timeSeries` (validation
`metric` required, `period`/`granularity` constrained), `topCustomers` (limit clamped 1..100),
`customerSegmentation`, `performance` (SLA view probe + bottleneck scan), `clearCache`, plus the legacy
`authorizeAdmin()` fallback chain and `getPeriodStart()`.

`Modules\Order\Services\Analytics\AnalyticsExportService` — verbatim: `exportOrders()`,
`exportCustomerLTV()` (view with a direct-query fallback), `exportPerformanceMetrics()`, and `generateCSV()`
including the `league/csv` branch. **league/csv is not installed in v2**, so the legacy native `fputcsv` fallback
is the branch that actually runs; the `class_exists()` guard is kept verbatim so the file matches legacy exactly.

`Modules\Order\Http\Controllers\AnalyticsExportController` — verbatim: the three export actions with their
validation (`date_from` required, `date_to` after it) and `response()->download(...)->deleteFileAfterSend(true)`.

## Routes

`Modules/Order/routes/api.php`:

- `v1/dashboard/{time-series,top-customers,customer-segmentation,performance}` (GET) and
  `v1/dashboard/clear-cache` (POST) inside the existing B7a dashboard group (`auth:sanctum`,
  `throttle:analytics`, `permission:view-analytics`, `lang`), with the legacy route names
  `api.admin.analytics.{time-series,top-customers,segmentation,performance,clear-cache}`.
- `v1/admin/analytics/export/{orders,customer-ltv,performance}` (POST) behind `api`, `auth:sanctum`,
  `throttle:admin`, `permission:export-analytics`, with the legacy names
  `api.admin.analytics.export.{orders,ltv,performance}`.

`throttle:admin` is used exactly as legacy does. Legacy left the `admin` limiter definition commented out (like
`analytics` and `payment-callback`), and the other v2 modules that already carry `throttle:admin` (Access, Audit)
ship the same way, so this ticket does not register it — registering it would silently start throttling unrelated
admin routes.

## Deviations

- **D1** — namespace/module placement: `App\Services\Analytics\*` → `Modules\Order\Services\Analytics\*`,
  `App\Http\Controllers\Api\Admin\*` → `Modules\Order\Http\Controllers\*`, `Marvel\Traits\ApiResponse` →
  `App\Traits\ApiResponse`, `App\Http\Controllers\Controller` → `Illuminate\Routing\Controller`.
- **D2** — both legacy controllers call `$this->middleware(['auth:sanctum'])` in the constructor, which Laravel 11+
  removed. The route groups already carry `auth:sanctum`, so the calls are dropped; authorization behavior is
  unchanged.
- **D3** — `AnalyticsController::dashboard()` (the period-based overview) is ported with the rest of the class but
  is not routed: legacy does not route it either (no route references that action).
- **D4** — the `order_performance_metrics` and `customer_lifetime_value` views and the `order_notifications` table
  do not exist in v2. The ported code is defensive by design (`hasView()`/`hasTable()` probes) and answers the
  documented empty shapes, exactly as legacy does on a database without those objects.

## Tests

`tests/Feature/Analytics/AnalyticsEndpointsTest.php` (prefix `anl`): the time-series envelope plus its 422 on a
missing metric, top customers, segmentation, the performance empty-shape fallback, clear-cache, the
`view-analytics` gate (403), and the three CSV exports with their date-window validation.
