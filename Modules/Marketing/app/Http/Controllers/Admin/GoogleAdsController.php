<?php

namespace Modules\Marketing\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Modules\Marketing\Http\Requests\Admin\StoreGoogleAdCampaignRequest;
use Modules\Marketing\Jobs\PublishGoogleAdJob;
use Modules\Marketing\Models\GoogleAdCampaign;
use Modules\Marketing\Services\GoogleAds\GoogleAdsCampaignService;
use Modules\Product\Models\Product;
use Throwable;

/**
 * B5: parity port of legacy app/Http/Controllers/Api/Admin/GoogleAdsController.php (85 lines).
 */
class GoogleAdsController extends Controller
{
    use ApiResponse;

    /**
     * GET /api/v1/products/{product}/google-ads
     */
    public function index(int $product): JsonResponse
    {
        $productModel = Product::findOrFail($product);

        $campaigns = GoogleAdCampaign::query()
            ->where('product_id', $productModel->id)
            ->latest()
            ->get();

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, $campaigns);
    }

    /**
     * POST /api/v1/products/{product}/google-ads
     */
    public function store(StoreGoogleAdCampaignRequest $request, int $product): JsonResponse
    {
        $productModel = Product::findOrFail($product);
        $validated = $request->validated();

        $productUrl = $validated['product_url'] ?? $this->buildDefaultProductUrl($productModel);

        $adCampaign = GoogleAdCampaign::create([
            'product_id' => $productModel->id,
            'daily_budget' => $validated['daily_budget'],
            'product_url' => $productUrl,
            'headlines' => array_values($validated['headlines']),
            'descriptions' => array_values($validated['descriptions']),
            'status' => GoogleAdCampaign::STATUS_PROCESSING,
        ]);

        PublishGoogleAdJob::dispatch(
            $adCampaign,
            $productUrl,
            array_values($validated['headlines']),
            array_values($validated['descriptions']),
        );

        return $this->apiResponse('Google Ad campaign queued for publishing.', 202, true, $adCampaign);
    }

    /**
     * PATCH /api/v1/google-ads/{adCampaign}/toggle
     */
    public function toggleStatus(GoogleAdCampaign $adCampaign, GoogleAdsCampaignService $service): JsonResponse
    {
        try {
            $updated = $service->toggleCampaignStatus($adCampaign);

            return $this->apiResponse('Google Ad campaign status updated successfully.', 200, true, $updated);
        } catch (Throwable $e) {
            return $this->apiResponse($e->getMessage(), 422, false);
        }
    }

    private function buildDefaultProductUrl(Product $product): string
    {
        $base = rtrim((string) config('app.frontend_url', config('app.url')), '/');

        return "{$base}/products/{$product->slug}";
    }
}
