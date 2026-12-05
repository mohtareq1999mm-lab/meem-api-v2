<?php

namespace Modules\Cms\Http\Controllers;

use App\Enums\FrontendResource;
use App\Enums\Permission;
use App\Http\Controllers\CoreController;
use App\Traits\ApiResponse;
use App\Traits\HasCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Cms\Http\Requests\SliderCreateRequest;
use Modules\Cms\Http\Requests\SliderUpdateRequest;
use Modules\Cms\Http\Resources\SliderResource;
use Modules\Cms\Repositories\SliderRepository;

// Parity port of Marvel\Http\Controllers\SliderController
// (legacy packages/marvel/src/Http/Controllers/SliderController.php lines 15-138).
class SliderController extends CoreController
{
    use ApiResponse, HasCache;

    public function __construct(private readonly SliderRepository $repository)
    {
        $this->middleware('permission:'.Permission::VIEW_SLIDER)->only(['index', 'show']);
        $this->middleware('permission:'.Permission::CREATE_SLIDER)->only('store');
        $this->middleware('permission:'.Permission::UPDATE_SLIDER)->only(['update', 'changeStatus', 'reorder']);
        $this->middleware('permission:'.Permission::DELETE_SLIDER)->only('destroy');
    }

    public function index(Request $request): JsonResponse
    {
        $sliders = $this->repository->getSliders($request);
        $data = SliderResource::collection($sliders)->response()->getData(true);
        $dataCache = $this->remember(FrontendResource::SLIDERS->value, md5($request->fullUrl()), $data);

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, [
            'data' => $dataCache['data'] ?? [],
            'page' => $dataCache['meta']['current_page'] ?? 0,
            'current_page' => $dataCache['meta']['current_page'] ?? 0,
            'from' => $dataCache['meta']['from'] ?? 0,
            'to' => $dataCache['meta']['to'] ?? 0,
            'last_page' => $dataCache['meta']['last_page'] ?? 0,
            'path' => $dataCache['meta']['path'] ?? '',
            'per_page' => $dataCache['meta']['per_page'] ?? 0,
            'total' => $dataCache['meta']['total'] ?? 0,
            'next_page_url' => $dataCache['links']['next'] ?? '',
            'prev_page_url' => $dataCache['links']['prev'] ?? '',
            'last_page_url' => $dataCache['links']['last'] ?? '',
            'first_page_url' => $dataCache['links']['first'] ?? '',
        ]);
    }

    public function store(SliderCreateRequest $request): JsonResponse
    {
        try {
            $slider = $this->repository->createSlider($request);
            $slider->load('products');
            $this->flushTag(FrontendResource::SLIDERS->value);

            return $this->apiResponse(SLIDER_CREATED_SUCCESSFULLY, 200, true, SliderResource::make($slider));
        } catch (\Exception $e) {
            return $this->apiResponse(SOMETHING_WENT_WRONG, 500, false);
        }
    }

    public function show(string $id): JsonResponse
    {
        try {
            $slider = $this->repository->findOrFail($id);
            $slider->load('products');

            return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, SliderResource::make($slider));
        } catch (\Exception $e) {
            return $this->apiResponse(NOT_FOUND, 404, false);
        }
    }

    public function update(SliderUpdateRequest $request, string $id): JsonResponse
    {
        try {
            $slider = $this->repository->updateSlider($request, $id);
            $slider->load('products');
            $this->flushTag(FrontendResource::SLIDERS->value);

            return $this->apiResponse(SLIDER_UPDATED_SUCCESSFULLY, 200, true, SliderResource::make($slider));
        } catch (\Exception $e) {
            return $this->apiResponse(NOT_FOUND, 404, false);
        }
    }

    public function destroy(string $id): JsonResponse
    {
        try {
            $slider = $this->repository->findOrFail($id);
            $slider->delete();
            $this->flushTag(FrontendResource::SLIDERS->value);

            return $this->apiResponse(SLIDER_DELETED_SUCCESSFULLY, 200, true);
        } catch (\Exception $e) {
            return $this->apiResponse(NOT_FOUND, 404, false, null);
        }
    }

    public function changeStatus(Request $request): JsonResponse
    {
        $request->validate([
            'id' => 'required|exists:sliders,id',
        ]);
        $slider = $this->repository->changeStatus($request->id);
        $slider->load('products');
        $this->flushTag(FrontendResource::SLIDERS->value);

        return $this->apiResponse(SLIDER_STATUS_CHANGED, 200, true, SliderResource::make($slider));
    }

    public function reorder(Request $request): JsonResponse
    {
        $request->validate([
            'sliders' => 'required|array',
            'sliders.*' => 'required|exists:sliders,id',
        ]);
        try {
            $this->repository->reorder($request->sliders);
            $this->flushTag(FrontendResource::SLIDERS->value);

            return $this->apiResponse(SLIDERS_REORDERED_SUCCESSFULLY, 200, true);
        } catch (\Exception $e) {
            return $this->apiResponse(SOMETHING_WENT_WRONG, 500, false);
        }
    }
}
