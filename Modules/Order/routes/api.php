<?php

use App\Enums\GuestSurface;
use App\Enums\Permission;
use Illuminate\Support\Facades\Route;
use Modules\Order\Http\Controllers\Admin\AdminShipmentController;
use Modules\Order\Http\Controllers\Admin\GuestTrackingController;
use Modules\Order\Http\Controllers\Admin\OrderCancellationController;
use Modules\Order\Http\Controllers\AdminOrderStatusController;
use Modules\Order\Http\Controllers\AnalyticsController;
use Modules\Order\Http\Controllers\AnalyticsExportController;
use Modules\Order\Http\Controllers\CartController;
use Modules\Order\Http\Controllers\CheckoutCallbackController;
use Modules\Order\Http\Controllers\CheckoutController;
use Modules\Order\Http\Controllers\DashboardController;
use Modules\Order\Http\Controllers\FlowDefinitionController;
use Modules\Order\Http\Controllers\FlowInputController;
use Modules\Order\Http\Controllers\Guest\GuestCartController;
use Modules\Order\Http\Controllers\Guest\GuestCheckoutController;
use Modules\Order\Http\Controllers\Guest\GuestMobileSessionController;
use Modules\Order\Http\Controllers\Guest\GuestOrderController;
use Modules\Order\Http\Controllers\Guest\GuestPublicOrderController;
use Modules\Order\Http\Controllers\Guest\GuestSessionController;
use Modules\Order\Http\Controllers\OrderFlowController;
use Modules\Order\Http\Controllers\OrderStatusBatchController;
use Modules\Order\Http\Controllers\OrderStatusCatalogController;
use Modules\Order\Http\Controllers\OrderStatusOptionsController;
use Modules\Order\Http\Controllers\PaymentWebhookController;
use Modules\Order\Http\Controllers\ShipmentController;
use Modules\Order\Http\Controllers\ShippingWebhookController;

/*
 * B8a cart: legacy packages/marvel/src/Rest/Routes.php lines 418-427 (verbatim URLs, middleware and verbs).
 * The legacy `throttle:cart` limiter (20/min per user or IP) is registered in AppServiceProvider with the
 * same parameters; `lang` is the shared locale middleware.
 */
Route::prefix('v1')->middleware(['auth:sanctum', 'throttle:cart', 'lang'])->group(function () {
    Route::get('cart', [CartController::class, 'index']);
    Route::post('cart', [CartController::class, 'store']);
    Route::get('cart/{id}', [CartController::class, 'show'])->whereNumber('id');
    Route::post('cart/bulk-items', [CartController::class, 'pluckItemsToCart']);
    Route::put('cart/update-item', [CartController::class, 'update']);
    Route::delete('cart/delete-item/{itemId}', [CartController::class, 'deleteItemFromCart']);
    Route::delete('cart/delete-items', [CartController::class, 'destroy']);
});

/*
 * B8b order statuses catalog + order flows + flow inputs:
 * legacy packages/marvel/src/Rest/Routes.php lines 550-566 (verbatim URLs, gates and names).
 */
Route::prefix('v1/admin/order-statuses')->middleware(['api', 'auth:sanctum', 'throttle:admin'])->group(function () {
    Route::get('/', [OrderStatusCatalogController::class, 'index'])->middleware('permission:'.Permission::ORDER_STATUSES_INDEX)->name('api.admin.order-statuses.index');
    Route::get('{id}', [OrderStatusCatalogController::class, 'show'])->whereNumber('id')->middleware('permission:'.Permission::ORDER_STATUSES_SHOW)->name('api.admin.order-statuses.show');
    Route::put('{id}', [OrderStatusCatalogController::class, 'update'])->whereNumber('id')->middleware('permission:'.Permission::ORDER_STATUSES_UPDATE)->name('api.admin.order-statuses.update');
});

