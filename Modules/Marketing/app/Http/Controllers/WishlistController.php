<?php

namespace Modules\Marketing\Http\Controllers;

use App\Exceptions\MarvelException;
use App\Http\Controllers\CoreController;
use App\Traits\ApiResponse;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Marketing\Http\Requests\WishlistCreateRequest;
use Modules\Marketing\Http\Resources\WishlistResource;
use Modules\Marketing\Models\Wishlist;
use Modules\Marketing\Repositories\WishlistRepository;
use Modules\Product\Models\Product;
use Symfony\Component\HttpKernel\Exception\HttpException;

// Parity port of Marvel\Http\Controllers\WishlistController
// (legacy packages/marvel/src/Http/Controllers/WishlistController.php, all lines).
class WishlistController extends CoreController
{
    use ApiResponse;

    public function __construct(private readonly WishlistRepository $repository) {}

    public function index(Request $request): JsonResponse
    {
        $limit = $request->limit ? $request->limit : 15;
        $wishlist = Wishlist::where('user_id', $request->user()->id)->get();

        $productIds = $wishlist->pluck('product_id');
        $variantIds = $wishlist->pluck('product_variant_id')->filter();
        $products = Product::whereIn('id', $productIds)
            ->with([
                'variations' => function ($query) use ($variantIds) {
                    $query->whereIn('id', $variantIds);
                },
                'variations.attributeProducts.attributeValue.attribute',
            ])
            ->paginate($limit);
        $data = WishlistResource::collection($products)->response()->getData(true);

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, [
            'data' => $data['data'] ?? [],
            'page' => $data['meta']['current_page'] ?? 0,
            'current_page' => $data['meta']['current_page'] ?? 0,
            'from' => $data['meta']['from'] ?? 0,
            'to' => $data['meta']['to'] ?? 0,
            'last_page' => $data['meta']['last_page'] ?? 0,
            'path' => $data['meta']['path'] ?? '',
            'per_page' => $data['meta']['per_page'] ?? 0,
            'total' => $data['meta']['total'] ?? 0,
            'next_page_url' => $data['links']['next'] ?? '',
            'prev_page_url' => $data['links']['prev'] ?? '',
            'last_page_url' => $data['links']['last'] ?? '',
            'first_page_url' => $data['links']['first'] ?? '',
        ]);
    }

    public function store(WishlistCreateRequest $request): JsonResponse
    {
        try {
            $wishlist = $this->repository->storeWishlist($request);

            return $this->apiResponse(ADDED_TO_WISHLIST_SUCCESSFULLY, 200, true, $wishlist);
        } catch (MarvelException $th) {
            throw new MarvelException(SOMETHING_WENT_WRONG);
        } catch (HttpException $th) {
            return $this->apiResponse(ALREADY_ADDED_TO_WISHLIST_FOR_THIS_PRODUCT, $th->getStatusCode(), false);
        }
    }

    public function toggle(WishlistCreateRequest $request): JsonResponse
    {
        try {
            $result = $this->repository->toggleWishlist($request);

            return $this->apiResponse($result ? ADDED_TO_WISHLIST_SUCCESSFULLY : REMOVED_FROM_WISHLIST_SUCCESSFULLY, 200, true);
        } catch (MarvelException $th) {
            throw new MarvelException(SOMETHING_WENT_WRONG);
        }
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $request->merge(['id' => $id]);
        if ($request->query('product_variant_id')) {
            $request->merge(['product_variant_id' => $request->query('product_variant_id')]);
        }
        $deletedWishlist = $this->delete($request);

        return $this->apiResponse(REMOVED_FROM_WISHLIST_SUCCESSFULLY, 200, true, $deletedWishlist);
    }

    public function delete(Request $request): bool
    {
        if (! $request->user()) {
            throw new AuthorizationException(NOT_AUTHORIZED);
        }
        $product = Product::where('id', $request->id)->first();
        if (! $product) {
            throw new MarvelException(NOT_FOUND);
        }
        $wishlist = Wishlist::where('product_id', $product->id)
            ->where('user_id', auth()->id())
            ->when($request->product_variant_id, function ($query) use ($request) {
                $query->where('product_variant_id', $request->product_variant_id);
            }, function ($query) {
                $query->whereNull('product_variant_id');
            })
            ->first();
        if (! empty($wishlist)) {
            return (bool) $wishlist->delete();
        }
        throw new MarvelException(NOT_FOUND);
    }

    public function in_wishlist(Request $request, string $product_id): JsonResponse
    {
        $request->merge(['product_id' => $product_id]);

        $data = $this->inWishlist($request);

        return $this->apiResponse(null, 200, true, $data);
    }

    public function inWishlist(Request $request): bool
    {
        if (auth()->user() && ! empty(Wishlist::where('product_id', $request->product_id)->where('user_id', auth()->user()->id)->first())) {
            return true;
        }

        return false;
    }
}
