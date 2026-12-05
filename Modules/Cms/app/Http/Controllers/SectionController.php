<?php

namespace Modules\Cms\Http\Controllers;

use App\Enums\FrontendResource;
use App\Enums\Permission;
use App\Http\Controllers\CoreController;
use App\Traits\ApiResponse;
use App\Traits\HasCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Cms\Http\Requests\StoreSectionRequest;
use Modules\Cms\Http\Requests\UpdateSectionRequest;
use Modules\Cms\Http\Resources\SectionResource;
use Modules\Cms\Models\ContentPage;
use Modules\Cms\Models\Section;
use Modules\Cms\Models\SectionType;
use Modules\Cms\Services\SectionTypeService;

// Parity port of Marvel\Http\Controllers\SectionController
// (legacy packages/marvel/src/Http/Controllers/SectionController.php).
// Legacy quirks kept: store returns 200 (not 201) and attaches the new section to the
// first content page; the endpoint defaults to `general/{type}`; reorder catches any
// exception and answers 500.
class SectionController extends CoreController
{
    use ApiResponse, HasCache;

    public function __construct(
        private readonly SectionTypeService $sectionTypeService
    ) {
        $this->middleware('permission:'.Permission::VIEW_SECTIONS, ['only' => ['index', 'show', 'getTypeSection']]);
        $this->middleware('permission:'.Permission::CREATE_SECTIONS, ['only' => ['store']]);
        $this->middleware('permission:'.Permission::UPDATE_SECTIONS, ['only' => ['update', 'reorder', 'toggleStatus']]);
        $this->middleware('permission:'.Permission::DELETE_SECTIONS, ['only' => ['destroy']]);
    }

    public function index(): JsonResponse
    {
        $sections = Section::ordered()->with('sectionType.settings')->get();

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, SectionResource::collection($sections));
    }

    public function store(StoreSectionRequest $request): JsonResponse
    {
        $data = $request->validated();
        $data['endpoint'] = $data['endpoint'] ?? 'general/'.$data['type'];

        if (! isset($data['title']) && $request->has('title')) {
            $data['title'] = $request->input('title');
        }

        $section = Section::create($data);
        $page = ContentPage::first();
        if ($page) {
            $section->update(['content_page_id' => $page->id]);
        }
        $section->loadMissing('sectionType.settings');

        return $this->apiResponse(SECTION_CREATED_SUCCESSFULLY, 200, true, SectionResource::make($section));
    }

    public function show(Section $section): JsonResponse
    {
        $section->loadMissing('sectionType.settings');

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, SectionResource::make($section));
    }

    public function update(UpdateSectionRequest $request, Section $section): JsonResponse
    {
        $data = $request->validated();

        if (! isset($data['title']) && $request->has('title')) {
            $data['title'] = $request->input('title');
        }

        $section->update($data);
        $section->loadMissing('sectionType.settings');

        return $this->apiResponse(SECTION_UPDATED_SUCCESSFULLY, 200, true, SectionResource::make($section));
    }

    public function destroy(Section $section): JsonResponse
    {
        $section->delete();

        return $this->apiResponse(SECTION_DELETED_SUCCESSFULLY, 200, true);
    }

    public function reorder(Request $request): JsonResponse
    {
        $request->validate([
            'sections' => 'required|array',
            'sections.*' => 'required|integer|distinct|exists:sections,id',
        ]);

        try {
            Section::setNewOrder($request->sections);
            $this->flushTag(FrontendResource::CONTENT_PAGES->value);

            return $this->apiResponse(SECTIONS_REORDERED_SUCCESSFULLY, 200, true);
        } catch (\Exception $e) {
            return $this->apiResponse(SOMETHING_WENT_WRONG, 500, false);
        }
    }

    public function toggleStatus(Section $section): JsonResponse
    {
        $section->is_active = ! $section->is_active;
        $section->save();
        $section->loadMissing('sectionType.settings');

        return $this->apiResponse(UPDATE_DATA_SUCCESSFULLY, 200, true, SectionResource::make($section));
    }

    public function getTypeSection(): JsonResponse
    {
        $this->sectionTypeService->ensureHeroTypeExists();
        $types = Section::get()->pluck('type')
            ->merge(SectionType::pluck('type'))
            ->unique();

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, $types);
    }
}
