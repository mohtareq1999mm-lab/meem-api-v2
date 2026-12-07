<?php

namespace Modules\Marketing\Models;

use App\Enums\DiscountType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Modules\Marketing\Support\CouponCode;
use Modules\Product\Models\Product;
use Modules\Users\Models\User;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\Translatable\HasTranslations;
use Throwable;

/**
 * @property int $id
 * @property string $code
 * @property string $slug
 * @property array<string, string> $name
 * @property string|null $discount_type
 * @property float|null $discount
 * @property float|null $max_discount_amount
 * @property Carbon|null $start_date
 * @property Carbon|null $end_date
 * @property int|null $limiter
 * @property int $used
 * @property bool $status
 * @property bool $is_public
 */
// Parity port of Marvel\Database\Models\Coupon
// (legacy packages/marvel/src/Database/Models/Coupon.php, all lines).
// The orders() relation waits for the orders module (B8). The shops relation is excluded.
// `used` stays in $fillable as in legacy; the repository whitelist keeps it out of admin input.
class Coupon extends Model implements HasMedia
{
    use HasTranslations, InteractsWithMedia;

    /**
     * @var array<int, string>
     */
    public array $translatable = ['name'];

    protected $table = 'coupons';

    public $fillable = [
        'code',
        'slug',
        'name',
        'discount_type',
        'discount',
        'max_discount_amount',
        'start_date',
        'end_date',
        'limiter',
        'used',
        'status',
        'border_color',
        'borderless',
        'is_public',
    ];

    protected $casts = [
        'status' => 'boolean',
        'start_date' => 'date',
        'end_date' => 'date',
        'borderless' => 'boolean',
        'is_public' => 'boolean',
    ];

    protected static function boot(): void
    {
        parent::boot();

        static::addGlobalScope('order', function (Builder $builder) {
            $builder->orderBy('coupons.updated_at', 'desc');
        });

        static::creating(function ($coupon) {
            if (! empty($coupon->code)) {
                $coupon->code = CouponCode::normalize($coupon->code);
            } else {
                do {
                    $code = strtoupper(Str::random(7));
                } while (self::byCode($code)->exists());

                $coupon->code = CouponCode::normalize(
                    preg_replace('/\s+/', '_', 'coupon_'.$code)
                );
            }

            if (self::byCode($coupon->code)->exists()) {
                throw new InvalidArgumentException('Coupon code is already taken.');
            }
        });

        static::creating(function ($coupon) {
            $supplied = Str::slug((string) ($coupon->slug ?? ''));
            if ($supplied !== '' && ! self::where('slug', $supplied)->exists()) {
                $coupon->slug = $supplied;

                return;
            }

            $slug = $supplied !== '' ? $supplied : 'coupon';
            if ($slug === 'coupon') {
                $name = $coupon->getAttribute('name');
                $base = is_array($name) ? ($name['en'] ?? reset($name) ?: 'coupon') : (string) ($name ?: 'coupon');
                $slug = Str::slug($base) !== '' ? Str::slug($base) : 'coupon';
            }
            $candidate = $slug.'-'.strtolower(Str::random(6));
            $tries = 0;
            while (self::where('slug', $candidate)->exists() && $tries < 5) {
                $candidate = $slug.'-'.strtolower(Str::random(6));
                $tries++;
            }
            $coupon->slug = $candidate;
        });

        static::saving(function (Coupon $coupon) {
            if (! empty($coupon->code)) {
                $coupon->code = CouponCode::normalize($coupon->code);
            }

            $coupon->validateCouponConfiguration();

            try {
                $coupon->validateMultiUseConfiguration();
            } catch (Throwable $e) {
                Log::warning('Coupon validation warning: '.$e->getMessage());
            }
        });
    }

    /**
     * CP-05 field enforcement (fail-closed, enforced on every save).
     *
     * @throws InvalidArgumentException
     */
    public function validateCouponConfiguration(): void
    {
        $discount = $this->discount;

        if ($discount !== null && (float) $discount < 0) {
            throw new InvalidArgumentException('Coupon discount must be a number >= 0.');
        }

        $validTypes = DiscountType::getValues();
        if ($this->discount_type !== null && ! in_array($this->discount_type, $validTypes, true)) {
            throw new InvalidArgumentException('Coupon discount_type is invalid.');
        }

        if (
            $this->discount_type === DiscountType::PERCENTAGE
            && $discount !== null && (float) $discount > 100
        ) {
            throw new InvalidArgumentException('Percentage coupon discount must be <= 100.');
        }

        if ($this->max_discount_amount !== null && (float) $this->max_discount_amount < 0) {
            throw new InvalidArgumentException('Coupon max_discount_amount must be >= 0.');
        }

        if ($this->limiter !== null && (int) $this->limiter < 0) {
            throw new InvalidArgumentException('Coupon limiter must be >= 0.');
        }

        if ($this->start_date && $this->end_date && $this->end_date < $this->start_date) {
            throw new InvalidArgumentException('Coupon end_date must be >= start_date.');
        }
    }

    public function validateMultiUseConfiguration(): void
    {
        if (! $this->exists || ! $this->assignments()->exists()) {
            return;
        }

        if ($this->assignments()->where('max_uses', '>', 1)->exists() && ! $this->targeting) {
            Log::warning("Coupon {$this->code} has multi-use assignments but no targeting configuration");
        }
    }

