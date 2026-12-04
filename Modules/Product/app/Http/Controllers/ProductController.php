<?php

namespace Modules\Product\Http\Controllers;

use App\Audit\ActivityAuditService;
use App\Enums\FrontendResource;
use App\Enums\ItemType;
use App\Enums\Permission;
use App\Exceptions\MarvelException;
use App\Http\Controllers\CoreController;
use App\Traits\ApiResponse;
use App\Traits\HasCache;
use Exception;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Modules\Product\Http\Requests\BulkDeleteProductsRequest;
use Modules\Product\Http\Requests\ProductCreateRequest;
use Modules\Product\Http\Requests\ProductUpdateRequest;
use Modules\Product\Http\Resources\ProductCollection;
use Modules\Product\Http\Resources\ProductResource;
use Modules\Product\Models\Product;
use Modules\Product\Repositories\ProductRepository;

// Parity port of Marvel\Http\Controllers\ProductController, admin methods only
// (legacy packages/marvel/src/Http/Controllers/ProductController.php lines 98-522:
// constructor 98-121, index 123-237, store 238-320, show 321-369, update 370-414,
// destroy 415-436, destroyAll 437-481, destroyBulk 482-522).
// Deviations (docs/specs/catalog/tickets/K6a-products-admin.md): S4 no Prettus base,
// S13 WMS (validateInitialPlacement, productLocations loads), S14 banner/slider
// filters and loads, S16 flash_sale filter and load, S19 related-products and
// reviews are not loaded on show (public read is K6b), S20 not-found maps to
// MarvelException(NOT_FOUND) because MarvelNotFoundException is not ported.
class ProductController extends CoreController
{
    use ApiResponse, HasCache;

    public function __construct(private readonly ProductRepository $repository)
    {
        $this->middleware('permission:'.Permission::VIEW_PRODUCTS, ['only' => ['index', 'show']]);
        $this->middleware('permission:'.Permission::CREATE_PRODUCT, ['only' => ['store']]);
        $this->middleware('permission:'.Permission::UPDATE_PRODUCT, ['only' => ['update']]);
        $this->middleware('permission:'.Permission::DELETE_PRODUCT, ['only' => ['destroy', 'destroyBulk']]);
        $this->middleware('permission:'.Permission::DELETE_ALL_PRODUCTS, ['only' => ['destroyAll']]);
    }

