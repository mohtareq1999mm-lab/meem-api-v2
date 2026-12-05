<?php

namespace Modules\Marketing\Http\Controllers;

use App\Enums\FrontendResource;
use App\Enums\Permission;
use App\Exceptions\MarvelException;
use App\Http\Controllers\CoreController;
use App\Traits\ApiResponse;
use App\Traits\HasCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Marketing\Http\Requests\PromotionRequest;
use Modules\Marketing\Http\Requests\UpdatePromotionRequest;
use Modules\Marketing\Http\Resources\PromotionResource;
use Modules\Marketing\Repositories\PromotionRepository;
use Throwable;

// Parity port of Marvel\Http\Controllers\PromotionController
// (legacy packages/marvel/src/Http/Controllers/PromotionController.php all lines).
// Store and update failures surface as MarvelBadRequestException (HttpException, 400) from the
// repository, which the legacy `catch (MarvelException)` never catches; same here.
class PromotionController extends CoreController
{
    use ApiResponse, HasCache;

    public function __construct(private readonly PromotionRepository $repository)
    {
        $this->middleware('permission:'.Permission::VIEW_PROMOTION, ['only' => ['index', 'show']]);
        $this->middleware('permission:'.Permission::CREATE_PROMOTION, ['only' => ['store']]);
        $this->middleware('permission:'.Permission::UPDATE_PROMOTION, ['only' => ['update']]);
        $this->middleware('permission:'.Permission::DELETE_PROMOTION, ['only' => ['destroy']]);
    }

    public function index(Request $request): JsonResponse
    {
        $limit = $request->limit ?? 15;
        $query = $this->repository->query();

        if ($search = $request->query('search')) {
            $query = $query->where(function ($q) use ($search) {
                $q->where('name', 'LIKE', "%{$search}%")
                    ->orWhere('code', 'LIKE', "%{$search}%")
                    ->orWhere('type', 'LIKE', "%{$search}%");
            });
        }

        if ($request->has('status')) {
            $query = $query->where('status', $request->query('status') === 'true');
        }

        if ($request->has('type')) {
            $query = $query->where('type', $request->query('type'));
        }

        if ($request->has('type_amount')) {
            $query = $query->where('type_amount', $request->query('type_amount'));
        }

        $orderBy = $request->query('order_by', 'created_at');
        $sort = $request->query('sort', 'desc');
        $query = $query->orderBy($orderBy, $sort);

        $promotions = $query->paginate($limit)->withQueryString();
        $promotionData = PromotionResource::collection($promotions)->response()->getData(true);
        $promotionDataCache = $this->remember(FrontendResource::PROMOTIONS->value, md5($request->fullUrl()), $promotionData);

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, [
            'data' => $promotionDataCache['data'] ?? [],
            'page' => $promotionDataCache['meta']['current_page'] ?? 0,
            'current_page' => $promotionDataCache['meta']['current_page'] ?? 0,
            'from' => $promotionDataCache['meta']['from'] ?? 0,
            'to' => $promotionDataCache['meta']['to'] ?? 0,
            'last_page' => $promotionDataCache['meta']['last_page'] ?? 0,
            'path' => $promotionDataCache['meta']['path'] ?? '',
            'per_page' => $promotionDataCache['meta']['per_page'] ?? 0,
            'total' => $promotionDataCache['meta']['total'] ?? 0,
            'next_page_url' => $promotionDataCache['links']['next'] ?? '',
            'prev_page_url' => $promotionDataCache['links']['prev'] ?? '',
            'last_page_url' => $promotionDataCache['links']['last'] ?? '',
            'first_page_url' => $promotionDataCache['links']['first'] ?? '',
        ]);
    }

    public function store(PromotionRequest $request): JsonResponse
    {
        try {
            $promotion = $this->repository->storePromotion($request);
            $this->flushTag(FrontendResource::PROMOTIONS->value);

            return $this->apiResponse(CREATED_PROMOTION_SUCCESSFULLY, 201, true, PromotionResource::make($promotion));
        } catch (MarvelException $e) {
            return $this->apiResponse(COULD_NOT_CREATE_THE_RESOURCE, 400, false);
        }
    }

    public function show(Request $request, string $id): JsonResponse
    {
        try {
            $promotion = $this->repository->findOrFail($id);

            return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, PromotionResource::make($promotion));
        } catch (Throwable $e) {
            return $this->apiResponse(NOT_FOUND, 404, false);
        }
    }

    public function update(UpdatePromotionRequest $request, string $id): JsonResponse
    {
        try {
            $promotion = $this->repository->updatePromotion($id, $request);
            $this->flushTag(FrontendResource::PROMOTIONS->value);

            return $this->apiResponse(UPDATED_PROMOTION_SUCCESSFULLY, 200, true, PromotionResource::make($promotion));
        } catch (MarvelException $e) {
            return $this->apiResponse(COULD_NOT_UPDATE_THE_RESOURCE, 400, false);
        }
    }

    public function destroy(string $id): JsonResponse
    {
        try {
            $promotion = $this->repository->findOrFail($id);
            $promotion->delete();
            $this->flushTag(FrontendResource::PROMOTIONS->value);

            return $this->apiResponse(DELETED_PROMOTION_SUCCESSFULLY, 200, true);
        } catch (Throwable $e) {
            return $this->apiResponse(COULD_NOT_DELETE_THE_RESOURCE, 400, false);
        }
    }
}
