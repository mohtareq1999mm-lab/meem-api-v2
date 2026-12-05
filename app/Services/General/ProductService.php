<?php

namespace App\Services\General;

use App\Services\Pricing\ProductPricingService;
use App\Services\Tax\ProductTaxPresenter;
use App\Traits\HasChannelFilter;
use App\Traits\MediaManager;
use Carbon\Carbon;
use Closure;
use Exception;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Catalog\Models\Attribute;
use Modules\Catalog\Models\Brand;
use Modules\Catalog\Models\Category;
use Modules\Product\Models\Product;
use Modules\Product\Models\Review;
use Modules\Product\Models\Tag;
use Symfony\Component\HttpKernel\Exception\HttpException;

// Parity port of App\Services\General\ProductService (legacy app/Services/General/ProductService.php,
// 1107 lines). K6b deviations (docs/specs/catalog/tickets/K6b-products-public.md): S22 reviews (restored
// by B4), S14 banners and
// sliders (relations, filters, filter blocks, relation-id filters), S16 flash sales (relation, filter
// methods, the three flash-sale list methods), S13 productLocations loads, promotions and coupons
// relation-id filters. Flash-sale strategy types are therefore not registered.
class ProductService
{
    use HasChannelFilter;
    use MediaManager;

    /**
     * Storefront cross-sell display cap (plan D3/Q-04): a FIXED constant, never config.
     */
    public const STOREFRONT_DISPLAY_LIMIT = 8;

    public function __construct(private ProductTaxPresenter $productTaxPresenter) {}

    private function pricingService(): ProductPricingService
    {
        return app(ProductPricingService::class);
    }

    public function enrichProductWithPricing(Product $product): Product
    {
        $pricingService = $this->pricingService();
        $flashSale = $pricingService->resolveActiveFlashSale($product);
        $pricing = $pricingService->calculateProductPricing($product, $flashSale);

        $product->setAttribute(
            'current_price',
            $this->productTaxPresenter->applyTo($product, (float) $pricing['final_price'])
        );
        $product->setAttribute('discount_active', $pricingService->isDiscountActive($product));
        $product->setAttribute('flash_sale_active', $flashSale !== null);

        if ($product->relationLoaded('variations')) {
            foreach ($product->variations as $variant) {
                $variantPrice = $pricingService->calculateVariantCurrentPrice($product, $variant, $flashSale);
                // Variants inherit the product's tax. sale_price keeps parity with current_price.
                $variantCurrentPrice = $variantPrice !== null
                    ? $this->productTaxPresenter->applyTo($product, (float) $variantPrice)
                    : null;
                $variant->setAttribute('current_price', $variantCurrentPrice);
                $variant->setAttribute('sale_price', $variantCurrentPrice);
            }
        }

        return $product;
    }

    public function enrichCollectionWithPricing(Collection $products): Collection
    {
        return $products->map(fn (Product $product) => $this->enrichProductWithPricing($product));
    }

    /**
     * Approved-reviews constraint shared by the withAvg/withCount aggregates.
     *
     * @return array<string, Closure>
     */
    public function approvedReviews(): array
    {
        return ['reviews' => fn ($q) => $q->approved()];
    }

    private function productRelations(): array
    {
        return [
            'categories' => fn ($q) => $q->active(),
            'categories.parent' => fn ($q) => $q->active(),
            'variations',
            'brands',
            'media',
            'tags',
            // One barcode row per product (piece/carton/quantity); consumed
            // by ProductMiniResource/ProductResource for every list strategy.
            'barcodes',
        ];
    }

    /**
     * Build a filtered base query with active products, relations, reviews aggregation, search, and relation filters.
     */
    public function buildFilteredBaseQuery(Request $request): Builder
    {
        $query = Product::query()->active()
            ->with($this->productRelations())
            ->withAvg($this->approvedReviews(), 'rating')
            ->withCount($this->approvedReviews());

        $this->applyChannelHomeFilter($query);
        $this->applyProductFilters($query, $request);
        $this->applyIdsFilter($query, $request, 'productsId');
        $this->applyRelationIdsFilters($query, $request);

        $term = trim((string) $request->get('search', ''));
        if ($term !== '') {
            $this->applyProductSearch($query, $term, app()->getLocale());
        }

        return $query;
    }

