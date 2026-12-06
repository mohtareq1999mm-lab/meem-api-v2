<?php

namespace Modules\Order\Http\Controllers;

use App\Enums\FrontendResource;
use App\Traits\HasCache;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Order\Services\Dashboard\DashboardService;
use Throwable;

// B7a: parity port of legacy App\Http\Controllers\Api\General\DashboardController (legacy
// app/Http/Controllers/Api/General/DashboardController.php, all 315 lines) — the 16 read-only
// dashboard routes of legacy packages/marvel/src/Rest/Routes.php lines 429-445. Every method keeps
// the legacy cache tag/key, message constant and the local errorResponse() contract (409, with the
// DATABASE_ERROR message for QueryException). See docs/specs/remaining/tickets/B7a-dashboard.md.
class DashboardController extends Controller
{
    use HasCache;

    public function __construct(
        protected DashboardService $dashboardService
    ) {}

    public function overview(Request $request): JsonResponse
    {
        try {
            $data = $this->dashboardService->getOverview($request);
            $dataCache = $this->remember(FrontendResource::DASHBOARD->value, md5($request->fullUrl()), $data);

            $data = response()->json([
                'success' => true,
                'message' => __('message.DASHBOARD.OVERVIEW_FETCHED'),
                'data' => $dataCache,
            ]);

            return $data;
        } catch (Throwable $e) {
            return $this->errorResponse($e);
        }
    }

    public function revenue(Request $request): JsonResponse
    {
        try {
            $data = $this->dashboardService->getRevenueOverview($request);
            $dataCache = $this->remember(FrontendResource::DASHBOARD->value, md5($request->fullUrl()), $data);

            $data = response()->json([
                'success' => true,
                'message' => __('message.DASHBOARD.REVENUE_FETCHED'),
                'data' => $dataCache,
            ]);

            return $data;
        } catch (Throwable $e) {
            return $this->errorResponse($e);
        }
    }

    public function orderStats(Request $request): JsonResponse
    {
        try {
            $data = $this->dashboardService->getOrderStatusOverview($request);
            $dataCache = $this->remember(FrontendResource::DASHBOARD->value, md5($request->fullUrl()), $data);

            $data = response()->json([
                'success' => true,
                'message' => __('message.DASHBOARD.ORDER_STATS_FETCHED'),
                'data' => $dataCache,
            ]);

            return $data;
        } catch (Throwable $e) {
            return $this->errorResponse($e);
        }
    }

    public function recentOrders(Request $request): JsonResponse
    {
        try {
            $limit = min((int) ($request->limit ?? 10), 50);
            $orders = $this->dashboardService->getRecentOrders($request, $limit);
            $dataCache = $this->remember(FrontendResource::DASHBOARD->value, md5($request->fullUrl()), $orders);

            $data = response()->json([
                'success' => true,
                'message' => __('message.DASHBOARD.RECENT_ORDERS_FETCHED'),
                'data' => $dataCache,
            ]);

            return $data;
        } catch (Throwable $e) {
            return $this->errorResponse($e);
        }
    }

    public function topProducts(Request $request): JsonResponse
    {
        try {
            $limit = min((int) ($request->limit ?? 10), 50);
            $products = $this->dashboardService->getTopSellingProducts($request, $limit);
            $dataCache = $this->remember(FrontendResource::DASHBOARD->value, md5($request->fullUrl()), $products);

            $data = response()->json([
                'success' => true,
                'message' => __('message.DASHBOARD.TOP_PRODUCTS_FETCHED'),
                'data' => $dataCache,
            ]);

            return $data;
        } catch (Throwable $e) {
            return $this->errorResponse($e);
        }
    }

    public function categoryStats(Request $request): JsonResponse
    {
        try {
            $data = $this->dashboardService->getCategoryStats($request);
            $dataCache = $this->remember(FrontendResource::DASHBOARD->value, md5($request->fullUrl()), $data);

            $data = response()->json([
                'success' => true,
                'message' => __('message.DASHBOARD.CATEGORY_STATS_FETCHED'),
                'data' => $dataCache,
            ]);

            return $data;
        } catch (Throwable $e) {
            return $this->errorResponse($e);
        }
    }

    public function lowStock(Request $request): JsonResponse
    {
        try {
            $limit = min((int) ($request->limit ?? 10), 50);
            $products = $this->dashboardService->getLowStockProducts($request, $limit);
            $dataCache = $this->remember(FrontendResource::DASHBOARD->value, md5($request->fullUrl()), $products);

            $data = response()->json([
                'success' => true,
                'message' => __('message.DASHBOARD.LOW_STOCK_FETCHED'),
                'data' => $dataCache,
            ]);

            return $data;
        } catch (Throwable $e) {
            return $this->errorResponse($e);
        }
    }

    // =========================================================================
    // Advanced Analytics Endpoints
    // =========================================================================

