<?php

namespace Modules\Product\Models;

use App\Enums\DiscountType;
use App\Enums\ItemType;
use App\Models\ProductBarcode;
use App\Models\Scopes\FastShippingScope;
use App\Services\General\NavDataService;
use App\Services\General\ProductFilter;
use App\Services\Pricing\ProductPricingService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Laravel\Scout\Searchable;
use Modules\Catalog\Models\Brand;
use Modules\Catalog\Models\Category;
use Modules\Marketing\Models\FlashSale;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\Translatable\HasTranslations;

// Parity port of legacy packages/marvel/src/Database/Models/Product.php (724 lines).
// K6a strips (see docs/specs/catalog/tickets/K6a-products-admin.md): the type/shops/author/
// manufacturer/shipping/banners/sliders/flash_sales/orders/reviews/questions/wishlists/
// availability/WMS/persons/deposits/promotions/coupons/google-ads relations and the flash-sale
// helpers (B1 lifted the flash_sales relation, getActiveFlashSale and its helpers, scopeFlashSaleWithinOneWeek), plus loadRelated, scopeFilter and the flash-sale/discount-window scopes.
/**
 * @property int $id
 * @property array<string, string>|string $name
 * @property string|null $sku
 * @property string|null $slug
 * @property string|null $product_type
 * @property string|null $item_type
 * @property int|bool|null $status
 * @property bool|null $is_fast_shipping_available
 * @property bool|null $in_stock
 * @property float|null $price
 * @property float|int|null $stock_quantity
 * @property float|int|null $reserved_quantity
 * @property float|null $available_stock
 */
class Product extends Model implements HasMedia
{
    use HasTranslations, InteractsWithMedia, Searchable, SoftDeletes;

    protected $table = 'products';

    protected $fillable = [
        'name',
        'slug',
        'description',
        'price',
        'product_type',
        'item_type',
        'sku',
        'stock_quantity',
        'quantity',
        'reserved_quantity',
        'sold_quantity',
        'in_stock',
        'status',
        'height',
        'width',
        'length',
        'weight',
        'has_flash_sale',
        'is_fast_shipping_available',
        'has_discount',
        'pieces',
        'discount_type',
        'discount_amount',
        'discount_status',
        'start_date',
        'end_date',
        'price_after_discount',
        'price_after_flash_sale',
        'tax_enabled',
        'tax_rate',
    ];

    public array $translatable = ['name', 'description'];

    public $hideMeta = true;

    public function toSearchableArray()
    {
        $nameTranslations = $this->getTranslations('name');
        $descriptionTranslations = $this->getTranslations('description');

        return [
            'id' => $this->id,
            'name' => $this->name,
            'name_en' => $nameTranslations['en'] ?? $this->name,
            'name_ar' => $nameTranslations['ar'] ?? $this->name,
            'description' => $this->description,
            'description_en' => $descriptionTranslations['en'] ?? $this->description,
            'description_ar' => $descriptionTranslations['ar'] ?? $this->description,
        ];
    }

    /**
     * Scout index hygiene: only active products are searchable publicly.
     * Prevents inactive products from occupying Meilisearch hits/pagination slots.
     * DB-side active gate remains in ProductService::buildScoutSearchQuery.
     */
    public function shouldBeSearchable(): bool
    {
        if ($this->status !== 1) {
            return false;
        }

        if ($this->in_stock) {
            return true;
        }

        $available = (int) ($this->stock_quantity ?? 0) - (int) ($this->reserved_quantity ?? 0);

        return $available > 0;
    }

    protected $casts = [
        'status' => 'integer',
        'discount_status' => 'boolean',
        'has_discount' => 'boolean',
        'has_flash_sale' => 'boolean',
        'is_fast_shipping_available' => 'boolean',
        'stock_quantity' => 'integer',
        'reserved_quantity' => 'integer',
        'sold_quantity' => 'integer',
        'price' => 'float',
        'tax_enabled' => 'boolean',
        'tax_rate' => 'float',
    ];

