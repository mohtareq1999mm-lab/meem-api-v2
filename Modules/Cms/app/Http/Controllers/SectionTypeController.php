<?php

namespace Modules\Cms\Http\Controllers;

use App\Enums\FrontendResource;
use App\Enums\Permission;
use App\Http\Controllers\CoreController;
use App\Traits\ApiResponse;
use App\Traits\HasCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Cms\Http\Requests\StoreSectionTypeRequest;
use Modules\Cms\Http\Requests\UpdateSectionTypeRequest;
use Modules\Cms\Models\SectionType;
use Modules\Cms\Services\SectionTypeService;

// Parity port of Marvel\Http\Controllers\SectionTypeController
// (legacy packages/marvel/src/Http/Controllers/SectionTypeController.php).
// Only index, show, settings and updateSettings are routed in legacy: the apiResource
// excludes store/update/destroy, so those methods (and their requests) are unreachable
// dead code kept for parity.
class SectionTypeController extends CoreController
{
    use ApiResponse, HasCache;

    public function __construct(
        private readonly SectionTypeService $sectionTypeService
    ) {
        $this->middleware('permission:'.Permission::VIEW_SECTION_TYPES, ['only' => ['index', 'show', 'settings', 'byType']]);
        $this->middleware('permission:'.Permission::CREATE_SECTION_TYPES, ['only' => ['store']]);
        $this->middleware('permission:'.Permission::UPDATE_SECTION_TYPES, ['only' => ['update', 'updateSettings']]);
        $this->middleware('permission:'.Permission::DELETE_SECTION_TYPES, ['only' => ['destroy']]);
    }

    public function index(): JsonResponse
    {
        $types = $this->sectionTypeService->getAll();

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, $types);
    }

    public function store(StoreSectionTypeRequest $request): JsonResponse
    {
        try {
            $type = $this->sectionTypeService->createType($request->validated());

            return $this->apiResponse(TYPE_CREATED_SUCCESSFULLY, 200, true, $type);
        } catch (\Exception $e) {
            return $this->apiResponse(SOMETHING_WENT_WRONG, 500, false);
        }
    }

    public function show(string $section_type): JsonResponse
    {
        $sectionType = is_numeric($section_type)
            ? $this->sectionTypeService->getById((int) $section_type)
            : $this->sectionTypeService->getByType($section_type);

        if (! $sectionType) {
            return $this->apiResponse(NOT_FOUND, 404, false);
        }

        $grouped = $this->sectionTypeService->getSettingsGrouped($sectionType->type);

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, $grouped);
    }

    public function update(UpdateSectionTypeRequest $request, SectionType $sectionType): JsonResponse
    {
        $type = $this->sectionTypeService->updateType($sectionType->id, $request->validated());

        return $this->apiResponse(TYPE_UPDATED_SUCCESSFULLY, 200, true, $type);
    }

    public function destroy(SectionType $sectionType): JsonResponse
    {
        $this->sectionTypeService->deleteType($sectionType->id);

        return $this->apiResponse(TYPE_DELETED_SUCCESSFULLY, 200, true);
    }

    public function settings(string $type): JsonResponse
    {
        $sectionType = $this->sectionTypeService->getByType($type);
        if (! $sectionType) {
            return $this->apiResponse(NOT_FOUND, 404, false);
        }
        $grouped = $this->sectionTypeService->getSettingsGrouped($type);

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, $grouped);
    }

    public function updateSettings(Request $request, string $type): JsonResponse
    {
        $request->validate([
            'front' => 'nullable|array',
            'back' => 'nullable|array',
        ]);

        $sectionType = $this->sectionTypeService->getByType($type);
        if (! $sectionType) {
            return $this->apiResponse(NOT_FOUND, 404, false);
        }

        try {
            $this->sectionTypeService->upsertSettings($sectionType->id, $request->only(['front', 'back']));
        } catch (\Exception $e) {
            return $this->apiResponse(SOMETHING_WENT_WRONG, 500, false);
        }

        // Invalidate the frontend content pages cache. Required in addition to the
        // SectionTypeSettingObserver because the bulk delete path uses a query
        // builder which does not fire Eloquent model events.
        $this->flushTag(FrontendResource::CONTENT_PAGES->value);

        $grouped = $this->sectionTypeService->getSettingsGrouped($type);

        return $this->apiResponse(SETTINGS_UPDATED_SUCCESSFULLY, 200, true, $grouped);
    }

    public function byType(string $type): JsonResponse
    {
        $sectionType = $this->sectionTypeService->getByType($type);
        if (! $sectionType) {
            return $this->apiResponse(NOT_FOUND, 404, false);
        }
        $grouped = $this->sectionTypeService->getSettingsGrouped($type);

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, $grouped);
    }
}
