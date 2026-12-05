<?php

namespace Modules\Marketing\Http\Controllers\General;

use App\Enums\FrontendResource;
use App\Http\Controllers\CoreController;
use App\Traits\ApiResponse;
use App\Traits\HasCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Marketing\Http\Resources\General\PromotionResource;
use Modules\Marketing\Services\PromotionDataService;

// Parity port of App\Http\Controllers\Api\General\PromotionController
// (legacy app/Http/Controllers/Api/General/PromotionController.php all lines).
class PromotionController extends CoreController
{
    use ApiResponse, HasCache;

    public function __construct(private readonly PromotionDataService $promotionService) {}

    public function index(Request $request): JsonResponse
    {
        if ($slug = $request->query('slug')) {
            $promotion = $this->promotionService->getPromotionBySlug($slug);
            if (! $promotion) {
                return $this->apiResponse(NOT_FOUND, 404, false);
            }
            if ($request->boolean('with_product') && $promotion->relationLoaded('products')) {
                $promotion->setRelation('products', $promotion->products->take(1));
            }

            return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, PromotionResource::make($promotion));
        }
        $promotions = $this->promotionService->paginatePromotion($request);
        $promotionsCache = $this->remember(FrontendResource::PROMOTIONS->value, md5($request->fullUrl()), $promotions);

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, PromotionResource::collection($promotionsCache));
    }

    public function getPromotionBySlug(string $slug): JsonResponse
    {
        $promotion = $this->promotionService->getPromotionBySlug($slug);
        if (! $promotion) {
            return $this->apiResponse(NOT_FOUND, 404, false);
        }

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, PromotionResource::make($promotion));
    }
}