    /**
     * Build a Scout (Meilisearch) search query. Returns null if search term is empty or Scout fails.
     */
    public function buildScoutSearchQuery(Request $request): ?Builder
    {
        $term = trim((string) $request->get('search', ''));

        if ($term === '') {
            return null;
        }

        try {
            $scoutIds = Product::search($term)->keys()->toArray();
        } catch (Exception $e) {
            return null;
        }

        $query = Product::query()->active()
            ->with($this->productRelations())
            ->withAvg($this->approvedReviews(), 'rating')
            ->withCount($this->approvedReviews());

        $this->applyChannelHomeFilter($query);
        $this->applyProductFilters($query, $request);
        $this->applyIdsFilter($query, $request, 'productsId');
        $this->applyRelationIdsFilters($query, $request);

        if (! empty($scoutIds)) {
            $query->whereIn('products.id', $scoutIds);
            $idOrder = implode(',', array_map('intval', $scoutIds));
            $query->orderByRaw("FIELD(products.id, {$idOrder})");
        } else {
            $query->whereRaw('1 = 0');
        }

        return $query;
    }

    /**
     * Paginate products using the filtered base query.
     */
    public function paginate(Request $request)
    {
        if ($request->query('pagination') === 'cursor') {
            return $this->paginateCursor($request);
        }

        $limit = $this->getLimit($request);
        $order = $request->query('order', 'desc');
        $query = $this->buildFilteredBaseQuery($request);

        $products = $query->orderBy('id', $order)->paginate($limit);

        $products->setCollection(
            $products->getCollection()->map(fn (Product $product) => $this->enrichProductWithPricing($product))
        );

        return $products;
    }

    public function paginateCursor(Request $request)
    {
        $limit = $this->getLimit($request);
        $order = $request->query('order', 'desc');
        $orderPrice = $request->query('order_price');
        $query = $this->buildFilteredBaseQuery($request);

        // Apply ordering based on request parameters
        if (in_array($orderPrice, ['asc', 'desc'], true)) {
            // Multi-column keyset pagination: ORDER BY price, id
            // Both columns use the same direction for deterministic ordering
            $products = $query->orderBy('price', $orderPrice)
                ->orderBy('id', $orderPrice)
                ->cursorPaginate($limit)
                ->withQueryString();
        } else {
            // Single-column keyset pagination: ORDER BY id only
            $products = $query->orderBy('id', $order)
                ->cursorPaginate($limit)
                ->withQueryString();
        }

        $products->setCollection(
            $products->getCollection()->map(fn (Product $product) => $this->enrichProductWithPricing($product))
        );

        return $products;
    }

    /**
     * Get a single product by slug with related products, categories, variations, brands, and reviews.
     */
    public function getProductBySlug($slug, int $limit = 10): ?Product
    {
        $query = Product::query()
            ->active()
            ->where(function ($builder) use ($slug) {
                if (is_numeric($slug)) {
                    $builder->where('id', (int) $slug)
                        ->orWhere('slug', $slug);
                } else {
                    $builder->search('slug', $slug, app()->getLocale());
                }
            })
            ->with(array_merge($this->productRelations(), [
                'reviews' => fn ($builder) => $builder->approved()->with('user'),
            ]))
            ->withAvg($this->approvedReviews(), 'rating')
            ->withCount($this->approvedReviews());

        $this->applyChannelHomeFilter($query);

        $product = $query->first();

        if (! $product) {
            return null;
        }

        $product->setRelation('related_products', $this->enrichCollectionWithPricing($this->fetchRelated($product, $limit)));

        // Manual cross-selling (Q-01/Q-03): ALWAYS assign the relation — when
        // no eligible product exists it must be an EMPTY Collection, so
        // ProductResource can render `cross_sell_products: []` and
        // `eligible_cross_sell_count: 0` without omission or null.
        $product->setRelation('crossSellProducts', $this->fetchCrossSellProducts($product));

        return $this->enrichProductWithPricing($product);
    }

