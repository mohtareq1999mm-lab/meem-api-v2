<?php

namespace Modules\Cms\Http\Controllers;

use App\Enums\FrontendResource;
use App\Enums\Permission;
use App\Exceptions\MarvelException;
use App\Http\Controllers\CoreController;
use App\Traits\ApiResponse;
use App\Traits\HasCache;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Cms\Http\Requests\CreateFaqsRequest;
use Modules\Cms\Http\Requests\UpdateFaqsRequest;
use Modules\Cms\Http\Resources\FaqResource;
use Modules\Cms\Repositories\FaqsRepository;

// Parity port of Marvel\Http\Controllers\FaqsController
// (legacy packages/marvel/src/Http/Controllers/FaqsController.php lines 34-161).
// Legacy catches only MarvelException, so a missing id (ModelNotFoundException) reaches the
// global handler instead of the controller's own NOT_FOUND branch; kept as is.
class FaqsController extends CoreController
{
    use ApiResponse, HasCache;

    public function __construct(private readonly FaqsRepository $repository)
    {
        $this->middleware('permission:'.Permission::VIEW_FAQS, ['only' => ['index', 'show']]);
        $this->middleware('permission:'.Permission::CREATE_FAQ, ['only' => ['store']]);
        $this->middleware('permission:'.Permission::UPDATE_FAQ, ['only' => ['update', 'reorder']]);
        $this->middleware('permission:'.Permission::DELETE_FAQ, ['only' => ['destroy']]);
    }

    public function index(Request $request): JsonResponse
    {
        $limit = $request->limit ? $request->limit : 10;
        $order = $request->order;
        $sortedBy = $request->sortedBy ?? 'asc';

        $faqs = $this->repository->paginate($request, $limit, $order, $sortedBy);
        $faqData = FaqResource::collection($faqs)->response()->getData(true);
        $faqDataCache = $this->remember(FrontendResource::FAQS->value, md5($request->fullUrl()), $faqData);

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, [
            'data' => $faqDataCache['data'] ?? [],
            'page' => $faqDataCache['meta']['current_page'] ?? 0,
            'current_page' => $faqDataCache['meta']['current_page'] ?? 0,
            'from' => $faqDataCache['meta']['from'] ?? 0,
            'to' => $faqDataCache['meta']['to'] ?? 0,
            'last_page' => $faqDataCache['meta']['last_page'] ?? 0,
            'path' => $faqDataCache['meta']['path'] ?? '',
            'per_page' => $faqDataCache['meta']['per_page'] ?? 0,
            'total' => $faqDataCache['meta']['total'] ?? 0,
            'next_page_url' => $faqDataCache['links']['next'] ?? '',
            'prev_page_url' => $faqDataCache['links']['prev'] ?? '',
            'last_page_url' => $faqDataCache['links']['last'] ?? '',
            'first_page_url' => $faqDataCache['links']['first'] ?? '',
        ]);
    }

    public function store(CreateFaqsRequest $request): JsonResponse
    {
        try {
            $faq = $this->repository->storeFaqs($request);
            $this->flushTag(FrontendResource::FAQS->value);

            return $this->apiResponse(FAQ_CREATED_SUCCESSFULLY, 201, true, FaqResource::make($faq));
        } catch (MarvelException $e) {
            return $this->apiResponse(SOMETHING_WENT_WRONG, 500, false);
        }
    }

    public function show(string $id): JsonResponse
    {
        try {
            $faq = $this->repository->findOrFail($id);

            return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, FaqResource::make($faq));
        } catch (MarvelException $e) {
            return $this->apiResponse(NOT_FOUND, 404, false);
        }
    }

    public function update(UpdateFaqsRequest $request, string $id): JsonResponse
    {
        try {
            $request->merge(['id' => $id]);
            $faq = $this->updateFaqs($request);
            $this->flushTag(FrontendResource::FAQS->value);

            return $this->apiResponse(FAQ_UPDATED_SUCCESSFULLY, 200, true, FaqResource::make($faq));
        } catch (MarvelException $e) {
            return $this->apiResponse(SOMETHING_WENT_WRONG, 500, false);
        }
    }

    public function updateFaqs(UpdateFaqsRequest $request): mixed
    {
        $faqs = $this->repository->findOrFail($request['id']);

        return $this->repository->updateFaqs($request, $faqs);
    }

    public function reorder(Request $request): JsonResponse
    {
        try {
            $request->validate([
                'faqs' => 'required|array',
                'faqs.*' => 'required|exists:faqs,id',
            ]);
            $this->repository->reorder($request->faqs);

            return $this->apiResponse(FAQS_REORDERED_SUCCESSFULLY, 200, true);
        } catch (MarvelException $e) {
            return $this->apiResponse(SOMETHING_WENT_WRONG, 500, false);
        }
    }

    public function destroy(string $id, Request $request): JsonResponse
    {
        $request->merge(['id' => $id]);

        return $this->deleteFaq($request);
    }

    public function deleteFaq(Request $request): JsonResponse
    {
        try {
            $id = $request->id;
            $user = $request->user();
            if ($user && ($user->hasPermissionTo(Permission::DELETE_FAQ))) {
                $this->repository->findOrFail($id)->delete();
                $this->flushTag(FrontendResource::FAQS->value);

                return $this->apiResponse(FAQ_DELETED_SUCCESSFULLY, 200, true);
            }
            throw new AuthorizationException(NOT_AUTHORIZED);
        } catch (MarvelException $e) {
            throw new MarvelException(NOT_FOUND);
        }
    }
}
