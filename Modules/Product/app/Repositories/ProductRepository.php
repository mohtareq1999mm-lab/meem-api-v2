<?php

namespace Modules\Product\Repositories;

use App\Audit\ActivityAuditService;
use App\Enums\ProductType;
use App\Models\Scopes\FastShippingScope;
use App\Services\Digital\ItemTypePolicy;
use App\Services\Pricing\ProductPricingService;
use App\Services\Product\ProductBarcodeService;
use App\Traits\MediaManager;
use Exception;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Catalog\Support\Slug;
use Modules\Product\Models\AttributeProduct;
use Modules\Product\Models\Product;
use Modules\Product\Models\ProductVariant;
use Symfony\Component\HttpKernel\Exception\HttpException;

// Parity port of Marvel\Database\Repositories\ProductRepository (legacy lines 1-1181), only the
// methods the routed admin products path calls. Deviations are numbered in
// docs/specs/catalog/tickets/K6a-products-admin.md: S4 (no Prettus base class), S13 (WMS placements),
// S14 (banners/sliders sync), S15 (order/fulfillment variant guards; the item-type history check
// returned in K6d, order-item half only stays stripped),
// S16 (flash sales), S17 (type_id, shop_id).
class ProductRepository
{
    use MediaManager;

    /**
     * Whitelist of product columns writable through the REST/GraphQL API.
     *
     * Inventory/accounting columns (stock_quantity, reserved_quantity,
     * sold_quantity) remain intentionally excluded: they are mutated only
     * through inventory services, imports, or explicit domain flows.
     *
     * sku IS writable through the API (2026-11-01 decision): when the request
     * provides it, the given value is saved; when omitted on create, the
     * Product creating hook auto-generates 'PRD-###' from max(id)+1 and an
     * update simply leaves the existing sku untouched.
     */
    private const WRITABLE_FIELDS = [
        'name',
        'description',
        'price',
        'sku',
        'product_type',
        'item_type',
        'quantity',
        'pieces',
        'status',
        'height',
        'length',
        'width',
        'weight',
        'in_stock',
        'has_discount',
        'has_flash_sale',
        'is_fast_shipping_available',
        'discount_type',
        'discount_amount',
        'discount_status',
        'start_date',
        'end_date',
        'tax_enabled',
        'tax_rate',
    ];

    private const VARIANTS_PROTECTED_MESSAGE = 'Cannot replace variants: existing variants are referenced by orders, fulfillments, or placements.';

    /**
     * @return Builder<Product>
     */
    public function query(): Builder
    {
        return Product::query();
    }

    public function findOrFail(int|string $id): Product
    {
        return Product::query()->findOrFail($id);
    }

    /**
     * storeProduct
     *
     * @return mixed
     */
    public function storeProduct(Request $request)
    {
        try {
            DB::beginTransaction();
            $variants = $request->input('variants', []);

            $request->merge([
                'product_type' => ! empty($variants)
                    ? ProductType::VARIABLE
                    : ProductType::SIMPLE,
            ]);

            $data = $request->only(self::WRITABLE_FIELDS);

            $data['slug'] = $this->makeSlug($request);
            $flashSale = null; // S16: flash sales stripped
            $pricing = app(ProductPricingService::class)->calculateProductPricingFromData($data, $flashSale);
            $data['price_after_discount'] = $pricing['price_after_discount'];
            $data['price_after_flash_sale'] = $pricing['price_after_flash_sale'];

            $product = Product::query()->create($data);

            if (! empty($variants)) {
                $this->addVariants(
                    $product,
                    $variants,
                    $flashSale
                );
            }

            if ($request->has('images')) {
                if (! $this->uploadImages($request, 'images', $product, 'products', 'products')) {
                    throw new HttpException(422, 'Images Products upload failed, please check the file format or size.');
                }
            }

            $this->syncRelation($product, $request, $data);

            // Barcode attributes (piece/carton/quantity). No-op when none are
            // present; present-with-null clears, omitted keys are not touched.
            app(ProductBarcodeService::class)->syncFromRequest($product, $request);

            DB::commit();
            Cache::forget('dashboard_product_analytics');

            return $product->load('variations', 'categories', 'tags', 'brands', 'barcodes');
        } catch (HttpException $e) {
            DB::rollBack();
            throw $e;
        } catch (Exception $e) {
            DB::rollBack();
            throw new HttpException(500, $e->getMessage());
        }
    }

