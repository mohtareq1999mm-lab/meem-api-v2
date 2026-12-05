<?php

namespace Modules\Catalog\Http\Controllers\General;

use App\Http\Controllers\CoreController;
use App\Traits\ApiResponse;
use App\Traits\HasCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Catalog\Http\Resources\TagResource;
use Modules\Product\Models\Tag;

// Parity port of App\Http\Controllers\Api\General\TagController
// (legacy app/Http/Controllers/Api/General/TagController.php lines 11-52).
class TagController extends CoreController
{
    use ApiResponse, HasCache;

    public function index(Request $request): JsonResponse
    {
        $tags = Tag::query();

        // Legacy G1-TAG fix: a non-enum `order` is a 422, not a 500.
        $request->validate([
            'order' => ['sometimes', 'string', 'in:asc,desc'],
        ]);

        $order = $request->input('order', 'desc');
        $limit = min(100, max(1, (int) $request->input('limit', 15)));

        if ($request->filled('tagsIds')) {
            $ids = is_array($request->tagsIds) ? $request->tagsIds : explode(',', $request->tagsIds);
            $tags->whereIn('id', $ids);
        }

        if ($request->filled('slugs')) {
            $slugs = is_array($request->slugs) ? $request->slugs : explode(',', $request->slugs);
            $tags->whereIn('slug', $slugs);
        }
        $tags = $tags->orderBy('id', $order)->paginate($limit);
        $tagsCache = $this->remember('tags', md5($request->fullUrl()), $tags);

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, TagResource::collection($tagsCache));
    }

    public function show(Request $request, string $slug): JsonResponse
    {
        $tag = Tag::query()->where('slug', $slug)->first();

        if (! $tag) {
            return $this->apiResponse(NOT_FOUND, 404, false);
        }

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, TagResource::make($tag));
    }
}
