<?php

namespace Modules\Cms\Http\Controllers\General;

use App\Enums\FrontendResource;
use App\Http\Controllers\CoreController;
use App\Traits\ApiResponse;
use App\Traits\HasCache;
use Illuminate\Http\JsonResponse;
use Modules\Cms\Http\Requests\CreateSiteReviewRequest;
use Modules\Cms\Http\Resources\General\SiteReviewResource;
use Modules\Cms\Services\SiteReviewService;

// Parity port of App\Http\Controllers\Api\General\SiteReviewController
// (legacy app/Http/Controllers/Api/General/SiteReviewController.php).
class SiteReviewController extends CoreController
{
    use ApiResponse, HasCache;

    public function __construct(private readonly SiteReviewService $siteReviewService) {}

    public function index(): JsonResponse
    {
        // The approved-reviews query runs only on a cache miss.
        $reviewsCache = $this->remember(
            FrontendResource::SITE_REVIEWS->value,
            md5(request()->fullUrl()),
            fn () => SiteReviewResource::collection($this->siteReviewService->getApprovedReviews())
        );

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, $reviewsCache);
    }

    public function store(CreateSiteReviewRequest $request): JsonResponse
    {
        $review = $this->siteReviewService->createReview($request->user(), $request->validated());

        return $this->apiResponse(SITE_REVIEW_CREATED_SUCCESSFULLY, 201, true, SiteReviewResource::make($review));
    }
}