    public function updateProduct(Request $request, $id)
    {
        try {
            DB::beginTransaction();
            $product = Product::findOrFail($id);
            $variants = $request->input('variants', []);

            $request->merge([
                'product_type' => ! empty($variants)
                    ? ProductType::VARIABLE
                    : ProductType::SIMPLE,
            ]);
            $data = $request->only(self::WRITABLE_FIELDS);

            // D5 — item_type immutability once commercial history exists (K6d).
            if (array_key_exists('item_type', $data)) {
                app(ItemTypePolicy::class)->assertChangeable($product, $data['item_type']);
            }

            // Slug: regenerate only when the request actually provides a source
            // (a slug, or a name whose regeneration is wanted). A patch without
            // EITHER keeps the current slug — otherwise makeSlug's fallback arm
            // would derive 'auto-generated-string' and silently rewrite the
            // product's URLs on sku-only or status-only updates.
            if ($request->filled('slug') || ! empty($data['name'])) {
                $data['slug'] = $this->makeSlug($request, 'slug', $product->id);
            }
            $flashSale = null; // S16: flash sales stripped
            $pricing = app(ProductPricingService::class)->calculateProductPricingFromData($data + $product->only([
                'price',
                'has_discount',
                'discount_type',
                'discount_amount',
                'discount_status',
                'start_date',
                'end_date',
            ]), $flashSale);
            $data['price_after_discount'] = $pricing['price_after_discount'];
            $data['price_after_flash_sale'] = $pricing['price_after_flash_sale'];

            $product->update($data);

            if (! empty($variants)) {
                $incomingVariantIds = collect($variants)->pluck('id')->filter()->map(fn ($id) => (int) $id)->all();

                if (! empty($incomingVariantIds)) {
                    $existingVariants = ProductVariant::where('product_id', $product->id)->lockForUpdate()->get();
                    $toDelete = $existingVariants->filter(fn ($v) => ! in_array((int) $v->id, $incomingVariantIds, true));

                    if ($toDelete->isNotEmpty()) {
                        $toDeleteIds = $toDelete->pluck('id');
                        $protected = ProductVariant::whereIn('id', $toDeleteIds)->where('reserved_quantity', '>', 0)->exists();

                        if ($protected) {
                            throw new HttpException(422, self::VARIANTS_PROTECTED_MESSAGE);
                        }

                        ProductVariant::whereIn('id', $toDeleteIds)->delete();
                    }

                    foreach ($variants as $variantData) {
                        if (! empty($variantData['id']) && $existing = $existingVariants->firstWhere('id', (int) $variantData['id'])) {
                            $variantData['sale_price'] = app(ProductPricingService::class)->calculateVariantSalePrice($product, $variantData, $flashSale);
                            $existing->update($variantData);

                            if (isset($variantData['attribute_values']) && is_array($variantData['attribute_values'])) {
                                AttributeProduct::where('product_variant_id', $existing->id)->delete();
                                foreach ($variantData['attribute_values'] as $attrId) {
                                    AttributeProduct::create([
                                        'product_variant_id' => $existing->id,
                                        'attribute_value_id' => $attrId,
                                    ]);
                                }
                            }

                        } else {
                            $this->addVariants($product, [$variantData], $flashSale);
                        }
                    }

                    $totalVariantStock = (int) ProductVariant::where('product_id', $product->id)->sum('stock_quantity');
                    $product->forceFill([
                        'stock_quantity' => $totalVariantStock,
                        'in_stock' => $totalVariantStock > 0,
                    ])->save();
                } else {
                    $this->assertVariantsReplaceable($product);

                    try {
                        ProductVariant::where('product_id', $product->id)->delete();
                    } catch (QueryException $e) {
                        // Concurrency backstop: a protected reference (e.g. a new
                        // fulfillment/order row) pinned between the locked checks
                        // above and this delete trips the RESTRICT FK (MySQL
                        // 1451). Fail closed with the same actionable 422 instead
                        // of leaking an SQL exception as HTTP 500. Anything else
                        // is rethrown untouched.
                        if (($e->errorInfo[1] ?? null) !== 1451) {
                            throw $e;
                        }

                        throw new HttpException(422, self::VARIANTS_PROTECTED_MESSAGE);
                    }

                    $this->addVariants(
                        $product,
                        $variants,
                        $flashSale
                    );
                }
            }

            if ($request->has('images')) {
                if (! $this->updateImages($request, 'images', $product, 'products', 'products')) {
                    throw new HttpException(422, 'Images Products upload failed, please check the file format or size.');
                }
            }

            $this->syncRelation($product, $request, $data);

            // Barcode attributes: present-and-null clears a field, omitted
            // keys preserve stored values (array-key presence semantics).
            app(ProductBarcodeService::class)->syncFromRequest($product, $request);

            DB::commit();

            return $product->load('variations', 'categories', 'tags', 'brands', 'barcodes');
        } catch (HttpException $e) {
            DB::rollBack();
            throw $e;
        } catch (Exception $e) {
            DB::rollBack();
            throw new HttpException(500, $e->getMessage());
        }
    }