    public function salesAnalytics(Request $request): JsonResponse
    {
        try {
            $data = $this->dashboardService->getSalesAnalytics($request);
            $dataCache = $this->remember(FrontendResource::DASHBOARD->value, md5($request->fullUrl()), $data);

            $data = response()->json([
                'success' => true,
                'message' => __('message.DASHBOARD.SALES_ANALYTICS_FETCHED'),
                'data' => $dataCache,
            ]);

            return $data;
        } catch (Throwable $e) {
            return $this->errorResponse($e);
        }
    }

    public function customerAnalytics(Request $request): JsonResponse
    {
        try {
            $data = $this->dashboardService->getCustomerAnalytics($request);
            $dataCache = $this->remember(FrontendResource::DASHBOARD->value, md5($request->fullUrl()), $data);

            $data = response()->json([
                'success' => true,
                'message' => __('message.DASHBOARD.CUSTOMER_ANALYTICS_FETCHED'),
                'data' => $dataCache,
            ]);

            return $data;
        } catch (Throwable $e) {
            return $this->errorResponse($e);
        }
    }

    public function productAnalytics(Request $request): JsonResponse
    {
        try {
            $data = $this->dashboardService->getProductAnalytics($request);
            $dataCache = $this->remember(FrontendResource::DASHBOARD->value, md5($request->fullUrl()), $data);

            $data = response()->json([
                'success' => true,
                'message' => __('message.DASHBOARD.PRODUCT_ANALYTICS_FETCHED'),
                'data' => $dataCache,
            ]);

            return $data;
        } catch (Throwable $e) {
            return $this->errorResponse($e);
        }
    }

    public function orderAnalytics(Request $request): JsonResponse
    {
        try {
            $data = $this->dashboardService->getOrderAnalytics($request);
            $dataCache = $this->remember(FrontendResource::DASHBOARD->value, md5($request->fullUrl()), $data);

            $data = response()->json([
                'success' => true,
                'message' => __('message.DASHBOARD.ORDER_ANALYTICS_FETCHED'),
                'data' => $dataCache,
            ]);

            return $data;
        } catch (Throwable $e) {
            return $this->errorResponse($e);
        }
    }

    public function categoryAnalytics(Request $request): JsonResponse
    {
        try {
            $data = $this->dashboardService->getCategoryAnalytics($request);
            $dataCache = $this->remember(FrontendResource::DASHBOARD->value, md5($request->fullUrl()), $data);

            $data = response()->json([
                'success' => true,
                'message' => __('message.DASHBOARD.CATEGORY_ANALYTICS_FETCHED'),
                'data' => $dataCache,
            ]);

            return $data;
        } catch (Throwable $e) {
            return $this->errorResponse($e);
        }
    }

    public function couponAnalytics(Request $request): JsonResponse
    {
        try {
            $data = $this->dashboardService->getCouponAnalytics($request);
            $dataCache = $this->remember(FrontendResource::DASHBOARD->value, md5($request->fullUrl()), $data);

            $data = response()->json([
                'success' => true,
                'message' => __('message.DASHBOARD.COUPON_ANALYTICS_FETCHED'),
                'data' => $dataCache,
            ]);

            return $data;
        } catch (Throwable $e) {
            return $this->errorResponse($e);
        }
    }

    public function cartAnalytics(Request $request): JsonResponse
    {
        try {
            $data = $this->dashboardService->getCartAnalytics($request);
            $dataCache = $this->remember(FrontendResource::DASHBOARD->value, md5($request->fullUrl()), $data);

            $data = response()->json([

                'success' => true,
                'message' => __('message.DASHBOARD.CART_ANALYTICS_FETCHED'),
                'data' => $dataCache,
            ]);

            return $data;
        } catch (Throwable $e) {
            return $this->errorResponse($e);
        }
    }

    public function reconciliation(): JsonResponse
    {
        try {
            $data = $this->dashboardService->getReconciliationSummary();
            $dataCache = $this->remember(FrontendResource::DASHBOARD->value, md5('reconciliation'), $data);

            $data = response()->json([
                'success' => true,
                'message' => __('message.DASHBOARD.RECONCILIATION_FETCHED'),
                'data' => $dataCache,
            ]);

            return $data;
        } catch (Throwable $e) {
            return $this->errorResponse($e);
        }
    }

    public function financeAnalytics(Request $request): JsonResponse
    {
        try {
            $data = $this->dashboardService->getFinanceAnalytics($request);
            $dataCache = $this->remember(FrontendResource::DASHBOARD->value, md5($request->fullUrl()), $data);

            $data = response()->json([
                'success' => true,
                'message' => __('message.DASHBOARD.FINANCE_ANALYTICS_FETCHED'),
                'data' => $dataCache,
            ]);

            return $data;
        } catch (Throwable $e) {
            return $this->errorResponse($e);
        }
    }

    protected function errorResponse(Throwable $e): JsonResponse
    {
        $message = __('message.ERROR.SOMETHING_WENT_WRONG');
        if ($e instanceof QueryException) {
            $message = __('message.DASHBOARD.DATABASE_ERROR');
        }

        $data = response()->json([
            'success' => false,
            'message' => $message,
        ], 409);

        return $data;

    }
}
