<?php

namespace Modules\Marketing\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Product\Models\Product;

/**
 * B5: parity port of legacy app/Models/GoogleAdCampaign.php (all lines).
 *
 * Tracks Google Ads Search campaigns created and managed for a specific Product.
 *
 * @property int $id
 * @property int $product_id
 * @property string|null $google_budget_resource
 * @property string|null $google_campaign_id
 * @property string|null $google_campaign_resource
 * @property string|null $google_ad_group_resource
 * @property string|null $google_ad_resource
 * @property float $daily_budget
 * @property string|null $product_url
 * @property array<int, string>|null $headlines
 * @property array<int, string>|null $descriptions
 * @property string $status
 * @property string|null $error_message
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Product $product
 */
class GoogleAdCampaign extends Model
{
    public const STATUS_PROCESSING = 'PROCESSING';

    public const STATUS_PAUSED = 'PAUSED';

    public const STATUS_ENABLED = 'ENABLED';

    public const STATUS_FAILED = 'FAILED';

    protected $table = 'google_ad_campaigns';

    protected $fillable = [
        'product_id',
        'google_budget_resource',
        'google_campaign_id',
        'google_campaign_resource',
        'google_ad_group_resource',
        'google_ad_resource',
        'daily_budget',
        'product_url',
        'headlines',
        'descriptions',
        'status',
        'error_message',
    ];

    protected $casts = [
        'daily_budget' => 'float',
        'headlines' => 'array',
        'descriptions' => 'array',
    ];

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }
}
