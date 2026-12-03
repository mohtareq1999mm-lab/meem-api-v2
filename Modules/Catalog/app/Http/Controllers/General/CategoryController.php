<?php

namespace Modules\Catalog\Http\Controllers\General;

use App\Enums\FrontendResource;
use App\Http\Controllers\CoreController;
use App\Traits\ApiResponse;
use App\Traits\HasCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Catalog\Http\Resources\General\CategoryHomeResource;
use Modules\Catalog\Http\Resources\General\CategoryWithChildResource;
use Modules\Catalog\Services\CategoryService;

// Parity port of App\Http\Controllers\Api\General\CategoryController
// (legacy app/Http/Controllers/Api/General/CategoryController.php lines 15-47).
class CategoryController extends CoreController
{
    use ApiResponse, HasCache;

    public function __construct(private readonly CategoryService $categoryService) {}

    public function index(Request $request): JsonResponse
    {
        if ($slug = $request->query('slug')) {
            return $this->getCategoryBySlug((string) $slug);
        }

        $categoriesCache = $this->remember(
            FrontendResource::CATEGORIES->value,
            md5($request->fullUrl()),
            fn () => $this->categoryService->paginate($request)
        );

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, CategoryHomeResource::collection($categoriesCache));
    }

    public function getCategoryBySlug(string $slug): JsonResponse
    {
        $category = $this->categoryService->getBySlug($slug);
        if (! $category) {
            return $this->apiResponse(NOT_FOUND, 404, false);
        }

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, CategoryWithChildResource::make($category));
    }
}
