<?php

namespace Modules\Catalog\Http\Controllers;

use App\Enums\FrontendResource;
use App\Enums\Permission;
use App\Exceptions\MarvelException;
use App\Http\Controllers\CoreController;
use App\Traits\ApiResponse;
use App\Traits\HasCache;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Catalog\Http\Requests\AttributeCreateRequest;
use Modules\Catalog\Http\Requests\AttributeUpdateRequest;
use Modules\Catalog\Http\Resources\AttributeResource;
use Modules\Catalog\Models\Attribute;
use Modules\Catalog\Repositories\AttributeRepository;
use Symfony\Component\HttpKernel\Exception\HttpException;

// Parity port of Marvel\Http\Controllers\AttributeController
// (legacy packages/marvel/src/Http/Controllers/AttributeController.php lines 20-132).
// The unrouted exportAttributes/importAttributes helpers (legacy 134-220) are not
// ported: nothing in either route file registers them.
// Deviation S4: Prettus base class not ported (ADR 0024).
class AttributeController extends CoreController
{
    use ApiResponse, HasCache;

    public function __construct(private readonly AttributeRepository $repository)
    {
        $this->middleware('permission:'.Permission::VIEW_ATTRIBUTES, ['only' => ['index', 'show']]);
        $this->middleware('permission:'.Permission::CREATE_ATTRIBUTE, ['only' => ['store']]);
        $this->middleware('permission:'.Permission::UPDATE_ATTRIBUTE, ['only' => ['update']]);
        $this->middleware('permission:'.Permission::DELETE_ATTRIBUTE, ['only' => ['destroy']]);
    }

    public function index(Request $request): JsonResponse
    {
        $limit = $request->limit ?? 15;
        $order = $request->order;
        $sortedBy = $request->sortedBy ?? 'asc';

        $attributes = $this->repository->query()->with('values');

        if ($order && in_array($order, ['id', 'name', 'slug', 'created_at', 'updated_at'])) {
            $attributes = $attributes->orderBy($order, $sortedBy === 'desc' ? 'desc' : 'asc');
        }

        $attributes = $attributes->with('values')->paginate($limit)->withQueryString();
        $attributeData = AttributeResource::collection($attributes)->response()->getData(true);
        $attributeDataCache = $this->remember(FrontendResource::ATTRIBUTES->value, md5($request->fullUrl()), $attributeData);

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, [
            'data' => $attributeDataCache['data'] ?? [],
            'page' => $attributeDataCache['meta']['current_page'] ?? 0,
            'current_page' => $attributeDataCache['meta']['current_page'] ?? 0,
            'from' => $attributeDataCache['meta']['from'] ?? 0,
            'to' => $attributeDataCache['meta']['to'] ?? 0,
            'last_page' => $attributeDataCache['meta']['last_page'] ?? 0,
            'path' => $attributeDataCache['meta']['path'] ?? '',
            'per_page' => $attributeDataCache['meta']['per_page'] ?? 0,
            'total' => $attributeDataCache['meta']['total'] ?? 0,
            'next_page_url' => $attributeDataCache['links']['next'] ?? '',
            'prev_page_url' => $attributeDataCache['links']['prev'] ?? '',
            'last_page_url' => $attributeDataCache['links']['last'] ?? '',
            'first_page_url' => $attributeDataCache['links']['first'] ?? '',
        ]);
    }

    public function store(AttributeCreateRequest $request): JsonResponse
    {
        try {
            $attribute = $this->repository->storeAttribute($request);
            $this->flushTag(FrontendResource::ATTRIBUTES->value);

            return $this->apiResponse(ATTRIBUTE_CREATED_SUCCESSFULLY, 201, true, AttributeResource::make($attribute));
        } catch (MarvelException $e) {
            throw new AuthorizationException(NOT_AUTHORIZED);
        }
    }

    public function show(Request $request, string $params): JsonResponse
    {
        try {
            if (is_numeric($params)) {
                $attribute = $this->repository->query()->with('values')->where('id', (int) $params)->firstOrFail();

                return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, AttributeResource::make($attribute));
            }
            $attribute = $this->repository->query()->with('values')
                ->where('slug', $params)
                ->firstOrFail();

            return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, AttributeResource::make($attribute));
        } catch (MarvelException $e) {
            throw new MarvelException(NOT_FOUND);
        }
    }

    public function update(AttributeUpdateRequest $request, string $id): JsonResponse
    {
        try {
            $request->merge(['id' => $id]);
            $attributeUpdates = $this->updateAttribute($request);
            $this->flushTag(FrontendResource::ATTRIBUTES->value);

            return $this->apiResponse(ATTRIBUTE_UPDATED_SUCCESSFULLY, 200, true, AttributeResource::make($attributeUpdates));
        } catch (MarvelException $e) {
            throw new MarvelException(COULD_NOT_UPDATE_THE_RESOURCE);
        }
    }

    private function updateAttribute(AttributeUpdateRequest $request): Attribute
    {
        try {
            $attribute = Attribute::query()->with('values')->findOrFail((int) $request->id);

            return $this->repository->updateAttribute($request, $attribute);
        } catch (\Exception $e) {
            throw new HttpException(404, NOT_FOUND);
        }
    }

    public function destroy(string $id): JsonResponse
    {
        try {
            $this->repository->findOrFail($id)->delete();
            $this->flushTag(FrontendResource::ATTRIBUTES->value);

            return $this->apiResponse(ATTRIBUTE_DELETED_SUCCESSFULLY, 200, true);
        } catch (\Exception $e) {
            throw new MarvelException(NOT_FOUND);
        }
    }
}
