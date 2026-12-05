<?php

namespace Modules\Marketing\Http\Controllers\General;

use App\Enums\FrontendResource;
use App\Http\Controllers\CoreController;
use App\Traits\ApiResponse;
use App\Traits\HasCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Marketing\Http\Requests\FlashSaleIndexRequest;
use Modules\Marketing\Http\Resources\General\FlashSaleResource;
use Modules\Marketing\Services\FlashSaleDataService;
use Modules\Product\Http\Resources\General\ProductMiniResource;

// Parity port of App\Http\Controllers\Api\General\FlashSaleController
// (legacy app/Http/Controllers/Api/General/FlashSaleController.php, all lines).
class FlashSaleController extends CoreController
{
    use ApiResponse, HasCache;

    public function __construct(private readonly FlashSaleDataService $flashSaleService) {}

    public function index(FlashSaleIndexRequest $request): JsonResponse
    {
        if ($slug = $request->query('slug')) {
            return $this->getFlashSaleBySlug((string) $slug);
        }
        $flashCache = $this->remember(
            FrontendResource::FLASH_SALES->value,
            md5($request->fullUrl()),
            fn () => $this->flashSaleService->paginateFlashSales($request)
        );

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, FlashSaleResource::collection($flashCache));
    }

    public function getFlashSaleBySlug(string $slug): JsonResponse
    {
        $flashSale = $this->flashSaleService->getFlashSaleBySlug($slug);
        if (! $flashSale) {
            return $this->apiResponse(NOT_FOUND, 404, false);
        }

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, FlashSaleResource::make($flashSale));
    }

    public function getFlashSalesAndHereProductsByQtySet(Request $request): JsonResponse
    {
        $products = $this->flashSaleService->getFlashSalesAndHereProductsByQtySet($request);

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, ProductMiniResource::collection($products));
    }

    public function getFlashSaleProductsEndingThisWeek(Request $request): JsonResponse
    {
        $products = $this->flashSaleService->getFlashSaleProductsEndingThisWeek($request);

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, ProductMiniResource::collection($products));
    }

    public function getFlashSaleProductsEndingToday(Request $request): JsonResponse
    {
        $products = $this->flashSaleService->getFlashSaleProductsEndingToday($request);

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, ProductMiniResource::collection($products));
    }
}