    /**
     * Option C guard: refuse destructive variant replacement while current
     * variant rows carry protected references.
     *
     * Runs inside the caller's update transaction BEFORE any delete, holding
     * row locks on the current variant rows so concurrent placement intake
     * for those SKUs serializes behind this transaction instead of slipping
     * in between the checks and the delete. New fulfillment/order rows that
     * still win the race trip the RESTRICT FK, which the caller converts to
     * the same 422 (fail closed, never HTTP 500).
     *
     * Protection policy (evidence in FK dump 2026-10-1x, fresh-install
     * `catch_gate1_fresh`):
     * - fulfillment_items.product_variant_id RESTRICT → refuse (history).
     * - order_products.product_variant_id SET NULL → refuse (silent
     *   unattribution of paid order lines).
     * - product_locations.product_variant_id CASCADE, any row (live or
     *   zero-qty history) → refuse (silent placement/history destruction).
     * - variant reserved_quantity > 0 → refuse (active inventory state).
     * - inventory_operations.product_variant_id nullOnDelete → allowed
     *   (explicit schema-accepted unattribution); cart/wishlist/promotion
     *   refs (transient shopper state) → allowed.
     *
     * @throws HttpException (422)
     */
    private function assertVariantsReplaceable(Product $product): void
    {
        $variantIds = ProductVariant::where('product_id', $product->id)
            ->lockForUpdate()
            ->pluck('id');

        if ($variantIds->isEmpty()) {
            return;
        }

        $protected = ProductVariant::whereIn('id', $variantIds)->where('reserved_quantity', '>', 0)->exists();

        if ($protected) {
            throw new HttpException(422, self::VARIANTS_PROTECTED_MESSAGE);
        }
    }

