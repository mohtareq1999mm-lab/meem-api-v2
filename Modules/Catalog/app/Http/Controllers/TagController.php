<?php

namespace Modules\Catalog\Http\Controllers;

use App\Enums\FrontendResource;
use App\Enums\Permission;
use App\Exceptions\MarvelException;
use App\Http\Controllers\CoreController;
use App\Traits\ApiResponse;
use App\Traits\HasCache;
use App\Traits\MediaManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Catalog\Http\Requests\TagCreateRequest;
use Modules\Catalog\Http\Requests\TagUpdateRequest;
use Modules\Catalog\Http\Resources\TagResource;
use Modules\Catalog\Repositories\TagRepository;
use Modules\Product\Models\Tag;
use Symfony\Component\HttpKernel\Exception\HttpException;

// Parity port of Marvel\Http\Controllers\TagController
// (legacy packages/marvel/src/Http/Controllers/TagController.php lines 58-195).
// Deviations in docs/specs/catalog/tickets/K8-tags.md.
class TagController extends CoreController
{
    use ApiResponse, HasCache;
    use MediaManager;

    public function __construct(private readonly TagRepository $repository)
    {
        $this->middleware('permission:'.Permission::VIEW_TAGS, ['only' => ['index', 'show']]);
        $this->middleware('permission:'.Permission::CREATE_TAGS, ['only' => ['store']]);
        $this->middleware('permission:'.Permission::UPDATE_TAGS, ['only' => ['update']]);
        $this->middleware('permission:'.Permission::DELETE_TAGS, ['only' => ['destroy']]);
    }

    public function index(Request $request): JsonResponse
    {
        $limit = $request->limit ? $request->limit : 15;

        $query = Tag::query();

        if ($request->filled('ids')) {
            $ids = is_array($request->ids) ? $request->ids : explode(',', $request->ids);
            $query->whereIn('id', $ids);
        }

        if ($request->filled('slugs')) {
            $slugs = is_array($request->slugs) ? $request->slugs : explode(',', $request->slugs);
            $query->whereIn('slug', $slugs);
        }

        $tags = $query->paginate($limit);
        $tagData = TagResource::collection($tags)->response()->getData(true);
        $tagDataCache = $this->remember(FrontendResource::TAGS->value, md5($request->fullUrl()), $tagData);

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, [
            'data' => $tagDataCache['data'] ?? [],
            'page' => $tagDataCache['meta']['current_page'] ?? 0,
            'current_page' => $tagDataCache['meta']['current_page'] ?? 0,
            'from' => $tagDataCache['meta']['from'] ?? 0,
            'to' => $tagDataCache['meta']['to'] ?? 0,
            'last_page' => $tagDataCache['meta']['last_page'] ?? 0,
            'path' => $tagDataCache['meta']['path'] ?? '',
            'per_page' => $tagDataCache['meta']['per_page'] ?? 0,
            'total' => $tagDataCache['meta']['total'] ?? 0,
            'next_page_url' => $tagDataCache['links']['next'] ?? '',
            'prev_page_url' => $tagDataCache['links']['prev'] ?? '',
            'last_page_url' => $tagDataCache['links']['last'] ?? '',
            'first_page_url' => $tagDataCache['links']['first'] ?? '',
        ]);
    }

    public function store(TagCreateRequest $request): JsonResponse
    {
        $validatedData = $request->validated();
        $validatedData['slug'] = $this->repository->makeSlug($request);
        $tag = $this->repository->create([
            'slug' => $validatedData['slug'],
            'name' => $validatedData['name'],
        ]);
        if ($request->has('products')) {
            $products = array_filter(array_map('intval', (array) $request->products), fn ($id) => $id > 0);
            $tag->products()->sync($products);
        }
        if ($request->has('image')) {
            if (! $this->uploadSingleImage($request, 'image', $tag, 'tags', 'tags')) {
                throw new HttpException(422, 'Image upload failed, please check the file format or size.');
            }
        }
        if ($request->has('icon')) {
            if (! $this->uploadSingleImage($request, 'icon', $tag, 'tags', 'tags')) {
                throw new HttpException(422, 'Icon upload failed, please check the file format or size.');
            }
        }
        $tag->load('products');
        $this->flushTag(FrontendResource::TAGS->value);

        return $this->apiResponse(TAG_CREATED_SUCCESSFULLY, 201, true, new TagResource($tag));
    }

    public function show(Request $request, string $params): JsonResponse
    {
        try {
            if (is_numeric($params)) {
                $tag = Tag::query()->with('products')->where('id', (int) $params)->firstOrFail();

                return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, new TagResource($tag));
            }
            $tag = Tag::query()->with('products')->where('slug', $params)->firstOrFail();

            return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, new TagResource($tag));
        } catch (\Exception) {
            throw new MarvelException(NOT_FOUND);
        }
    }

    public function update(TagUpdateRequest $request, string $id): JsonResponse
    {
        $request['id'] = $id;

        return $this->tagUpdate($request);
    }

    public function tagUpdate(Request $request): JsonResponse
    {
        $tag = $this->repository->findOrFail($request->id);
        $updatedTag = $this->repository->updateTag($request, $tag);
        $updatedTag->load('products');
        $this->flushTag(FrontendResource::TAGS->value);

        return $this->apiResponse(TAG_UPDATED_SUCCESSFULLY, 200, true, new TagResource($updatedTag));
    }

    public function destroy(string $id): JsonResponse
    {
        $this->repository->findOrFail($id)->delete();
        $this->flushTag(FrontendResource::TAGS->value);

        return $this->apiResponse(TAG_DELETED_SUCCESSFULLY, 200, true, true);
    }
}