    /**
     * Get products whose discount ends today or have low stock (1-9 remaining).
     * Adds `badges` attribute to each product.
     *
     * @return Collection<int, Product>
     */
    public function getDiscountEndingTodayOrLowStockProducts($request)
    {
        $limit = $request->query('limit', 10);
        $query = Product::query()->active()
            ->with($this->productRelations())
            ->withAvg($this->approvedReviews(), 'rating')
            ->withCount($this->approvedReviews())
            ->where(function ($query) {
                $query->where(function ($q) {
                    $q->where('has_discount', true)
                        ->whereDate('end_date', today());
                })
                    ->orWhere(function ($q) {
                        $q->whereBetween('stock_quantity', [1, 9]);
                    });
            });

        $this->applyChannelHomeFilter($query);

        $products = $query->limit($limit)->get();

        return $products->map(function (Product $product) {
            $badges = [];

            if (
                $product->has_discount &&
                $product->end_date &&
                Carbon::parse($product->end_date)->isToday()
            ) {
                $badges[] = 'discount_ending_today';
            }

            if ($product->stock_quantity >= 1 && $product->stock_quantity <= 9) {
                $badges[] = 'low_stock';
            }

            $product->setAttribute('badges', $badges);

            return $this->enrichProductWithPricing($product);
        })->values();
    }

    /**
     * Get all products with active discounts.
     *
     * @return Collection<int, Product>
     */
    public function getAllDiscountProducts($request)
    {
        $limit = $request->query('limit', 10);
        $query = Product::query()->active()
            ->select([
                'id', 'name', 'slug', 'price', 'quantity',
                'has_discount', 'discount_type', 'discount_amount', 'discount_status',
                'start_date', 'end_date',
            ])
            ->with(array_merge($this->productRelations(), ['reviews']))
            ->withAvg($this->approvedReviews(), 'rating')
            ->withCount($this->approvedReviews())
            ->whereNull('deleted_at')
            ->where('has_discount', true);

        $this->applyChannelHomeFilter($query);

        $products = $query->orderByDesc('id')->limit($limit)->get();

        return $this->enrichCollectionWithPricing($products)
            ->filter(fn (Product $product) => $this->pricingService()->isDiscountActive($product))
            ->values();
    }

    /**
     * Get products grouped by brand, limited per brand.
     *
     * @return Collection<int, Product>
     */
    public function getBrandsProductsByQtySet($request)
    {
        $qty = $request->query('limit', 10);
        $start_date = $request->query('start_date', '');
        $end_date = $request->query('end_date', '');

        $brands = Brand::active()
            ->when(! empty($start_date), function ($query) use ($start_date) {
                $query->where('created_at', '>=', $start_date);
            })
            ->when(! empty($end_date), function ($query) use ($end_date) {
                $query->where('created_at', '<=', $end_date);
            })
            ->with(['products' => function ($query) use ($qty) {
                $query->active()->tap(fn ($qq) => $this->applyChannelHomeFilter($qq));
                $query->with($this->productRelations())
                    ->withAvg($this->approvedReviews(), 'rating')
                    ->limit($qty);
            }])
            ->get()
            ->pluck('products')
            ->flatten();

        return $this->enrichCollectionWithPricing($brands);
    }

    /**
     * Get newly arrived products (created within last 15 days, no flash sale).
     *
     * @return Collection<int, Product>
     */
    public function getNewArrivals($request)
    {
        $limit = $request->get('limit', 10);
        $query = Product::query()->active()
            ->select([
                'id', 'name', 'slug', 'price', 'quantity',
                'has_discount', 'discount_type', 'discount_amount', 'discount_status',
                'start_date', 'end_date',
            ])
            ->with(array_merge($this->productRelations(), ['reviews']))
            ->withAvg($this->approvedReviews(), 'rating')
            ->withCount($this->approvedReviews())
            ->whereNull('deleted_at')
            ->where('has_flash_sale', false)
            ->whereDate('created_at', '>=', now()->subDays(15));

        $this->applyChannelHomeFilter($query);

        $products = $query->orderByDesc('created_at')->limit($limit)->get();

        return $this->enrichCollectionWithPricing($products)->values();
    }

