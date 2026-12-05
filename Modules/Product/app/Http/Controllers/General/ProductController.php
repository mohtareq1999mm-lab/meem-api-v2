<?php

namespace Modules\Product\Http\Controllers\General;

use App\Contexts\ChannelContext;
use App\Enums\FrontendResource;
use App\Http\Controllers\CoreController;
use App\Services\General\ProductEngine\ProductStrategyResolver;
use App\Services\General\ProductService;
use App\Traits\ApiResponse;
use App\Traits\HasCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\CursorPaginator;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Modules\Catalog\Models\Category;
use Modules\Currency\Services\CurrencyService;
use Modules\Product\Http\Requests\ProductIndexRequest;
use Modules\Product\Http\Requests\ReviewCreateRequest;
use Modules\Product\Http\Requests\ReviewUpdateRequest;
use Modules\Product\Http\Resources\General\ProductCollectionMini;
use Modules\Product\Http\Resources\General\ProductMiniResource;
use Modules\Product\Http\Resources\General\ProductResource;
use Modules\Product\Http\Resources\General\ReviewResource;
use Modules\Product\Models\Product;

// Parity port of App\Http\Controllers\Api\General\ProductController, public reads only
// (legacy app/Http/Controllers/Api/General/ProductController.php lines 1-257: index 53-79,
// buildStrategyResponse 81-116, buildFallbackResponse 118-166, getProductBySlug 239-257).
// The review methods (259-287) were stripped by S22 and are restored by B4 (routes api.php 325-326).
class ProductController extends CoreController
{
    use ApiResponse, HasCache;

    private ProductService $productService;

    protected ProductStrategyResolver $productStrategyResolver;

    public function __construct(ProductService $productService, ProductStrategyResolver $productStrategyResolver)
    {
        $this->productService = $productService;
        $this->productStrategyResolver = $productStrategyResolver;
    }

