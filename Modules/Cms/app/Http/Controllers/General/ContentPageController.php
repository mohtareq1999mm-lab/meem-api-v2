<?php

namespace Modules\Cms\Http\Controllers\General;

use App\Enums\FrontendResource;
use App\Http\Controllers\CoreController;
use App\Traits\ApiResponse;
use App\Traits\HasCache;
use Illuminate\Http\JsonResponse;
use Modules\Cms\Http\Resources\ContentPageResource;
use Modules\Cms\Models\ContentPage;

// Parity port of App\Http\Controllers\Api\General\ContentPageController
// (legacy app/Http/Controllers/Api/General/ContentPageController.php).
// Only active pages with active sections; cached per URL; missing slug is a 404.
class ContentPageController extends CoreController
{
    use ApiResponse, HasCache;

    public function index(): JsonResponse
    {
        $pagesCache = $this->remember(
            FrontendResource::CONTENT_PAGES->value,
            md5(request()->fullUrl()),
            fn () => ContentPage::where('is_active', true)->with([
                'sections' => fn ($query) => $query->where('is_active', true)->with('sectionType.settings'),
            ])->paginate(15)
        );

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, ContentPageResource::collection($pagesCache));
    }

    public function show($slug): JsonResponse
    {
        $contentPageCache = $this->remember(
            FrontendResource::CONTENT_PAGES->value,
            md5(request()->fullUrl()),
            fn () => ContentPage::where('slug', $slug)->where('is_active', true)->with([
                'sections' => fn ($query) => $query->where('is_active', true)->with('sectionType.settings'),
            ])->firstOrFail()
        );

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, ContentPageResource::make($contentPageCache));
    }
}