Route::prefix('v1/admin/order-flows')->middleware(['api', 'auth:sanctum', 'throttle:admin'])->group(function () {
    Route::get('/', [OrderFlowController::class, 'index'])->middleware('permission:'.Permission::ORDER_FLOWS_INDEX)->name('api.admin.order-flows.index');
    Route::post('/', [OrderFlowController::class, 'store'])->middleware('permission:'.Permission::ORDER_FLOWS_CREATE)->name('api.admin.order-flows.store');
    Route::get('{id}', [OrderFlowController::class, 'show'])->whereNumber('id')->middleware('permission:'.Permission::ORDER_FLOWS_SHOW)->name('api.admin.order-flows.show');
    Route::put('{id}', [OrderFlowController::class, 'update'])->whereNumber('id')->middleware('permission:'.Permission::ORDER_FLOWS_UPDATE)->name('api.admin.order-flows.update');
    // Flow Input definitions (dynamic inputs).
    Route::get('{flowId}/inputs', [FlowInputController::class, 'index'])->whereNumber('flowId')->middleware('permission:'.Permission::ORDER_FLOWS_INPUTS_INDEX)->name('api.admin.order-flows.inputs.index');
    Route::post('{flowId}/inputs', [FlowInputController::class, 'store'])->whereNumber('flowId')->middleware('permission:'.Permission::ORDER_FLOWS_INPUTS_CREATE)->name('api.admin.order-flows.inputs.store');
});

Route::prefix('v1/admin/order-flow-inputs')->middleware(['api', 'lang', 'auth:sanctum', 'throttle:admin'])->group(function () {
    Route::put('{id}', [FlowInputController::class, 'update'])->whereNumber('id')->middleware('permission:'.Permission::ORDER_FLOW_INPUTS_UPDATE)->name('api.admin.order-flow-inputs.update');
    Route::delete('{id}', [FlowInputController::class, 'destroy'])->whereNumber('id')->middleware('permission:'.Permission::ORDER_FLOW_INPUTS_DELETE)->name('api.admin.order-flow-inputs.destroy');
});

/*
 * B8d per-order available transitions (legacy packages/marvel/src/Rest/Routes.php line 216).
 * The legacy gate is auth only; the controller enforces view-orders/view-order or ownership.
 */
Route::prefix('v1/admin/orders')->middleware(['api', 'auth:sanctum', 'throttle:admin'])->group(function () {
    Route::get('{id}/statuses', [OrderStatusOptionsController::class, 'index'])->whereNumber('id')->name('api.admin.orders.statuses');

    // B8d2c status mutation (legacy packages/marvel/src/Rest/Routes.php lines 208-215): the batch endpoint
    // takes one or many ids, the per-order endpoint is the single-order adapter over the same orchestrator.
    Route::patch('status', [OrderStatusBatchController::class, 'update'])
        ->middleware('permission:'.Permission::UPDATE_ORDER_STATUS)
        ->name('api.admin.orders.status.batch');
    Route::patch('{id}/status', [AdminOrderStatusController::class, 'update'])
        ->whereNumber('id')
        ->middleware('permission:'.Permission::UPDATE_ORDER_STATUS)
        ->name('api.admin.orders.status');

    /*
     * B8g: legacy admin order shipment compatibility shims (legacy packages/marvel/src/Rest/Routes.php
     * 534-535) and during-fulfillment cancellation (539). Same URLs, verbs, gates and names.
     */
    Route::get('{orderId}/shipment', [AdminShipmentController::class, 'show'])
        ->whereNumber('orderId')
        ->middleware('permission:'.Permission::ORDERS_SHIPMENT_SHOW)
        ->name('api.admin.orders.shipment.show');
    Route::post('{orderId}/shipment/update-status', [AdminShipmentController::class, 'updateStatus'])
        ->whereNumber('orderId')
        ->middleware('permission:'.Permission::ORDERS_SHIPMENT_UPDATE_STATUS)
        ->name('api.admin.orders.shipment.update-status');
    Route::post('{orderId}/cancel', [OrderCancellationController::class, 'cancel'])
        ->whereNumber('orderId')
        ->middleware('permission:'.Permission::ORDER_CANCEL_DURING_FULFILLMENT)
        ->name('api.admin.orders.cancel');

    // B8h3: guest public-tracking revocation (legacy routes/api.php 386-390). Invalidates the hash, so an
    // already-shared link stops working; the guest session can never resurrect it.
    Route::delete('{orderId}/guest-tracking', [GuestTrackingController::class, 'revoke'])
        ->whereNumber('orderId')
        ->middleware('permission:'.Permission::UPDATE_ORDER_STATUS)
        ->name('api.admin.orders.guest-tracking.revoke');
});

