<?php

namespace Modules\Product\Http\Controllers;

use App\Enums\Permission;
use App\Http\Controllers\CoreController;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Product\Http\Resources\ReviewResource;
use Modules\Product\Models\Review;
use Modules\Product\Repositories\ReviewRepository;

// Parity port of Marvel\Http\Controllers\ReviewController
// (legacy packages/marvel/src/Http/Controllers/ReviewController.php, all lines). Legacy store/update/updateReview
// have no route (apiResource ->except(['store', 'update'])) and are not ported.
class ReviewController extends CoreController
{
    use ApiResponse;

    public function __construct(private readonly ReviewRepository $repository)
    {
        $this->middleware('permission:'.Permission::APPROVE_REVIEWS, ['only' => ['toggleApproveReview']]);
        $this->middleware('permission:'.Permission::DELETE_REVIEWS, ['only' => ['destroy']]);
    }

    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'product_id' => 'required|integer|exists:products,id',
        ]);
        $limit = $request->limit ? $request->limit : 15;

        $data = Review::where('product_id', $request['product_id'])->paginate($limit);

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, ReviewResource::collection($data));
    }

    public function show(string $id): JsonResponse
    {
        $review = Review::findOrFail($id);

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, ReviewResource::make($review));
    }

    public function destroy(string $id): JsonResponse
    {
        $review = Review::findOrFail($id);
        $review->delete();

        return $this->apiResponse(REVIEW_DELETED_SUCCESSFULLY, 200, true);
    }

    public function toggleApproveReview(string $id): JsonResponse
    {
        $review = $this->repository->toggleApprove($id);

        return $this->apiResponse(REVIEW_UPDATED_SUCCESSFULLY, 200, true, ReviewResource::make($review));
    }
}
