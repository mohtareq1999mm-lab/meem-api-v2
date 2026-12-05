<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\Translatable\HasTranslations;

/**
 * @property array<string, mixed>|null $options
 * @property string|null $site_email
 * @property string|null $email_support
 * @property string|null $facebook
 * @property string|null $instagram
 * @property string|null $linkedin
 * @property string|null $promotion_video_url
 * @property string|null $youtube
 * @property string|null $tiktok
 * @property string|null $snapchat
 * @property string|null $phone
 * @property bool|null $fast_shipping_page_publish
 * @property string|null $minimum_order_amount
 * @property bool $order_tax_enabled
 * @property float|null $order_tax_rate
 */
// Parity port of Marvel\Database\Models\Settings
// (legacy packages/marvel/src/Database/Models/Settings.php, all lines). ST1 completes the model that
// the currency port had reduced to the `options` bag (deviation S9).
class Settings extends Model implements HasMedia
{
    use HasTranslations, InteractsWithMedia;

    protected $table = 'settings';

    /**
     * @var array<int, string>
     */
    public $translatable = [
        'site_name',
        'site_desc',
        'meta_desc',
        'site_copy_right',
    ];

    public $fillable = [
        'site_name',
        'site_desc',
        'meta_desc',
        'site_copy_right',
        'logo',
        'footer_logo',
        'favicon',
        'site_email',
        'email_support',
        'facebook',
        'instagram',
        'linkedin',
        'promotion_video_url',
        'youtube',
        'tiktok',
        'snapchat',
        'phone',
        'fast_shipping_page_publish',
        'options',
        'minimum_order_amount',
        'order_tax_enabled',
        'order_tax_rate',
    ];

    protected $casts = [
        'options' => 'array',
        'minimum_order_amount' => 'decimal:2',
        'order_tax_enabled' => 'boolean',
        'order_tax_rate' => 'float',
    ];

    public static function getData(?string $language = null): ?self
    {
        $language = app()->getLocale();
        $cacheKey = 'cached_settings_'.$language;

        if (Cache::has($cacheKey)) {
            return Cache::get($cacheKey);
        }

        $settings = static::first();

        if ($settings) {
            Cache::put($cacheKey, $settings, 86400);
        }

        return $settings;
    }
}