/*
 * B8g legacy shipment compatibility shims (legacy packages/marvel/src/Rest/Routes.php 491-497): same URLs,
 * verbs and whereUuid/whereNumber constraints. The legacy controller-constructor permission middleware is
 * registered per route here — same effective gate.
 */
Route::prefix('v1/shipments')->middleware(['auth:sanctum', 'lang'])->group(function () {
    Route::get('/', [ShipmentController::class, 'index'])->middleware('permission:'.Permission::VIEW_SHIPMENTS);
    Route::get('uuid/{uuid}', [ShipmentController::class, 'showByUuid'])->whereUuid('uuid')->middleware('permission:'.Permission::VIEW_SHIPMENT);
    Route::get('{id}', [ShipmentController::class, 'show'])->whereNumber('id')->middleware('permission:'.Permission::VIEW_SHIPMENT);
    Route::post('/', [ShipmentController::class, 'store'])->middleware('permission:'.Permission::CREATE_SHIPMENT);
    Route::put('{id}/status', [ShipmentController::class, 'updateStatus'])->whereNumber('id')->middleware('permission:'.Permission::UPDATE_SHIPMENT);
    Route::put('{id}', [ShipmentController::class, 'update'])->whereNumber('id')->middleware('permission:'.Permission::UPDATE_SHIPMENT);
});

/*
 * B8b public flow discovery (legacy routes/api.php lines 141, 144): guest-safe, no auth.
 */
Route::prefix('v1/general')->middleware(['api', 'throttle:public-api'])->group(function () {
    Route::get('order-flows/available', [FlowDefinitionController::class, 'available'])->name('api.order-flows.available');
    Route::get('order-flows/by-shipping-type/{shippingType}', [FlowDefinitionController::class, 'byShippingType'])->name('api.order-flows.by-shipping-type');
});

/*
 * B8h1 guest identity foundation (legacy routes/api.php 181-205): the Origin guard is declared ONCE on the
 * group, and every route declares exactly one GuestSurface case that names its limiter and derives the
 * identity / CSRF / cookie-refresh stack.
 */
Route::prefix('v1/guest')->middleware(['api', 'guest.origin'])->group(function () {
    Route::post('session', [GuestSessionController::class, 'store'])
        ->middleware(GuestSurface::SESSION_OPEN->middleware())
        ->name('api.guest.session');
    Route::delete('session', [GuestSessionController::class, 'destroy'])
        ->middleware(GuestSurface::SESSION_REVOKE->middleware())
        ->name('api.guest.session.revoke');

    // Mobile native clients: opaque Bearer guest tokens, same Guest Identity and same cart business logic
    // (D1/D9). No cookies are issued and no CSRF applies (no ambient cookie credential). Not
    // idempotent-resume: a usable credential presented to store() is rejected 409 (A4).
    Route::post('mobile/session', [GuestMobileSessionController::class, 'store'])
        ->middleware(GuestSurface::MOBILE_SESSION->middleware())
        ->name('api.guest.mobile.session');
    Route::post('mobile/session/rotate', [GuestMobileSessionController::class, 'rotate'])
        ->middleware(GuestSurface::MOBILE_SESSION->middleware())
        ->name('api.guest.mobile.session.rotate');
    Route::delete('mobile/session', [GuestMobileSessionController::class, 'destroy'])
        ->middleware(GuestSurface::MOBILE_SESSION->middleware())
        ->name('api.guest.mobile.session.revoke');

    // Guest cart (B8h2): ownership comes from the verified credential only. Reads resolve lazily with no
    // identity; writes REQUIRE an existing session — a write must never mint one.
    Route::get('cart', [GuestCartController::class, 'show'])
        ->middleware(GuestSurface::CART_READ->middleware())
        ->name('api.guest.cart.show');
    Route::post('cart/items', [GuestCartController::class, 'store'])
        ->middleware(GuestSurface::CART_WRITE->middleware())
        ->name('api.guest.cart.store');
    Route::put('cart/items', [GuestCartController::class, 'update'])
        ->middleware(GuestSurface::CART_WRITE->middleware())
        ->name('api.guest.cart.update');
    Route::delete('cart/items/{itemId}', [GuestCartController::class, 'destroyItem'])
        ->whereNumber('itemId')
        ->middleware(GuestSurface::CART_WRITE->middleware())
        ->name('api.guest.cart.item.destroy');
    Route::delete('cart', [GuestCartController::class, 'destroy'])
        ->middleware(GuestSurface::CART_WRITE->middleware())
        ->name('api.guest.cart.destroy');

    // B8h3 public one-way token path: the token is the possession proof, sent in the body (never the URL).
    Route::post('orders/track', [GuestPublicOrderController::class, 'track'])
        ->middleware(GuestSurface::ORDER_TRACK->middleware())
        ->name('api.guest.orders.track');

    // B8h3 session-bound order reads: every lookup is scoped to the verified guest identity (no order IDOR).
    Route::get('orders/{orderId}', [GuestOrderController::class, 'show'])
        ->whereNumber('orderId')
        ->middleware(GuestSurface::ORDER_READ->middleware())
        ->name('api.guest.orders.show');
    Route::post('orders/{orderId}/access-tokens', [GuestOrderController::class, 'accessTokens'])
        ->whereNumber('orderId')
        ->middleware(GuestSurface::ORDER_PAYMENT->middleware())
        ->name('api.guest.orders.access-tokens');

    // Session-bound re-delivery of the tracking link (#80): the owning device only, fresh credential rotated,
    // notifier re-used verbatim.
    Route::post('orders/{orderId}/resend-tracking-link', [GuestOrderController::class, 'resendTrackingLink'])
        ->whereNumber('orderId')
        ->middleware(GuestSurface::ORDER_RESEND->middleware())
        ->name('api.guest.orders.resend-tracking-link');

    // B8i5b: guest checkout - the canonical order path behind GuestCheckoutService.
    Route::post('checkout', [GuestCheckoutController::class, 'checkout'])
        ->middleware(GuestSurface::CHECKOUT->middleware())
        ->name('api.guest.checkout');
});