    /**
     * List products with filtering, searching, and strategy-based display.
     *
     * Query Parameters:
     * - type (string): Product strategy type (e.g., 'index', 'best_product', 'new_arrivals').
     * - search (string): Full-text search term.
     * - limit (int): Results per page (max 100).
     * - order (string): Sort direction ('asc'|'desc').
     * - order_price (string): Sort by price ('asc'|'desc').
     * - category, brand, tag, tags: Filter keys (tag supports id or slug).
     * - rating, rating_min, rating_max: Rating filters.
     * - productsId (string): Comma-separated product IDs.
     * - categoriesId, brandsId, promotionsId, flashSalesId, bannersId, couponsId, slidersId: Relation ID filters.
     */
    public function index(ProductIndexRequest $request): JsonResponse
    {
        $type = $request->query('type', 'index');

        $order = $request->query('order', 'desc');
        if (! in_array($order, ['asc', 'desc'], true)) {
            $order = 'desc';
        }

        if (! empty($type)) {
            $tag = FrontendResource::PRODUCTS->value.'_'.$type;
            $build = fn () => $this->buildStrategyResponse($request, $type);
        } else {
            $tag = FrontendResource::PRODUCTS->value;
            $build = fn () => $this->buildFallbackResponse($request, $order);
        }

        $responseData = $this->shouldCache($request)
            ? $this->remember($tag, $this->currencyAwareCacheKey($request), $build)
            : $build();

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, $responseData);
    }

    /**
     * Build the listing payload for a registered product strategy type.
     * Executed only on a cache miss when the request is cacheable.
     */
    private function buildStrategyResponse(Request $request, string $type): array
    {
        $handler = $this->productStrategyResolver->resolve($type);
        $data = $handler->getProducts($request);

        $isPaginated = $data instanceof LengthAwarePaginator || $data instanceof CursorPaginator;

        $productIds = $isPaginated
            ? $data->getCollection()->pluck('id')
            : $data->pluck('id');

        $filters = [];
        if ($productIds->isNotEmpty()) {
            $query = Product::query()->whereIn('id', $productIds);
            $filters = $this->productService->getDynamicFilters($query);
        }

        if ($isPaginated) {
            $responseData = (new ProductCollectionMini($data))->toArray($request);
        } else {
            $total = $data->count();
            $responseData = [
                'data' => ProductMiniResource::collection($data),
                'links' => $this->buildSimpleLinks($request, $total),
            ];
        }

        $responseData['filters'] = $filters;
        $responseData['categories'] = $this->getCollectionCategories($productIds);

        return $responseData;
    }

    /**
     * Build the listing payload for the fallback (no-type) flow.
     * Executed only on a cache miss when the request is cacheable.
     */
    private function buildFallbackResponse(Request $request, string $order): array
    {
        $scoutQuery = $this->productService->buildScoutSearchQuery($request);

        if ($scoutQuery !== null) {
            $data = $scoutQuery->orderBy('id', $order)->paginate($this->productService->getLimit($request));
            $filters = $this->productService->getDynamicFilters(clone $scoutQuery);
        } else {
            $query = $this->productService->buildFilteredBaseQuery($request);
            $filters = $this->productService->getDynamicFilters(clone $query);

            if ($request->query('pagination') === 'cursor') {
                // Apply price ordering if requested for cursor pagination
                $orderPrice = $request->query('order_price');
                if (in_array($orderPrice, ['asc', 'desc'], true)) {
                    // Multi-column keyset pagination: ORDER BY price, id
                    // Both columns use the same direction for deterministic ordering
                    $data = $query->orderBy('price', $orderPrice)
                        ->orderBy('id', $orderPrice)
                        ->cursorPaginate($this->productService->getLimit($request))
                        ->withQueryString();
                } else {
                    // Single-column keyset pagination: ORDER BY id only
                    $data = $query->orderBy('id', $order)
                        ->cursorPaginate($this->productService->getLimit($request))
                        ->withQueryString();
                }
            } else {
                $orderPrice = $request->query('order_price');
                if (in_array($orderPrice, ['asc', 'desc'])) {
                    $query->orderBy('price', $orderPrice);
                }
                $data = $query->orderBy('id', $order)->paginate($this->productService->getLimit($request));
            }
        }

        $productIds = $data->getCollection()->pluck('id');
        $responseData = (new ProductCollectionMini($data))->toArray($request);
        $responseData['filters'] = $filters;
        $responseData['categories'] = $this->getCollectionCategories($productIds);

        return $responseData;
    }

    /**
     * Determine whether the request should read from and write to the cache.
     *
     * Requests that contain a "search" parameter bypass the cache entirely so
     * that search results always reflect up-to-date data.
     */
    private function shouldCache(Request $request): bool
    {
        return ! $request->has('search');
    }

    private function currencyAwareCacheKey(Request $request): string
    {
        // G3-F-02 fix: include the resolved channel alongside the currency —
        // home and fast-shipping channel requests share the same URL but must
        // never share a cache entry (live-proven cross-channel contamination).
        $channel = app(ChannelContext::class)->getChannel()->value;

        return md5($request->fullUrl().'|currency:'.app(CurrencyService::class)->getEffectiveCode().'|channel:'.$channel);
    }

    /**
     * Build a simple pagination links array for non-paginated collections.
     */
    private function buildSimpleLinks(Request $request, int $total): array
    {
        return [
            'current_page' => 1,
            'from' => $total > 0 ? 1 : null,
            'to' => $total,
            'last_page' => 1,
            'path' => $request->url(),
            'per_page' => $total,
            'total' => $total,
            'next_page_url' => null,
            'prev_page_url' => null,
            'last_page_url' => $request->fullUrlWithQuery(['page' => 1]),
            'first_page_url' => $request->fullUrlWithQuery(['page' => 1]),
        ];
    }

    /**
     * Extract active sub-categories that have products in the given set of product IDs.
     *
     * @param  Collection  $productIds
     * @return array<int, array<string, mixed>>
     */
    private function getCollectionCategories($productIds): array
    {
        if ($productIds->isEmpty()) {
            return [];
        }

        return Category::query()
            ->active()
            ->whereNotNull('parent_id')
            ->whereHas('products', fn ($q) => $q->whereIn('products.id', $productIds))
            ->get()
            ->map(fn ($cat) => [
                'id' => $cat->id,
                'name' => $cat->getTranslation('name', app()->getLocale()),
                'slug' => $cat->slug,
                'image' => [
                    'desktop' => $cat->getFirstMediaUrl('categories-desktop'),
                    'mobile' => $cat->getFirstMediaUrl('categories-mobile'),
                ],
            ])
            ->values()
            ->toArray();
    }

    /**
     * Get a single product by slug with related products and reviews.
     *
     * @return JsonResponse 404 if not found.
     */
    public function getProductBySlug(Request $request): JsonResponse
    {
        $slug = trim((string) $request->route('slug'));
        $limit = min(100, max(1, $request->integer('limit', 10)));
        $product = $this->productService->getProductBySlug($slug, $limit);

        if (! $product) {
            return $this->apiResponse(NOT_FOUND, 404, false);
        }

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, ProductResource::make($product));
    }

    /**
     * Add a product review.
     *
     * @return JsonResponse 404 if product not found.
     */
    public function addProductReview(ReviewCreateRequest $request, string $id): JsonResponse
    {
        $review = $this->productService->addProductReview($request, $id);

        if (! $review) {
            return $this->apiResponse(NOT_FOUND, 404, false);
        }

        return $this->apiResponse(REVIEW_CREATED_SUCCESSFULLY, 200, true, ReviewResource::make($review));
    }

    /**
     * Update a product review. Only the review author can update their review.
     *
     * @return JsonResponse 404 if review not found or not owned by user.
     */
    public function updateProductReview(ReviewUpdateRequest $request, string $id): JsonResponse
    {
        $review = $this->productService->updateProductReview($request, $id);

        if (! $review) {
            return $this->apiResponse(NOT_FOUND, 404, false);
        }

        return $this->apiResponse(REVIEW_UPDATED_SUCCESSFULLY, 200, true, ReviewResource::make($review));
    }
}
