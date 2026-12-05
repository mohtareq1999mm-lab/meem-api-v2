<?php

namespace Modules\Settings\Http\Controllers;

use App\Audit\ActivityAuditService;
use App\Enums\FrontendResource;
use App\Enums\Permission;
use App\Exceptions\MarvelException;
use App\Http\Controllers\CoreController;
use App\Models\Settings;
use App\Traits\ApiResponse;
use App\Traits\HasCache;
use App\Traits\MediaManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Currency\Services\CurrencyService;
use Modules\Settings\Http\Requests\SettingsRequest;
use Modules\Settings\Http\Resources\SettingResource;
use Symfony\Component\HttpKernel\Exception\HttpException;

// Parity port of Marvel\Http\Controllers\SettingsController
// (legacy packages/marvel/src/Http/Controllers/SettingsController.php, all lines).
// PAYMENT STOP POINT: the legacy `gatewayPatchesFromRequest` / `GatewaySettingsService::updateOverride`
// write path (payment_gateways inside PUT settings) is not ported; the field is ignored.
// See docs/specs/cms/tickets/ST1-settings.md. The unused legacy SettingsRepository is not ported.
class SettingsController extends CoreController
{
    use ApiResponse, HasCache, MediaManager;

    public function __construct()
    {
        $this->middleware('permission:'.Permission::VIEW_SETTINGS, ['only' => ['index']]);
        $this->middleware('permission:'.Permission::UPDATE_SETTINGS, ['only' => ['update']]);
    }

    public function index(Request $request): JsonResponse
    {
        $settings = Settings::first();
        $settingCache = $this->remember(FrontendResource::SETTINGS->value, md5($request->fullUrl()), $settings);

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, SettingResource::make($settingCache));
    }

    public function update(SettingsRequest $request): JsonResponse
    {
        $settings = Settings::first();

        $oldAttributes = $settings->getAttributes();

        $data = $request->only([
            'site_name',
            'site_desc',
            'meta_desc',
            'site_copy_right',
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
        ]);

        if ($request->has('currency_selection_enabled')) {
            $options = array_merge($settings->options ?? [], $data['options'] ?? []);
            $options['currency_selection_enabled'] = $request->boolean('currency_selection_enabled');
            $data['options'] = $options;
        }

        // Options round-trip protection: `options` is replaced verbatim below, so a settings save
        // that sends its own options subset must not silently drop stored gateway toggles.
        if (is_array($data['options'] ?? null)
            && ! array_key_exists('payment_gateways', $data['options'])) {
            $existingOptions = $settings->options;
            if (is_array($existingOptions) && array_key_exists('payment_gateways', $existingOptions)) {
                $data['options']['payment_gateways'] = $existingOptions['payment_gateways'];
            }
        }

        $settings->update($data);

        // Flush BEFORE the media-handling blocks below: an image failure throws after the row
        // persisted, and the tagged cache must reflect persisted state.
        $this->flushTag(FrontendResource::SETTINGS->value);

        if ($request->has('currency_selection_enabled')) {
            app(CurrencyService::class)->forgetEffectiveCode();
        }

        if ($request->has('logo')) {
            if (! $this->updateSingleImage($request, 'logo', $settings, 'logo-setting', 'settings')) {
                throw new HttpException(422, __('message.ERROR.LOGO_UPLOAD_FAILED'));
            }
        }
        if ($request->has('footer_logo')) {
            if (! $this->updateSingleImage($request, 'footer_logo', $settings, 'footer_logo-setting', 'settings')) {
                throw new HttpException(422, __('message.ERROR.FOOTER_LOGO_UPLOAD_FAILED'));
            }
        }
        if ($request->has('favicon')) {
            if (! $this->updateSingleImage($request, 'favicon', $settings, 'favicon-setting', 'settings')) {
                throw new HttpException(422, __('message.ERROR.FAVICON_UPLOAD_FAILED'));
            }
        }
        $settings = Settings::first();

        ActivityAuditService::recordModel(
            $settings,
            'settings_updated',
            'settings',
            __('activity.settings_updated'),
            old: $oldAttributes,
            new: $settings->getAttributes(),
        );

        return $this->apiResponse(SETTINGS_UPDATED_SUCCESSFULLY, 200, true, SettingResource::make($settings));
    }

    public function destroy(string $id): never
    {
        throw new MarvelException(ACTION_NOT_VALID);
    }
}