// B7a dashboard (legacy packages/marvel/src/Rest/Routes.php lines 429-445): 16 read-only dashboard
// endpoints, authenticated, analytics-throttled, gated on view-analytics.
Route::prefix('v1')->middleware(['api', 'auth:sanctum', 'throttle:analytics', 'permission:'.Permission::VIEW_ANALYTICS, 'lang'])->group(function () {
    Route::get('dashboard/overview', [DashboardController::class, 'overview']);
    Route::get('dashboard/revenue', [DashboardController::class, 'revenue']);
    Route::get('dashboard/order-stats', [DashboardController::class, 'orderStats']);
    Route::get('dashboard/recent-orders', [DashboardController::class, 'recentOrders']);
    Route::get('dashboard/top-products', [DashboardController::class, 'topProducts']);
    Route::get('dashboard/category-stats', [DashboardController::class, 'categoryStats']);
    Route::get('dashboard/low-stock', [DashboardController::class, 'lowStock']);
    Route::get('dashboard/sales', [DashboardController::class, 'salesAnalytics']);
    Route::get('dashboard/customers', [DashboardController::class, 'customerAnalytics']);
    Route::get('dashboard/products', [DashboardController::class, 'productAnalytics']);
    Route::get('dashboard/orders', [DashboardController::class, 'orderAnalytics']);
    Route::get('dashboard/categories', [DashboardController::class, 'categoryAnalytics']);
    Route::get('dashboard/coupons', [DashboardController::class, 'couponAnalytics']);
    Route::get('dashboard/cart', [DashboardController::class, 'cartAnalytics']);
    Route::get('dashboard/finance', [DashboardController::class, 'financeAnalytics']);
    Route::get('dashboard/reconciliation', [DashboardController::class, 'reconciliation']);

    // B7b analytics (legacy packages/marvel/src/Rest/Routes.php lines 446-450), same group and guard.
    Route::get('dashboard/time-series', [AnalyticsController::class, 'timeSeries'])->name('api.admin.analytics.time-series');
    Route::get('dashboard/top-customers', [AnalyticsController::class, 'topCustomers'])->name('api.admin.analytics.top-customers');
    Route::get('dashboard/customer-segmentation', [AnalyticsController::class, 'customerSegmentation'])->name('api.admin.analytics.segmentation');
    Route::get('dashboard/performance', [AnalyticsController::class, 'performance'])->name('api.admin.analytics.performance');
    Route::post('dashboard/clear-cache', [AnalyticsController::class, 'clearCache'])->name('api.admin.analytics.clear-cache');
});