    public function getUsageDescription(): string
    {
        if (! $this->assignments()->exists()) {
            $limiter = $this->limiter ?? 'unlimited';

            return "Public coupon: Single use per customer (global limit: {$limiter})";
        }

        $maxUses = $this->assignments()->max('max_uses') ?? 1;

        return "Assigned coupon: Up to {$maxUses} uses per assigned customer";
    }

    public function isMultiUsePerUser(): bool
    {
        return $this->assignments()->where('max_uses', '>', 1)->exists();
    }

    public function isPublic(): bool
    {
        return ! $this->assignments()->exists();
    }

    /**
     * @return BelongsToMany<Product, $this>
     */
    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'coupon_product', 'coupon_id', 'product_id');
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'coupon_usages')
            ->withPivot(['order_id', 'used_at'])
            ->withTimestamps();
    }

    /**
     * @return HasMany<CouponUsage, $this>
     */
    public function couponUsages(): HasMany
    {
        return $this->hasMany(CouponUsage::class, 'coupon_id');
    }

    /**
     * @return HasMany<CouponAssignment, $this>
     */
    public function assignments(): HasMany
    {
        return $this->hasMany(CouponAssignment::class, 'coupon_id');
    }

    /**
     * @return HasOne<CouponTargeting, $this>
     */
    public function targeting(): HasOne
    {
        return $this->hasOne(CouponTargeting::class, 'coupon_id');
    }

    /**
     * @return HasMany<CouponClaim, $this>
     */
    public function claims(): HasMany
    {
        return $this->hasMany(CouponClaim::class, 'coupon_id');
    }

    /**
     * @deprecated Use CouponValidator::validate() instead.
     */
    public function isValid(): bool
    {
        $today = today();

        return $this->status
            && (! $this->start_date || $this->start_date->lte($today))
            && (! $this->end_date || $this->end_date->gte($today))
            && (is_null($this->limiter) || $this->used < $this->limiter);
    }

    /**
     * @param  Builder<Coupon>  $query
     * @return Builder<Coupon>
     */
    public function scopeValid(Builder $query): Builder
    {
        return $query
            ->where('status', true)
            ->where(function ($query) {
                $query->whereNull('limiter')
                    ->orWhereColumn('used', '<', 'limiter');
            })
            ->where(function ($query) {
                $query->whereNull('start_date')
                    ->orWhereDate('start_date', '<=', today());
            })
            ->where(function ($query) {
                $query->whereNull('end_date')
                    ->orWhereDate('end_date', '>=', today());
            });
    }

    /**
     * Carries top-level ORs exactly like legacy; callers group it.
     *
     * @param  Builder<Coupon>  $query
     * @return Builder<Coupon>
     */
    public function scopeInvalid(Builder $query): Builder
    {
        return $query
            ->where('status', false)
            ->orWhere(function ($query) {
                $query->whereNotNull('limiter')
                    ->whereColumn('used', '>=', 'limiter');
            })
            ->orWhere(function ($query) {
                $query->whereNotNull('start_date')
                    ->whereDate('start_date', '>', today());
            })
            ->orWhere(function ($query) {
                $query->whereNotNull('end_date')
                    ->whereDate('end_date', '<', today());
            });
    }

    /**
     * @param  Builder<Coupon>  $query
     * @return Builder<Coupon>
     */
    public function scopeByCode(Builder $query, ?string $code): Builder
    {
        return CouponCode::queryByCode($query, $code);
    }

    /**
     * @param  Builder<Coupon>  $query
     * @return Builder<Coupon>
     */
    public function scopeSearch(Builder $query, string $field, string $term, string $locale): Builder
    {
        return $query->where(function ($q) use ($field, $term, $locale) {
            if (in_array($field, $this->translatable)) {
                $q->where($field.'->'.$locale, 'like', "%$term%")
                    ->orWhere($field, 'like', "%$term%");
            } else {
                $q->where($field, 'like', "%$term%");
            }
        });
    }

    public function typeByLang(): ?string
    {
        $map = [
            'ar' => [
                'fixed_rate' => 'خصم من السعر بالقيمة',
                'percentage' => 'خصم بالنسبة المئوية',
            ],
            'en' => [
                'fixed_rate' => 'Fixed discount',
                'percentage' => 'Percentage discount',
            ],
        ];

        $locale = app()->getLocale();

        return $map[$locale][$this->discount_type] ?? $this->discount_type;
    }

    /**
     * @deprecated Use CouponCalculator::calculate() instead.
     */
    public function calcPrice(mixed $price): ?float
    {
        if ($price === null) {
            return null;
        }

        $price = (float) $price;
        $discount = (float) $this->discount;

        if ($this->discount_type === DiscountType::PERCENTAGE) {
            $discountAmount = $price * ($discount / 100);

            if ($this->max_discount_amount !== null) {
                $discountAmount = min($discountAmount, (float) $this->max_discount_amount);
            }

            return round(max(0, $price - $discountAmount), 2);
        }

        if ($this->discount_type === DiscountType::FIXED_RATE) {
            return round(max(0, $price - $discount), 2);
        }

        return round($price, 2);
    }
}