    protected $appends = [
        'current_price',
        'price_after_discount',
        'price_after_flash_sale',
        'final_price',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($product) {
            // Only set SKU if not already provided
            if (empty($product->sku)) {
                $lastId = static::max('id') + 1;

                $product->sku = 'PRD-'.str_pad($lastId, 3, '0', STR_PAD_LEFT);
            }
        });
    }

    protected static function booted(): void
    {
        static::addGlobalScope(new FastShippingScope);

        // Legacy ProductObserver::flushProductCaches (app/Observers/ProductObserver.php lines 180-191):
        // product changes clear the home/nav-bar cache (nav counts active products per category).
        static::saved(fn () => NavDataService::clearCache());
        static::deleted(fn () => NavDataService::clearCache());
        static::restored(fn () => NavDataService::clearCache());
        static::forceDeleted(fn () => NavDataService::clearCache());
    }

    public function isDiscountActive(): bool
    {
        // If discount_status is explicitly set, allow it to override auto behavior.
        if (! is_null($this->discount_status)) {
            if ($this->discount_status === false) {
                return false;
            }
        }

        if (! $this->has_discount) {
            return false;
        }

        $now = Carbon::now();

        if ($this->start_date && $now->lt(Carbon::parse($this->start_date))) {
            return false;
        }

        if ($this->end_date && $now->gt(Carbon::parse($this->end_date))) {
            return false;
        }

        return true;
    }

    public function getCurrentPrice()
    {
        return app(ProductPricingService::class)->calculateProductCurrentPrice($this);
    }

    public function getCurrentPriceAttribute()
    {
        // Storefront enrichment sets a tax-inclusive current_price via
        // setAttribute(). That authoritative value must be respected.
        if (array_key_exists('current_price', $this->attributes) && $this->attributes['current_price'] !== null) {
            return $this->attributes['current_price'];
        }

        return $this->getCurrentPrice();
    }

    public function getDiscountedPrice()
    {
        return app(ProductPricingService::class)->calculateProductPricing($this)['price_after_discount'];
    }

    public function getPriceAfterDiscountAttribute()
    {
        return $this->getDiscountedPrice();
    }

    public function getActiveFlashSale(): ?FlashSale
    {
        if (! $this->has_flash_sale) {
            return null;
        }

        if ($this->relationLoaded('flash_sales')) {
            return $this->flash_sales
                ->filter(fn (FlashSale $flashSale) => $flashSale->isValid())
                ->sortByDesc('start_date')
                ->first();
        }

        $now = Carbon::now();

        return $this->flash_sales()
            ->where('status', 1)
            ->whereDate('start_date', '<=', $now)
            ->whereDate('end_date', '>=', $now)
            ->orderBy('start_date', 'desc')
            ->first();
    }

    public function isFlashSaleValid(?FlashSale $flashSale = null): bool
    {
        $flashSale = $flashSale ?? $this->flash_sales()->orderBy('start_date', 'desc')->first();
        if (! $flashSale) {
            return false;
        }

        if (! $flashSale->status) {
            return false;
        }

        $now = Carbon::now();

        if ($flashSale->start_date && $now->lt(Carbon::parse($flashSale->start_date))) {
            return false;
        }

        if ($flashSale->end_date && $now->gt(Carbon::parse($flashSale->end_date))) {
            return false;
        }

        return true;
    }

    public function disableInvalidFlashSales(): int
    {
        return (int) $this->flash_sales()->where('status', 0)->count();
    }

    public function getFlashSalePrice($basePrice = null)
    {
        return app(ProductPricingService::class)->calculateFlashSalePrice($this->getActiveFlashSale(), $basePrice ?? $this->price);
    }

    public function getPriceAfterFlashSaleAttribute()
    {
        return $this->getFlashSalePrice($this->price);
    }

    public function getFinalPriceAttribute()
    {
        return $this->getCurrentPrice();
    }

    private function calculateDiscountedPrice($price)
    {
        return app(ProductPricingService::class)->calculateDiscountedPrice(
            $price,
            $this->discount_type ?? DiscountType::PERCENTAGE,
            $this->discount_amount ?? 0
        );
    }

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class, 'category_product', 'product_id', 'category_id');
    }

    public function brands(): BelongsToMany
    {
        return $this->belongsToMany(Brand::class, 'brand_product', 'product_id', 'brand_id');
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class, 'product_tag');
    }

    public function crossSellProducts(): BelongsToMany
    {
        return $this->belongsToMany(
            self::class,
            'product_cross_sells',
            'product_id',
            'related_product_id'
        )
            ->withPivot('sort_order')
            ->withTimestamps()
            ->orderByPivot('sort_order')
            ->orderBy('product_cross_sells.id');
    }

    public function crossSellProductsAdmin(): BelongsToMany
    {
        return $this->crossSellProducts()
            ->withTrashed()
            ->withoutGlobalScope(FastShippingScope::class);
    }

    /**
     * @return BelongsToMany<FlashSale, $this>
     */
    public function flash_sales(): BelongsToMany
    {
        return $this->belongsToMany(FlashSale::class, 'flash_sale_products')->withPivot('flash_sale_id', 'product_id');
    }

    public function scopeFlashSaleWithinOneWeek($query)
    {
        $today = Carbon::today();
        $oneWeekFromNow = Carbon::today()->addWeek();

        return $query->where('has_flash_sale', true)
            ->whereHas('flash_sales', function ($flashSaleQuery) use ($today, $oneWeekFromNow) {
                $flashSaleQuery->where('status', 1)
                    ->whereDate('start_date', '<=', $today)
                    ->whereDate('end_date', '>=', $oneWeekFromNow);
            });
    }

    /**
     * @return HasMany<ProductVariant, $this>
     */
    public function variations(): HasMany
    {
        return $this->hasMany(ProductVariant::class, 'product_id')->with('attributeProducts.attributeValue.attribute');
    }

    /**
     * @return HasMany<Review, $this>
     */
    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class, 'product_id');
    }

    public function barcodes(): HasOne
    {
        return $this->hasOne(ProductBarcode::class, 'product_id');
    }

    public function scopeActiveStatus($query)
    {
        return $query->where('status', 1);
    }

    public function scopeActive($query)
    {
        return $query->activeStatus()->where(function ($builder) {
            $builder->where('in_stock', true)
                ->orWhereRaw('(COALESCE(stock_quantity, 0) - COALESCE(reserved_quantity, 0)) > 0');
        })->where(function ($q) {
            $q->whereDoesntHave('categories')
                ->orWhereHas('categories', fn ($cq) => $cq->active());
        });
    }

    public function scopeFastShippingAvailable($query)
    {
        return $query->where('is_fast_shipping_available', true);
    }

    /**
     * Physical products only. Rows created before the item_type feature
     * (NULL item_type) are legacy physical products.
     */
    public function scopePhysical($query)
    {
        return $query->where(function ($q) {
            $q->where('item_type', ItemType::PHYSICAL)->orWhereNull('item_type');
        });
    }

    /**
     * Digital products only (ItemType::DIGITAL).
     */
    public function scopeDigital($query)
    {
        return $query->where('item_type', ItemType::DIGITAL);
    }

    public function isSimple()
    {
        return $this->product_type === 'simple';
    }

    public function getAvailableStockAttribute(): int
    {
        return max(0, (int) $this->stock_quantity - (int) ($this->reserved_quantity ?? 0));
    }

    public function getQuantityAttribute(): int
    {
        return $this->available_stock;
    }

    public function setQuantityAttribute($value): void
    {
        $this->attributes['stock_quantity'] = (int) $value;
    }

    public function scopeSearch($query, $field, $term, $locale)
    {
        return $query->where(function ($q) use ($field, $term, $locale) {
            $translatable = $this->translatable ?? [];
            if (in_array($field, $translatable)) {
                $q->where($field.'->'.$locale, 'like', "%$term%")
                    ->orWhere($field, 'like', "%$term%");
            } else {
                $q->where($field, 'like', "%$term%");
            }
        });
    }

    /**
     * Legacy Product.php lines 720-723 (S23: the ProductFilter is the K6b port).
     *
     * @param  Builder<Product>  $query
     * @param  array<string, mixed>  $filters
     * @return Builder<Product>
     */
    public function scopeFilter($query, array $filters)
    {
        return app(ProductFilter::class)->apply($query, $filters);
    }
}