// B7b CSV exports (legacy packages/marvel/src/Rest/Routes.php lines 516-520).
Route::prefix('v1/admin/analytics/export')->middleware(['api', 'auth:sanctum', 'throttle:admin', 'permission:'.Permission::EXPORT_ANALYTICS])->group(function () {
    Route::post('orders', [AnalyticsExportController::class, 'exportOrders'])->name('api.admin.analytics.export.orders');
    Route::post('customer-ltv', [AnalyticsExportController::class, 'exportCustomerLTV'])->name('api.admin.analytics.export.ltv');
    Route::post('performance', [AnalyticsExportController::class, 'exportPerformance'])->name('api.admin.analytics.export.performance');
});

// B8i6f payment callbacks (legacy routes/api.php lines 146-147): the gateway's customer redirect.
// Public, GET or POST, throttled separately from the webhooks.
Route::prefix('v1')->middleware(['api', 'throttle:payment-callback'])->group(function () {
    Route::match(['get', 'post'], 'checkout/callback', [CheckoutCallbackController::class, 'checkoutCallback'])->name('api.checkout.callback');
    Route::match(['get', 'post'], 'checkout/error-callback', [CheckoutCallbackController::class, 'checkoutErrorCallback'])->name('api.checkout.errorCallback');
});

// B8i6e3 payment webhooks (legacy routes/api.php lines 148-162): provider-signed, public, throttled.
// MyFatoorah has NO webhook: browser-callback only (see PaymentWebhookController's class docblock for why).
Route::prefix('v1')->middleware(['api', 'throttle:payment-webhook'])->group(function () {
    Route::post('checkout/webhooks/stripe', [PaymentWebhookController::class, 'stripe'])->name('api.checkout.webhooks.stripe');
    Route::post('checkout/webhooks/paypal', [PaymentWebhookController::class, 'paypal'])->name('api.checkout.webhooks.paypal');
    Route::post('checkout/webhooks/tap', [PaymentWebhookController::class, 'tap'])->name('api.checkout.webhooks.tap');
    // Tabby retries on non-200, which the 404-unknown-transaction case relies on (see the controller docblock).
    Route::post('checkout/webhooks/tabby', [PaymentWebhookController::class, 'tabby'])->name('api.checkout.webhooks.tabby');
    // Tamara: one-time registered in the partner portal; the HS256 tamaraToken is verified in both channels.
    Route::post('checkout/webhooks/tamara', [PaymentWebhookController::class, 'tamara'])->name('api.checkout.webhooks.tamara');
});

// B9c15 shipping webhooks (legacy routes/api.php lines 163-168): provider-signed, public, inbox-only.
// The fail-closed provider/IP limiter lives inside the ingest service (limiter -> raw-body HMAC -> durable
// inbox insert -> acknowledgement), so the route carries no throttle middleware, exactly as legacy.
Route::prefix('v1')->middleware(['api'])->group(function () {
    Route::post('shipping/webhooks/{provider}', [ShippingWebhookController::class, 'handle'])
        ->where('provider', '[a-z0-9_-]+')
        ->name('api.shipping.webhook');
});

// B8i5 checkout doors (legacy routes/api.php lines 273-283): authenticated + throttled.
// F-1 hardening: manual payment confirmation requires payments.mark_paid, never update-order-status.
Route::prefix('v1')->middleware(['api', 'auth:sanctum', 'throttle:authenticated'])->group(function () {
    Route::get('checkout/promotions', [CheckoutController::class, 'eligiblePromotions'])->name('api.checkout.promotions');
    Route::post('checkout', [CheckoutController::class, 'checkout'])->name('api.checkout');
    Route::post('checkout/cod/{orderId}/mark-paid', [CheckoutController::class, 'markCodAsPaid'])
        ->middleware(['permission:'.Permission::PAYMENTS_MARK_PAID])
        ->name('api.checkout.cod.mark-paid');
    Route::post('checkout/cashier/{orderId}/mark-paid', [CheckoutController::class, 'markCashierPaid'])
        ->middleware(['permission:'.Permission::PAYMENTS_MARK_PAID])
        ->name('api.checkout.cashier.mark-paid');
});