    /**
     * Sync product relations such as categories, brands, banners, sliders and flash sales.
     *
     * @param  Product  $product
     * @param  Request  $request
     * @param  array  $data
     * @return void
     */
    private function syncRelation($product, $request, $data)
    {
        if (isset($request['categories'])) {
            $this->syncRelationAudited($product, 'categories', $request['categories'], 'product_categories_synced', 'activity.product_categories_synced');
        }

        if ($request->has('brands')) {
            $this->syncRelationAudited($product, 'brands', $request->input('brands'), 'product_brands_synced', 'activity.product_brands_synced');
        }

        if ($request->has('tags')) {
            $this->syncRelationAudited($product, 'tags', $request->input('tags'), 'product_tags_synced', 'activity.product_tags_synced');
        }

        // Manual cross-sell: NOT syncRelationAudited — that helper sorts ids
        // and destroys the submitted merchant order (plan rev.3 §11.3).
        // Ordered, directional sync with Q-02 soft-delete semantics instead.
        if ($request->has('cross_sell_ids')) {
            $this->syncCrossSellRelation($product, $request->input('cross_sell_ids'));
        }

    }

    /**
     * Sync a belongsToMany relation and emit a semantic audit event carrying
     * the old/new related IDs when they actually changed.
     */
    private function syncRelationAudited(Product $product, string $relation, ?array $newIds, string $event, string $descriptionKey): void
    {
        $relationQuery = $product->{$relation}();
        $related = $relationQuery->getRelated();

        $oldIds = $relationQuery->pluck($related->getQualifiedKeyName())
            ->map(fn ($id) => (int) $id)
            ->all();
        sort($oldIds);

        $sortedNew = array_values(array_map('intval', is_array($newIds) ? $newIds : []));
        sort($sortedNew);

        $relationQuery->sync($sortedNew);

        if ($oldIds === $sortedNew) {
            return;
        }

        ActivityAuditService::recordModel(
            $product,
            $event,
            'products',
            __($descriptionKey) ?: $event,
            old: ['ids' => $oldIds],
            new: ['ids' => $sortedNew],
        );
    }

    /**
     * Ordered, directional cross-sell sync (plan rev.3 §11.4).
     *
     * Input is the raw `cross_sell_ids` value:
     * - non-array / non-list / invalid item → HttpException 422 (never coerced to [], C-05)
     * - deduplicated preserving first occurrence
     * - self-reference rejected
     * - unchanged ordered list → no-op (no write, no audit)
     * - missing ids / NEW soft-deleted ids → 422 (defense-in-depth below)
     * - already-attached soft-deleted ids retained (Q-02)
     *
     * Runs inside the caller's existing transaction.
     */
    private function syncCrossSellRelation(Product $product, $ids): void
    {
        if (! is_array($ids) || array_values($ids) !== $ids) {
            throw new HttpException(422, __('validation.cross_sell_invalid'));
        }

        $newIds = [];
        foreach ($ids as $raw) {
            if (is_int($raw)) {
                $id = $raw;
            } elseif (is_string($raw) && $raw !== '' && ctype_digit($raw)) {
                $id = (int) $raw;
            } else {
                throw new HttpException(422, __('validation.cross_sell_invalid'));
            }

            if ($id < 1) {
                throw new HttpException(422, __('validation.cross_sell_invalid'));
            }

            $newIds[] = $id;
        }

        $newIds = array_values(array_unique($newIds));

        if (in_array((int) $product->id, $newIds, true)) {
            throw new HttpException(422, __('validation.cross_sell_self'));
        }

        // Saved rows as currently stored, INCLUDING soft-deleted targets,
        // ordered by pivot sort order (drives no-op detection + Q-02 retention).
        //
        // MUST use crossSellProductsAdmin(): the plain relation inherits the
        // global FastShippingScope, which would silently drop non-fast saved
        // targets under `X-Channel: fast-shipping` — breaking retention,
        // explicit removal, no-op detection and audit ids (review B1).
        $oldIds = $product->crossSellProductsAdmin()
            ->get()
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();

        if ($oldIds === $newIds) {
            return;
        }

        $this->assertCrossSellTargetsAreAttachable($newIds, $oldIds);

        $sync = [];
        foreach ($newIds as $index => $id) {
            $sync[$id] = ['sort_order' => $index + 1];
        }

        $product->crossSellProducts()->sync($sync);

        // Best-effort: record() swallows Throwable and never breaks the
        // business transaction (plan rev.3 §12.5).
        ActivityAuditService::recordModel(
            $product,
            'product_cross_sells_synced',
            'products',
            __('activity.product_cross_sells_synced') ?: 'product_cross_sells_synced',
            old: ['ids' => $oldIds],
            new: ['ids' => $newIds],
        );
    }

