<?php

namespace Modules\Settings\Http\Controllers\General;

use App\Enums\FrontendResource;
use App\Http\Controllers\CoreController;
use App\Traits\ApiResponse;
use App\Traits\HasCache;
use Illuminate\Http\JsonResponse;
use Modules\Settings\Http\Resources\SettingResource;
use Modules\Settings\Services\SettingService;

// Parity port of App\Http\Controllers\Api\General\SettingController
// (legacy app/Http/Controllers/Api/General/SettingController.php, all lines).
class SettingController extends CoreController
{
    use ApiResponse, HasCache;

    public function __construct(private readonly SettingService $settingService) {}

    public function index(): JsonResponse
    {
        // Lazy closure: the Settings::first() query must run only on cache miss.
        $settingCache = $this->remember(
            FrontendResource::SETTINGS->value,
            md5(request()->fullUrl()),
            fn () => $this->settingService->getSetting()
        );

        if (! $settingCache) {
            return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, SettingResource::make(null));
        }

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, SettingResource::make($settingCache));
    }
}