    public function index(Request $request)
    {
        $limit = $request->limit ? $request->limit : 15;
        $term = trim((string) $request->get('search', ''));
        $sort = trim((string) $request->get('sort', ''));
        $orderBy = trim((string) $request->get('orderBy', 'created_at'));
        $orderDir = trim((string) $request->get('orderDir', 'desc'));

        $products = $this->fetchProducts($request)->with(['variations', 'categories', 'barcodes']);

        if ($term !== '') {
            $this->applyProductSearch($products, $term, app()->getLocale());
        }

        $sortable = ['created_at', 'updated_at', 'name', 'price', 'sold_quantity', 'sku', 'id'];
        if ($sort !== '') {
            $dir = strtolower($sort) === 'asc' ? 'asc' : 'desc';
            $products = $products->orderBy('created_at', $dir);
        } elseif (in_array($orderBy, $sortable)) {
            $dir = strtolower($orderDir) === 'asc' ? 'asc' : 'desc';
            if ($orderBy === 'name') {
                $products = $products->orderBy('name->'.app()->getLocale(), $dir);
            } else {
                $products = $products->orderBy($orderBy, $dir);
            }
        } else {
            $products = $products->orderBy('created_at', 'desc');
        }

        $products = $products->paginate($limit)->withQueryString();
        $productsCache = $this->remember(FrontendResource::PRODUCTS->value, md5($request->fullUrl()), $products);
        $data = new ProductCollection($productsCache);

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, $data);
    }

    /**
     * @param  Builder<Product>  $query
     */
    private function applyProductSearch(Builder $query, string $term, string $locale): void
    {
        $query->where(function (Builder $builder) use ($term, $locale) {
            $this->applyTranslatableLike($builder, 'name', $term, $locale);

            $builder->orWhere(function (Builder $sub) use ($term, $locale) {
                $this->applyTranslatableLike($sub, 'description', $term, $locale);
            });

            $builder->orWhere('sku', 'like', "%{$term}%");

            $builder->orWhereHas('variations', function (Builder $variantQuery) use ($term) {
                $variantQuery->where('sku', 'like', "%{$term}%");
            });
        });
    }

    /**
     * @param  Builder<Product>  $query
     */
    private function applyTranslatableLike(Builder $query, string $field, string $term, string $locale): void
    {
        $query->where(function ($q) use ($field, $term, $locale) {
            $q->where($field.'->'.$locale, 'like', "%$term%")
                ->orWhere($field, 'like', "%$term%");
        });
    }

    /**
     * @return Builder<Product>
     */
    private function fetchProducts(Request $request): Builder
    {
        $products_query = $this->repository->query();

        if ($request->has('status') && $request->status !== null) {
            $products_query = $products_query->where('status', '=', $request->status);
        }

        if ($request->filled('item_type') && in_array($request->item_type, ItemType::getValues(), true)) {
            $products_query = $products_query->where('item_type', '=', $request->item_type);
        }

        if ($request->has('category')) {
            $categorySlug = trim((string) $request->category);
            $products_query->whereHas('categories', function (Builder $q) use ($categorySlug) {
                $q->where('slug', $categorySlug);
            });
        }

        return $products_query;
    }

    public function store(ProductCreateRequest $request)
    {
        $product = $this->repository->storeProduct($request);
        $product->loadMissing(['crossSellProductsAdmin']);
        $this->flushTag(FrontendResource::PRODUCTS->value);

        return $this->apiResponse(CREATE_PRODUCT_SUCCESSFULLY, 201, true, ProductResource::make($product));
    }

    public function show(Request $request, $id)
    {
        try {
            $product = Product::query()
                ->where('id', $id)
                ->orWhere('slug', $id)
                ->firstOrFail();
            $product->load(['variations', 'categories', 'brands', 'tags', 'barcodes', 'crossSellProductsAdmin']);

            return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, ProductResource::make($product));
        } catch (Exception $e) {
            throw new MarvelException(NOT_FOUND);
        }
    }

    public function update(ProductUpdateRequest $request, $id)
    {
        $request->merge(['id' => $id]);
        $product = $this->repository->updateProduct($request, $request->id);
        $product->loadMissing(['crossSellProductsAdmin']);
        $this->flushTag(FrontendResource::PRODUCTS->value);

        return $this->apiResponse(UPDATE_PRODUCT_SUCCESSFULLY, 200, true, ProductResource::make($product));
    }

    public function destroy(Request $request, $id)
    {
        try {
            $product = $this->repository->findOrFail($id);
            $product->delete();
            $this->flushTag(FrontendResource::PRODUCTS->value);

            return $this->apiResponse(DELETE_PRODUCT_SUCCESSFULLY, 200, true);
        } catch (ModelNotFoundException $e) {
            throw new MarvelException(NOT_FOUND);
        } catch (Exception $e) {
            throw new MarvelException(SOMETHING_WENT_WRONG);
        }
    }

    public function destroyAll(Request $request)
    {
        if (! $request->boolean('confirm')) {
            return $this->apiResponse(__('message.MESSAGE.DESTROY_ALL_CONFIRMATION_REQUIRED'), 422, false);
        }

        $batchUuid = (string) Str::uuid();
        $reason = $request->input('reason');

        try {
            $count = Product::count();
            Product::chunk(100, function ($products) {
                foreach ($products as $product) {
                    $this->deleteProduct($product);
                }
            });

            ActivityAuditService::recordBatch(
                'products',
                'destroy_all',
                __('activity.destroy_all_products'),
                context: ['source' => 'api', 'batch_uuid' => $batchUuid],
                properties: ['affected_count' => $count],
                batchUuid: $batchUuid,
                reason: $reason,
            );

            return $this->apiResponse(PRODUCTS_DELETED_SUCCESSFULLY, 200, true, [
                'deleted_count' => $count,
                'batch_uuid' => $batchUuid,
            ]);
        } catch (Exception $e) {
            throw new MarvelException(SOMETHING_WENT_WRONG);
        }
    }

    public function destroyBulk(BulkDeleteProductsRequest $request): JsonResponse
    {
        try {
            $ids = $request->input('ids');
            $batchUuid = (string) Str::uuid();
            $reason = $request->input('reason');

            Product::whereIn('id', $ids)->chunk(100, function ($products) {
                foreach ($products as $product) {
                    $this->deleteProduct($product);
                }
            });

            ActivityAuditService::recordBatch(
                'products',
                'bulk_delete',
                __('activity.products_bulk_deleted'),
                context: ['source' => 'api', 'batch_uuid' => $batchUuid],
                properties: ['deleted_ids' => $ids, 'affected_count' => count($ids)],
                batchUuid: $batchUuid,
                reason: $reason,
            );

            $this->flushTag(FrontendResource::PRODUCTS->value);

            return $this->apiResponse(PRODUCTS_DELETED_SUCCESSFULLY, 200, true, [
                'deleted_ids' => $ids,
                'batch_uuid' => $batchUuid,
            ]);
        } catch (MarvelException $e) {
            throw new MarvelException($e->getMessage());
        }
    }

    private function deleteProduct(Product $product): void
    {
        $product->delete();
        $this->flushTag(FrontendResource::PRODUCTS->value);
    }
}