    /**
     * Defense-in-depth inside the transaction (plan rev.3 §11.5):
     * rejects missing products and NEW soft-deleted targets even if
     * validation was bypassed; already-attached soft-deleted passes (Q-02).
     *
     * FastShippingScope is disabled so a non-fast target under a
     * fast-shipping request is never mistaken for "missing" (C-02).
     */
    private function assertCrossSellTargetsAreAttachable(array $newIds, array $oldIds): void
    {
        $found = [];

        foreach (array_chunk($newIds, 500) as $chunk) {
            $rows = Product::withTrashed()
                ->withoutGlobalScope(FastShippingScope::class)
                ->whereIn('id', $chunk)
                ->get(['id', 'deleted_at']);

            foreach ($rows as $row) {
                $found[(int) $row->id] = $row;
            }
        }

        foreach ($newIds as $id) {
            if (! isset($found[$id])) {
                throw new HttpException(422, __('validation.cross_sell_missing'));
            }

            if ($found[$id]->trashed() && ! in_array($id, $oldIds, true)) {
                throw new HttpException(422, __('validation.cross_sell_deleted'));
            }
        }
    }

    /**
     * Create product variants and their attribute value associations.
     *
     * @param  Product  $product
     * @param  array  $variants
     * @param  null  $flashSale  S16: always null, flash sales are stripped
     */
    private function addVariants(
        $product,
        $variants,
        $flashSale
    ): void {
        foreach ($variants as $variant) {
            $variant['product_id'] = $product->id;
            $variant['sale_price'] = app(ProductPricingService::class)->calculateVariantSalePrice($product, $variant, $flashSale);

            $productVariant = ProductVariant::create($variant);
            if (! $productVariant) {
                throw new HttpException(500, 'Failed to create product variant');
            }

            if (! empty($variant['attribute_values'])) {
                foreach ($variant['attribute_values'] as $attributeValueId) {
                    $created = AttributeProduct::create([
                        'product_variant_id' => $productVariant->id,
                        'attribute_value_id' => $attributeValueId,
                    ]);
                    if (! $created) {
                        throw new HttpException(500, 'Failed to create attribute product association');
                    }
                }
            }

        }

        $totalVariantStock = (int) ProductVariant::where('product_id', $product->id)->sum('stock_quantity');
        $product->forceFill([
            'stock_quantity' => $totalVariantStock,
            'in_stock' => $totalVariantStock > 0,
        ])->save();
    }

    public function fetchRelated($id, $limit = 10)
    {
        try {
            $product = $this->findOrFail($id);
            $categories = $product->categories->pluck('id');

            return Product::query()->whereHas('categories', function ($query) use ($categories) {
                $query->whereIn('categories.id', $categories);
            })
                ->where('id', '!=', $id)
                ->limit($limit)->get() ?? collect();
        } catch (Exception $e) {
            return [];
        }
    }

    public function makeSlug(Request $request, string $key = '', ?int $update = null): string
    {
        $slugText = match (true) {
            ! empty($request->slug) => $request->slug,
            ! empty($request->name) => $request->name,
            ! empty($request->title) => $request->title,
            ! empty($request[$key]) => $request[$key],
            default => 'auto-generated-string',
        };

        if (is_array($slugText)) {
            $slugText = $slugText['en'] ?? reset($slugText);
        }

        if (empty($key)) {
            return Slug::make(slugText: (string) $slugText, model: Product::class, update: $update);
        }

        return Slug::make(slugText: (string) $slugText, model: Product::class, key: $key, update: $update);
    }
}
