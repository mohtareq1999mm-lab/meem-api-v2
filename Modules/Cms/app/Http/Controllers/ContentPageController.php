<?php

namespace Modules\Cms\Http\Controllers;

use App\Enums\FrontendResource;
use App\Enums\Permission;
use App\Http\Controllers\CoreController;
use App\Traits\ApiResponse;
use App\Traits\HasCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Modules\Cms\Http\Requests\AttachSectionsRequest;
use Modules\Cms\Http\Requests\StoreContentPageRequest;
use Modules\Cms\Http\Requests\UpdateContentPageRequest;
use Modules\Cms\Http\Resources\ContentPageResource;
use Modules\Cms\Models\ContentPage;

// Parity port of Marvel\Http\Controllers\ContentPageController
// (legacy packages/marvel/src/Http/Controllers/ContentPageController.php).
// Quirks kept: index is fixed at 15 per page; store is 201 and slugs the English title;
// attach-sections with an empty list detaches every section and answers the delete message.
class ContentPageController extends CoreController
{
    use ApiResponse, HasCache;

    public function __construct()
    {
        $this->middleware('permission:'.Permission::VIEW_CONTENT_PAGES, ['only' => ['index', 'show']]);
        $this->middleware('permission:'.Permission::CREATE_CONTENT_PAGES, ['only' => ['store']]);
        $this->middleware('permission:'.Permission::UPDATE_CONTENT_PAGES, ['only' => ['update', 'attachSections', 'toggleActive']]);
        $this->middleware('permission:'.Permission::DELETE_CONTENT_PAGES, ['only' => ['destroy']]);
    }

    public function index(Request $request): JsonResponse
    {
        $pages = ContentPage::with([
            'sections' => function ($query) {
                $query->with('sectionType.settings');
            },
        ])->paginate(15);

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, ContentPageResource::collection($pages));
    }

    public function show(ContentPage $content_page): JsonResponse
    {
        $content_page->load([
            'sections' => function ($query) {
                $query->with('sectionType.settings');
            },
        ]);

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, ContentPageResource::make($content_page));
    }

    public function store(StoreContentPageRequest $request): JsonResponse
    {
        $data = $request->only(['title']);
        $data['slug'] = Str::slug($data['title']['en']);
        $page = ContentPage::create($data + ['is_active' => true]);

        return $this->apiResponse(CREATE_DATA_SUCCESSFULLY, 201, true, ContentPageResource::make($page));
    }

    public function update(UpdateContentPageRequest $request, $id): JsonResponse
    {
        $content_page = ContentPage::find($id);
        if (! $content_page) {
            return $this->apiResponse(NOT_FOUND, 404, false);
        }
        $content_page->update($request->only(['title', 'is_active']));
        $content_page->load([
            'sections' => function ($query) {
                $query->with('sectionType.settings');
            },
        ]);

        return $this->apiResponse(UPDATE_DATA_SUCCESSFULLY, 200, true, ContentPageResource::make($content_page));
    }

    /**
     * Attach existing sections to the page by IDs provided in request.sections.
     */
    public function attachSections(AttachSectionsRequest $request, ContentPage $content_page): JsonResponse
    {
        // The detach path is a query-builder update that fires no model events, so flush here.
        $this->flushTag(FrontendResource::CONTENT_PAGES->value);

        $sectionIds = $request->input('sections', []);

        if (empty($sectionIds)) {
            $content_page->sections()->update(['content_page_id' => null]);

            return $this->apiResponse(DELETE_DATA_SUCCESSFULLY, 200, true);
        }

        $content_page->attachSectionsByIds($sectionIds);
        $content_page->load([
            'sections' => function ($query) {
                $query->with('sectionType.settings');
            },
        ]);

        return $this->apiResponse(UPDATE_DATA_SUCCESSFULLY, 200, true, ContentPageResource::make($content_page));
    }

    public function destroy(ContentPage $content_page): JsonResponse
    {
        $content_page->delete();

        return $this->apiResponse(DELETE_DATA_SUCCESSFULLY, 200, true);
    }

    public function toggleActive(ContentPage $content_page): JsonResponse
    {
        $content_page->is_active = ! $content_page->is_active;
        $content_page->save();

        return $this->apiResponse(UPDATE_DATA_SUCCESSFULLY, 200, true, ContentPageResource::make($content_page));
    }
}
