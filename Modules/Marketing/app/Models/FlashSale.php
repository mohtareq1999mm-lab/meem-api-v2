<?php

namespace Modules\Marketing\Models;

use App\Services\Pricing\ProductPricingService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Modules\Product\Models\Product;
use Spatie\EloquentSortable\Sortable;
use Spatie\EloquentSortable\SortableTrait;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\Translatable\HasTranslations;

/**
 * @property int $id
 * @property string $slug
 * @property string $type
 * @property bool $status
 * @property float|null $discount
 * @property float|null $max_discount_amount
 * @property Carbon|null $start_date
 * @property Carbon|null $end_date
 */
// Parity port of Marvel\Database\Models\FlashSale
// (legacy packages/marvel/src/Database/Models/FlashSale.php, all lines).
// The flashSaleRequests relation is a shop/vendor feature and is excluded.
class FlashSale extends Model implements HasMedia, Sortable
{
    use HasTranslations, InteractsWithMedia, SoftDeletes, SortableTrait;

    protected $table = 'flash_sales';

    /**
     * @var array<string, mixed>
     */
    public $sortable = [
        'order_column_name' => 'order',
        'sort_when_creating' => true,
    ];

    /**
     * @var array<int, string>
     */
    public array $translatable = ['title', 'description'];

    public $fillable = [
        'title',
        'slug',
        'description',
        'start_date',
        'end_date',
        'status',
        'type',
        'discount',
        'max_discount_amount',
        'order',
    ];

    protected $casts = [
        'status' => 'boolean',
        'start_date' => 'date',
        'end_date' => 'date',
    ];

    /**
     * @return BelongsToMany<Product, $this>
     */
    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'flash_sale_products')->withPivot('flash_sale_id', 'product_id');
    }

    public function typeByLang(): string
    {
        $map = [
            'ar' => [
                'fixed_rate' => 'خصم من السعر بالقيمة',
                'percentage' => 'خصم بالنسبة المئوية',
                'final_price' => 'السعر النهائي',
            ],
            'en' => [
                'fixed_rate' => 'Fixed discount',
                'percentage' => 'Percentage discount',
                'final_price' => 'Final price',
            ],
        ];

        $locale = app()->getLocale();

        return $map[$locale][$this->type] ?? $this->type;
    }

    public function calcPrice(mixed $price): ?float
    {
        return app(ProductPricingService::class)->calculateFlashSalePrice($this, $price);
    }

    public function isValid(): bool
    {
        $today = today();

        return $this->status
            && (! $this->start_date || $this->start_date->lte($today))
            && (! $this->end_date || $this->end_date->gte($today));
    }

    /**
     * @param  Builder<FlashSale>  $query
     * @return Builder<FlashSale>
     */
    public function scopeValid(Builder $query): Builder
    {
        return $query->where('status', true)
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
     * @param  Builder<FlashSale>  $query
     * @return Builder<FlashSale>
     */
    public function scopeInvalid(Builder $query): Builder
    {
        return $query->where(function ($query) {
            $query->where('status', false)
                ->orWhere(function ($query) {
                    $query->whereNotNull('start_date')
                        ->whereDate('start_date', '>', today());
                })
                ->orWhere(function ($query) {
                    $query->whereNotNull('end_date')
                        ->whereDate('end_date', '<', today());
                });
        });
    }

    /**
     * @param  Builder<FlashSale>  $query
     * @return Builder<FlashSale>
     */
    public function scopeSearch(Builder $query, string $field, string $term, string $locale): Builder
    {
        return $query->where(function ($q) use ($field, $term, $locale) {
            $translatable = $this->translatable;
            if (in_array($field, $translatable)) {
                $q->where($field.'->'.$locale, 'like', "%$term%")
                    ->orWhere($field, 'like', "%$term%");
            } else {
                $q->where($field, 'like', "%$term%");
            }
        });
    }
}
