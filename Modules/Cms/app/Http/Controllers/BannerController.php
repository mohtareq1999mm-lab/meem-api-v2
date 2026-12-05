<?php

namespace Modules\Cms\Http\Controllers;

use App\Enums\FrontendResource;
use App\Enums\Permission;
use App\Http\Controllers\CoreController;
use App\Traits\ApiResponse;
use App\Traits\HasCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Cms\Http\Requests\BannerCreateRequest;
use Modules\Cms\Http\Requests\BannerUpdateRequest;
use Modules\Cms\Http\Resources\BannerResource;
use Modules\Cms\Repositories\BannerRepository;

// Parity port of Marvel\Http\Controllers\BannerController
// (legacy packages/marvel/src/Http/Controllers/BannerController.php lines 15-135).
class BannerController extends CoreController
{
    use ApiResponse, HasCache;

    public function __construct(private readonly BannerRepository $repository)
    {
        $this->middleware('permission:'.Permission::VIEW_BANNERS, ['only' => ['index', 'show']]);
        $this->middleware('permission:'.Permission::CREATE_BANNERS, ['only' => ['store']]);
        $this->middleware('permission:'.Permission::UPDATE_BANNERS, ['only' => ['update', 'changeStatus', 'reorder']]);
        $this->middleware('permission:'.Permission::DELETE_BANNERS, ['only' => ['destroy']]);
    }

    public function index(): JsonResponse
    {
        $banners = $this->repository->getBanners();
        $bannerData = BannerResource::collection($banners)->response()->getData(true);

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, [
            'data' => $bannerData['data'] ?? [],
            'page' => $bannerData['meta']['current_page'] ?? 0,
            'current_page' => $bannerData['meta']['current_page'] ?? 0,
            'from' => $bannerData['meta']['from'] ?? 0,
            'to' => $bannerData['meta']['to'] ?? 0,
            'last_page' => $bannerData['meta']['last_page'] ?? 0,
            'path' => $bannerData['meta']['path'] ?? '',
            'per_page' => $bannerData['meta']['per_page'] ?? 0,
            'total' => $bannerData['meta']['total'] ?? 0,
            'next_page_url' => $bannerData['links']['next'] ?? '',
            'prev_page_url' => $bannerData['links']['prev'] ?? '',
            'last_page_url' => $bannerData['links']['last'] ?? '',
            'first_page_url' => $bannerData['links']['first'] ?? '',
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(BannerCreateRequest $request): JsonResponse
    {
        try {
            $banner = $this->repository->createBanner($request);
            $banner->load('products');
            $this->flushTag(FrontendResource::BANNERS->value);

            return $this->apiResponse(BANNER_CREATED_SUCCESSFULLY, 200, true, BannerResource::make($banner));
        } catch (\Exception $e) {
            return $this->apiResponse(SOMETHING_WENT_WRONG, 500, false);
        }
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id): JsonResponse
    {
        try {
            $banner = $this->repository->findOrFail($id);

            return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, BannerResource::make($banner));
        } catch (\Exception $e) {
            return $this->apiResponse(NOT_FOUND, 404, false);
        }
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(BannerUpdateRequest $request, string $id): JsonResponse
    {
        try {
            $banner = $this->repository->updateBanner($request, $id);
            $banner->load('products');
            $this->flushTag(FrontendResource::BANNERS->value);

            return $this->apiResponse(BANNER_UPDATED_SUCCESSFULLY, 200, true, BannerResource::make($banner));
        } catch (\Exception $e) {
            return $this->apiResponse(NOT_FOUND, 404, false);
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id): JsonResponse
    {
        try {
            $banner = $this->repository->findOrFail($id);
            $banner->delete();
            $this->flushTag(FrontendResource::BANNERS->value);

            return $this->apiResponse(BANNER_DELETED_SUCCESSFULLY, 200, true);
        } catch (\Exception $e) {
            return $this->apiResponse(NOT_FOUND, 404, false, null);
        }
    }

    public function changeStatus(Request $request): JsonResponse
    {
        $request->validate([
            'id' => 'required|exists:banners,id',
        ]);
        $banner = $this->repository->changeStatus($request->id);
        if (! $banner) {
            return $this->apiResponse(SOMETHING_WENT_WRONG, 500, false);
        }
        $this->flushTag(FrontendResource::BANNERS->value);

        return $this->apiResponse(BANNER_STATUS_CHANGED, 200, true, BannerResource::make($banner));
    }

    public function reorder(Request $request): JsonResponse
    {
        $request->validate([
            'banners' => 'required|array',
            'banners.*' => 'required|exists:banners,id',
        ]);
        try {
            $this->repository->reorder($request->banners);
            $this->flushTag(FrontendResource::BANNERS->value);

            return $this->apiResponse(BANNERS_REORDERED_SUCCESSFULLY, 200, true);
        } catch (\Exception $e) {
            return $this->apiResponse(SOMETHING_WENT_WRONG, 500, false);
        }
    }
}
