<?php

namespace Modules\Cms\Http\Controllers\General;

use App\Enums\FrontendResource;
use App\Http\Controllers\CoreController;
use App\Traits\ApiResponse;
use App\Traits\HasCache;
use Illuminate\Http\JsonResponse;
use Modules\Cms\Http\Resources\General\FaqResource;
use Modules\Cms\Services\FaqService;

// Parity port of App\Http\Controllers\Api\General\FAQController
// (legacy app/Http/Controllers/Api/General/FAQController.php lines 12-38).
class FaqController extends CoreController
{
    use ApiResponse, HasCache;

    public function __construct(private readonly FaqService $faqService) {}

    public function index(): JsonResponse
    {
        // Lazy closure: the Faqs query must run only on cache miss.
        $faqs = $this->remember(
            FrontendResource::FAQS->value,
            md5(request()->fullUrl()),
            fn () => $this->faqService->getFaqs()
        );

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, FaqResource::collection($faqs));
    }
}