    /**
     * Add a review to a product with optional image uploads.
     *
     * @return Review|null Null if product not found.
     */
    public function addProductReview(Request $request, int|string $id): ?Review
    {
        try {
            DB::beginTransaction();
            $product = Product::query()->active()->find($id);
            if (! $product) {
                return null;
            }
            $reviewData = $request->only(['rating', 'comment']);
            $reviewData['user_id'] = auth()->id();
            $reviewData['product_id'] = $id;

            $review = $product->reviews()->create($reviewData);
            if ($request->has('images')) {
                if (! $this->uploadImages($request, 'images', $review, 'reviews', 'reviews')) {
                    throw new HttpException(422, __('message.ERROR.REVIEW_IMAGE_UPLOAD_FAILED'));
                }
            }
            DB::commit();

            return $review;
        } catch (Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /**
     * Update a product review. Only the review author may update.
     *
     * @return Review|null Null if review not found or not owned by user.
     */
    public function updateProductReview(Request $request, int|string $id): ?Review
    {
        try {
            DB::beginTransaction();
            $review = Review::find($id);
            if (! $review || $review->user_id !== auth()->id()) {
                return null;
            }

            $reviewData = $request->only(['rating', 'comment']);
            $review->update($reviewData);
            if ($request->has('images')) {
                if (! $this->uploadImages($request, 'images', $review->fresh(), 'reviews', 'reviews')) {
                    throw new HttpException(422, __('message.ERROR.REVIEW_IMAGE_UPLOAD_FAILED'));
                }
            }
            DB::commit();

            return $review;
        } catch (Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /**
     * Get best-selling products sorted by sold_quantity descending.
     *
     * @return Collection<int, Product>
     */
    public function getBestProductSales($request)
    {
        $limit = $request->get('limit', 10);

        $query = Product::query()
            ->active()
            ->with($this->productRelations())
            ->withAvg($this->approvedReviews(), 'rating')
            ->withCount($this->approvedReviews());

        $this->applyChannelHomeFilter($query);

        return $this->enrichCollectionWithPricing(
            $query->orderByDesc('sold_quantity')
                ->limit($limit)
                ->get()
        );
    }

    /**
     * Get products that belong to any top-level (parent) category.
     *
     * @return Collection<int, Product>
     */
    public function getProductForParentCategory($request)
    {
        $limit = $request->integer('limit', 10);
        $ParentCategories = Category::query()->active()->whereNull('parent_id')->pluck('id');

        $query = Product::query()
            ->active()
            ->with($this->productRelations())
            ->withAvg($this->approvedReviews(), 'rating')
            ->withCount($this->approvedReviews())
            ->whereHas('categories', function (Builder $query) use ($ParentCategories) {
                $query->whereIn('categories.id', $ParentCategories);
            });

        $this->applyChannelHomeFilter($query);

        return $this->enrichCollectionWithPricing(
            $query->orderByDesc('id')
                ->limit($limit)
                ->get()
        );
    }

    /**
     * Fetch related products sharing the same categories, excluding the current product.
     *
     * @return Collection<int, Product>
     */
    private function fetchRelated(Product $product, int $limit = 10)
    {
        $categories = $product->categories->pluck('id');

        if ($categories->isEmpty()) {
            return collect();
        }

        $query = Product::query()
            ->active()
            ->with($this->productRelations())
            ->withAvg($this->approvedReviews(), 'rating')
            ->withCount($this->approvedReviews())
            ->whereHas('categories', function (Builder $query) use ($categories) {
                $query->whereIn('categories.id', $categories);
            })
            ->where('id', '!=', $product->id);

        $this->applyChannelHomeFilter($query);

        return $query->limit($limit)->get();
    }

    /**
     * Fetch the storefront cross-sell list for one product (plan rev.3 §10.4).
     *
     * Eligibility uses the same canonical sources as Storefront everywhere:
     * `Product::crossSellProducts()` relationship (directional, pivot-ordered)
     * + `active()` + current channel rule (`FastShippingScope` global scope
     * handles fast-shipping; `applyChannelHomeFilter()` handles home).
     * Soft-deleted targets are excluded by SoftDeletes itself.
     *
     * The merchant's saved order survives filtering; the 8 cap applies AFTER
     * both filters, so ineligible items never consume display slots.
     */
    public function fetchCrossSellProducts(Product $product): Collection
    {
        $query = $product->crossSellProducts()
            ->active()
            ->with($this->productRelations())
            ->withAvg($this->approvedReviews(), 'rating')
            ->withCount($this->approvedReviews())
            ->where('products.id', '!=', $product->id)
            ->limit(self::STOREFRONT_DISPLAY_LIMIT);

        $this->applyChannelHomeFilter($query);

        return $this->enrichCollectionWithPricing($query->get());
    }

    /**
     * Apply the global ProductFilter scope, dimension ranges, and rating filters.
     */
    private function applyProductFilters(Builder $query, Request $request): void
    {
        $query->filter($request->all());

        $this->applyDimensionFilters($query, $request);

        $ratingMin = $request->get('rating_min');
        $ratingMax = $request->get('rating_max');
        if ($ratingMin !== null || $ratingMax !== null) {
            $min = $ratingMin ?? 0;
            $max = $ratingMax ?? 5;
            $query->whereHas('reviews', function (Builder $builder) use ($min, $max) {
                $builder->whereBetween('rating', [$min, $max]);
            });
        }

        $rating = $request->get('rating');
        if ($rating !== null) {
            $query->whereIn('products.id', function ($sub) use ($rating) {
                $sub->select('product_id')
                    ->from('reviews')
                    ->where('approved', true)
                    ->groupBy('product_id')
                    ->havingRaw('ROUND(AVG(rating), 1) >= ?', [(float) $rating]);
            });
        }
    }

    /**
     * Apply range filters for dimension columns (height, width, length, weight).
     * Uses REGEXP_REPLACE to extract numeric values from string-based dimensions.
     */
    private function applyDimensionFilters(Builder $query, Request $request): void
    {
        $dimensions = [
            'height' => ['height_min', 'height_max'],
            'width' => ['width_min', 'width_max'],
            'length' => ['length_min', 'length_max'],
            'weight' => ['weight_min', 'weight_max'],
        ];

        foreach ($dimensions as $column => [$minKey, $maxKey]) {
            $this->applyDimensionRange(
                $query,
                $column,
                $request->get($minKey),
                $request->get($maxKey)
            );
        }
    }

    /**
     * Apply a single dimension range filter with numeric extraction from string values.
     */
    private function applyDimensionRange(Builder $query, string $column, mixed $min, mixed $max): void
    {
        $allowed = ['height', 'width', 'length', 'weight'];
        if (! in_array($column, $allowed, true)) {
            return;
        }

        $hasMin = $min !== null && $min !== '';
        $hasMax = $max !== null && $max !== '';

        if (! $hasMin && ! $hasMax) {
            return;
        }

        $minValue = $hasMin ? (float) $min : null;
        $maxValue = $hasMax ? (float) $max : null;

        $productNumericSql = "CAST(REGEXP_REPLACE(COALESCE(products.{$column}, ''), '[^0-9.]', '') AS DECIMAL(12,4))";

        $query->where(function (Builder $outer) use ($column, $minValue, $maxValue, $productNumericSql, $hasMin, $hasMax) {
            $outer->where(function (Builder $productQuery) use ($productNumericSql, $minValue, $maxValue, $hasMin, $hasMax) {
                if ($hasMin) {
                    $productQuery->whereRaw("{$productNumericSql} >= ?", [$minValue]);
                }
                if ($hasMax) {
                    $productQuery->whereRaw("{$productNumericSql} <= ?", [$maxValue]);
                }
            })->orWhereHas('variations', function (Builder $variantQuery) use ($column, $minValue, $maxValue, $hasMin, $hasMax) {
                if ($hasMin) {
                    $variantQuery->where($column, '>=', $minValue);
                }
                if ($hasMax) {
                    $variantQuery->where($column, '<=', $maxValue);
                }
            });
        });
    }

    /**
     * Apply a multi-field search across product name, description, dimensions, reviews, shops, and categories.
     */
    private function applyProductSearch(Builder $query, string $term, string $locale): void
    {
        $query->where(function (Builder $builder) use ($term, $locale) {
            $this->applyTranslatableLike($builder, 'name', $term, $locale);

            $builder->orWhere(function (Builder $sub) use ($term, $locale) {
                $this->applyTranslatableLike($sub, 'description', $term, $locale);
            });

            if (is_numeric($term)) {
                $builder->orWhere('price', $term)
                    ->orWhere('sold_quantity', $term);
            }

            foreach (['height', 'width', 'length', 'weight'] as $dimension) {
                $builder->orWhere($dimension, 'like', '%'.$term.'%');
            }

            $builder->orWhereHas('variations', function (Builder $variantQuery) use ($term) {
                $variantQuery->where(function (Builder $dimensions) use ($term) {
                    foreach (['height', 'width', 'length', 'weight'] as $dimension) {
                        $dimensions->orWhere($dimension, 'like', '%'.$term.'%');
                    }
                });
            });

            $builder->orWhere('sku', 'like', "%{$term}%");

            $builder->orWhereHas('variations', function (Builder $variantQuery) use ($term) {
                $variantQuery->where('sku', 'like', "%{$term}%");
            });

            $builder->orWhereHas('reviews', function (Builder $reviewQuery) use ($term) {
                $reviewQuery->where('comment', 'like', '%'.$term.'%');
            });

            $builder->orWhereHas('categories', function (Builder $categoryQuery) use ($term, $locale) {
                $this->applyTranslatableLike($categoryQuery, 'name', $term, $locale);
            });

        });
    }

    /**
     * Apply a LIKE search on a translatable JSON field for the given locale.
     */
    private function applyTranslatableLike(Builder $query, string $field, string $term, string $locale): void
    {
        $query->where(function ($q) use ($field, $term, $locale) {
            $q->where($field.'->'.$locale, 'like', "%$term%")
                ->orWhere($field, 'like', "%$term%");
        });
    }

    /**
     * Filter by a comma-separated or array list of product IDs.
     */
    private function applyIdsFilter(Builder $query, Request $request, string $paramName): void
    {
        $ids = $request->query($paramName);
        if (! empty($ids)) {
            $ids = is_array($ids) ? $ids : explode(',', $ids);
            $ids = array_filter($ids, 'is_numeric');
            if (! empty($ids)) {
                $query->whereIn('id', $ids);
            }
        }
    }

    /**
     * Apply relationship-based filters (categories, brands, promotions, flash_sales, banners, coupons, sliders).
     */
    private function applyRelationIdsFilters(Builder $query, Request $request): void
    {
        $relations = [
            'categoriesId' => 'categories',
            'brandsId' => 'brands',
            'tagsId' => 'tags',
        ];

        foreach ($relations as $param => $relation) {
            $ids = $request->query($param);
            if (empty($ids)) {
                continue;
            }
            $ids = is_array($ids) ? $ids : explode(',', $ids);
            $ids = array_filter($ids, 'is_numeric');
            if (empty($ids)) {
                continue;
            }
            if ($relation === null) {
                $query->whereIn('products.id', $ids);
            } else {
                $query->whereHas($relation, fn ($q) => $q->whereIn("{$relation}.id", $ids));
            }
        }
    }

    /**
     * Get the pagination limit from the request, bounded between 1 and 100.
     */
    public function getLimit(Request $request): int
    {
        $limit = (int) $request->get('limit', 15);
        if ($limit <= 0) {
            return 15;
        }

        return min($limit, 100);
    }

    /**
     * Build the dynamic filters array for the frontend based on the current query results.
     * Extracts available brands, categories, banners, sliders, dimension values, ratings, and attributes.
     */
    public function getDynamicFilters(Builder $query): array
    {
        $filters = [];

        $filteredIds = (clone $query)->select('products.id')->pluck('id');

        if ($filteredIds->isEmpty()) {
            return $filters;
        }

        $displayLabels = [
            'brand' => ['en' => 'Brand', 'ar' => 'العلامة التجارية'],
            'tag' => ['en' => 'Tag', 'ar' => 'العلامة'],
            'category' => ['en' => 'Category', 'ar' => 'الفئة'],
            'height' => ['en' => 'Height', 'ar' => 'الارتفاع'],
            'width' => ['en' => 'Width', 'ar' => 'العرض'],
            'length' => ['en' => 'Length', 'ar' => 'الطول'],
            'weight' => ['en' => 'Weight', 'ar' => 'الوزن'],
            'rating' => ['en' => 'Rating', 'ar' => 'التقييم'],
        ];

        $brands = Brand::active()
            ->whereHas('products', fn ($q) => $q->whereIn('products.id', $filteredIds))
            ->get()
            ->map(fn ($b) => $b->name)
            ->filter()
            ->values()
            ->toArray();
        if (! empty($brands)) {
            $filters[] = [
                'display' => $displayLabels['brand'][app()->getLocale()],
                'key' => 'brand',
                'data' => $brands,
            ];
        }

        $tags = Tag::whereHas('products', fn ($q) => $q->whereIn('products.id', $filteredIds))
            ->get()
            ->map(fn ($t) => $t->slug)
            ->filter()
            ->values()
            ->toArray();
        if (! empty($tags)) {
            $filters[] = [
                'display' => $displayLabels['tag'][app()->getLocale()],
                'key' => 'tag',
                'data' => $tags,
            ];
        }

        $categories = Category::active()
            ->whereHas('products', fn ($q) => $q->whereIn('products.id', $filteredIds))
            ->get()
            ->map(fn ($c) => $c->name)
            ->filter()
            ->values()
            ->toArray();
        if (! empty($categories)) {
            $filters[] = [
                'display' => $displayLabels['category'][app()->getLocale()],
                'key' => 'category',
                'data' => $categories,
            ];
        }

        $dimensions = ['height', 'width', 'length', 'weight'];
        foreach ($dimensions as $column) {
            $productValues = (clone $query)
                ->whereNotNull($column)->where($column, '!=', '')
                ->distinct()->pluck($column)->toArray();

            $variantValues = DB::table('product_variants')
                ->whereIn('product_id', $filteredIds)
                ->whereNotNull($column)->where($column, '!=', '')
                ->distinct()->pluck($column)->toArray();

            $values = array_values(array_unique(array_merge($productValues, $variantValues)));
            $values = array_map('strval', $values);
            $values = array_values(array_filter($values, fn ($v) => $v !== ''));
            sort($values, SORT_NATURAL | SORT_FLAG_CASE);

            if (! empty($values)) {
                $filters[] = [
                    'display' => $displayLabels[$column][app()->getLocale()],
                    'key' => $column,
                    'data' => $values,
                ];
            }
        }

        $ratingValues = Review::approved()
            ->whereIn('product_id', $filteredIds)
            ->select('product_id', DB::raw('ROUND(AVG(rating)) as avg_rating'))
            ->groupBy('product_id')
            ->get()
            ->pluck('avg_rating')
            ->unique()
            ->sort()
            ->values()
            ->toArray();
        if (! empty($ratingValues)) {
            $filters[] = [
                'display' => $displayLabels['rating'][app()->getLocale()],
                'key' => 'rating',
                'data' => $ratingValues,
            ];
        }

        $attributes = Attribute::with(['values' => fn ($q) => $q->whereHas('productVariants', fn ($pq) => $pq->whereIn('product_id', $filteredIds))])->get();
        foreach ($attributes as $attribute) {
            $values = $attribute->values->map(fn ($v) => $v->value)->filter()->values()->toArray();
            if (! empty($values)) {
                $filters[] = [
                    'display' => $attribute->getTranslations('name'),
                    'key' => $attribute->slug,
                    'data' => $values,
                ];
            }
        }

        return $filters;
    }
}
