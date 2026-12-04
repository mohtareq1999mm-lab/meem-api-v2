<?php

namespace Modules\Catalog\Http\Controllers\General;

use App\Enums\FrontendResource;
use App\Http\Controllers\CoreController;
use App\Traits\ApiResponse;
use App\Traits\HasCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Catalog\Http\Resources\General\BrandResource;
use Modules\Catalog\Services\BrandService;
use Modules\Currency\Services\CurrencyService;
use Modules\Product\Http\Resources\General\BrandProductResource;

// Parity port of App\Http\Controllers\Api\General\BrandController
// (legacy app/Http/Controllers/Api/General/BrandController.php lines 15-66).
// K6b restores getBrandsProductsByQtySet (legacy lines 48-65), deferred by K1 S3.
class BrandController extends CoreController
{
    use ApiResponse, HasCache;

    public function __construct(private readonly BrandService $brandService) {}

    public function index(Request $request): JsonResponse
    {
        if ($slug = $request->query('slug')) {
            return $this->getBrandBySlug((string) $slug);
        }

        $brands = $this->brandService->getBrands($request);
        $brandCache = $this->remember(FrontendResource::BRANDS->value, md5($request->fullUrl()), $brands);

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, BrandResource::collection($brandCache));
    }

    public function getBrandBySlug(string $slug): JsonResponse
    {
        $brand = $this->brandService->getBrandBySlug($slug);
        if (! $brand) {
            return $this->apiResponse(NOT_FOUND, 404, false);
        }

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, BrandResource::make($brand));
    }

    public function getBrandsProductsByQtySet(Request $request): JsonResponse
    {
        // Currency-aware cache: product prices are converted via CurrencyService::getEffectiveCode().
        $key = $this->currencyAwareCacheKey($request);
        $brandWithProducts = $this->remember(
            FrontendResource::BRANDS_PRODUCTS->value,
            $key,
            fn () => $this->brandService->getBrandsProductsByQtySet($request)
        );

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, BrandProductResource::collection($brandWithProducts));
    }

    private function currencyAwareCacheKey(Request $request): string
    {
        return md5($request->fullUrl().'|currency:'.app(CurrencyService::class)->getEffectiveCode());
    }
}
