<?php

namespace Modules\Marketing\Models;

use App\Enums\PromotionMountType;
use Cviebrock\EloquentSluggable\Sluggable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Product\Models\Product;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\Translatable\HasTranslations;

/**
 * @property int $id
 * @property string $slug
 * @property string|null $type
 * @property string|null $type_amount
 * @property float|null $value
 * @property float|null $discount
 * @property float|null $max_discount_amount
 * @property string|null $code
 * @property int|null $required_quantity_type
 * @property float|null $minimum_order_amount
 * @property string|null $apply_to
 * @property int|null $limiter
 * @property int $usage
 * @property Carbon|null $start_at
 * @property Carbon|null $end_at
 * @property bool $status
 * @property array<string, string>|string|null $name
 */
// Parity port of Marvel\Database\Models\Promotion
// (legacy packages/marvel/src/Database/Models/Promotion.php, all lines).
class Promotion extends Model implements HasMedia
{
    use HasTranslations, InteractsWithMedia, Sluggable;

    public array $translatable = ['name'];

    protected $table = 'promotions';

    public $fillable = [
        'name',
        'slug',
        'type',
        'type_amount',
        'value',
        'discount',
        'max_discount_amount',
        'code',
        'required_quantity_type',
        'minimum_order_amount',
        'apply_to',
        'limiter',
        'usage',
        'start_at',
        'end_at',
        'status',
    ];

    protected $casts = [
        'start_at' => 'date',
        'end_at' => 'date',
        'status' => 'boolean',
        'usage' => 'integer',
        'limiter' => 'integer',
        'required_quantity_type' => 'integer',
        'value' => 'float',
        'discount' => 'float',
        'minimum_order_amount' => 'float',
        'max_discount_amount' => 'float',
    ];

    /**
     * @return array<string, array<string, string>>
     */
    public function sluggable(): array
    {
        return [
            'slug' => [
                'source' => 'name',
            ],
        ];
    }

    protected static function boot(): void
    {
        parent::boot();

        static::addGlobalScope('order', function (Builder $builder) {
            $builder->orderBy('promotions.created_at', 'desc');
        });

        static::creating(function (self $promotion) {
            if (empty($promotion->code)) {
                $promotion->code = self::generateUniqueCode($promotion);
            }
        });

        static::saving(function (self $promotion) {
            if (! Schema::hasColumn($promotion->getTable(), 'discount')) {
                return;
            }

            if ($promotion->discount !== null && ($promotion->value === null || ! $promotion->isDirty('value'))) {
                $promotion->value = $promotion->discount;
            }

            if ($promotion->value !== null && ($promotion->discount === null || ! $promotion->isDirty('discount'))) {
                $promotion->discount = $promotion->value;
            }
        });
    }

    /**
     * @return BelongsToMany<Product, $this>
     */
    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'promotion_product', 'promotion_id', 'product_id');
    }

    /**
     * @return BelongsToMany<Product, $this>
     */
    public function giftProducts(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'promotion_gift_products', 'promotion_id', 'product_id')
            ->withPivot('quantity', 'product_variant_id')
            ->withTimestamps();
    }

    public function appliesToAllProducts(): bool
    {
        return ($this->apply_to ?? 'all_products') === 'all_products';
    }

    public function typeByLang(): ?string
    {
        $map = [
            'ar' => [
                'fixed_rate' => 'خصم من السعر بالقيمة',
                'percentage' => 'خصم بالنسبة المئوية',
                'quantity' => 'خصم حسب الكمية',
                'gift' => 'هدية',
                'price' => 'خصم من السعر',
            ],
            'en' => [
                'fixed_rate' => 'Fixed discount',
                'percentage' => 'Percentage discount',
                'amount' => 'Amount discount',
                'quantity' => 'Quantity promotion',
                'gift' => 'Gift promotion',
                'price' => 'Price discount',
            ],
        ];

        $locale = app()->getLocale();

        return $map[$locale][$this->type] ?? $this->type;
    }

    /**
     * @param  Builder<Promotion>  $query
     * @return Builder<Promotion>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', true);
    }

    /**
     * @param  Builder<Promotion>  $query
     * @return Builder<Promotion>
     */
    public function scopeValid(Builder $query): Builder
    {
        return $query
            ->where('status', true)
            ->where(function ($query) {
                $query->whereNull('limiter')
                    ->orWhereColumn('usage', '<', 'limiter');
            })
            ->where(function ($query) {
                $query->whereNull('start_at')
                    ->orWhereDate('start_at', '<=', today());
            })
            ->where(function ($query) {
                $query->whereNull('end_at')
                    ->orWhereDate('end_at', '>=', today());
            });
    }

    /**
     * @param  Builder<Promotion>  $query
     * @return Builder<Promotion>
     */
    public function scopeSearch(Builder $query, string $field, ?string $term, ?string $locale): Builder
    {
        return $query->where($field, 'like', "%$term%");
    }

    public function isValid(): bool
    {
        $today = today();

        return $this->status
            && (! $this->start_at || $this->start_at->lte($today))
            && (! $this->end_at || $this->end_at->gte($today))
            && (is_null($this->limiter) || (int) $this->usage < (int) $this->limiter);
    }

    public function isGiftPromotion(): bool
    {
        return $this->type_amount === PromotionMountType::GIFT;
    }

    public function isPercentagePromotion(): bool
    {
        return $this->type_amount === PromotionMountType::PERCENTAGE;
    }

    public function isFixedRatePromotion(): bool
    {
        return $this->type_amount === PromotionMountType::FIXED_RATE;
    }

    public function isRequiredQuantityTrue(int $qty): bool
    {
        return is_null($this->required_quantity_type) || $qty >= $this->required_quantity_type;
    }

    public function discountAmount(float $price, int $qty = 1): float
    {
        if ($price <= 0) {
            return 0.0;
        }
        if (! $this->isRequiredQuantityTrue($qty)) {
            return 0.0;
        }

        $value = (float) ($this->discount ?? $this->value);
        $maxValue = $this->max_discount_amount !== null ? (float) $this->max_discount_amount : null;

        if ($this->isPercentagePromotion()) {
            $discount = $price * ($value / 100);

            if ($maxValue !== null) {
                $discount = min($discount, $maxValue);
            }

            return round(max(0.0, $discount), 2);
        }

        if ($this->isFixedRatePromotion()) {
            return round(max(0.0, min($price, $value)), 2);
        }

        return 0.0;
    }

    public function calcPrice(float $price, int $qty = 1): float
    {
        return round(max(0.0, $price - $this->discountAmount($price, $qty)), 2);
    }

    /**
     * @return EloquentCollection<int, Product>|null
     */
    public function applyGift(int $qty)
    {
        if (! $this->isGiftPromotion()) {
            return null;
        }

        if (! $this->isRequiredQuantityTrue($qty)) {
            return null;
        }

        return $this->products()->get();
    }

    private static function generateUniqueCode(self $promotion, int $length = 10): string
    {
        $prefix = self::codePrefix($promotion);

        do {
            $code = $prefix.strtoupper(Str::random($length));
        } while (self::query()->where('code', $code)->exists());

        return $code;
    }

    private static function codePrefix(self $promotion): string
    {
        return match ($promotion->apply_to ?? 'specific_products') {
            'all_products' => 'ALL',
            default => 'PRO',
        };
    }
}
