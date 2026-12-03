<?php

namespace Modules\Shipping\Http\Controllers;

use App\Enums\FrontendResource;
use App\Enums\Permission;
use App\Http\Controllers\CoreController;
use App\Traits\ApiResponse;
use App\Traits\HasCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Shipping\Repositories\FastShippingRepository;

// Parity port of Marvel\Http\Controllers\FastShippingController
// (legacy packages/marvel/src/Http/Controllers/FastShippingController.php lines 1-45).
//
// The legacy routes carry no middleware of their own; the controller gates the two
// methods on `view-fast-shipping` and `update-fast-shipping` instead. That shape is
// kept, so both routes still need an authenticated admin plus the matching permission.
class FastShippingController extends CoreController
{
    use ApiResponse;
    use HasCache;

    public function __construct(private readonly FastShippingRepository $repository)
    {
        $this->middleware('permission:'.Permission::VIEW_FAST_SHIPPING, ['only' => ['getSettings']]);
        $this->middleware('permission:'.Permission::UPDATE_FAST_SHIPPING, ['only' => ['updateSettings']]);
    }

    public function getSettings(): JsonResponse
    {
        $settings = $this->repository->getSettings();
        $settingsCache = $this->remember(FrontendResource::FAST_SHIPPING_SETTINGS->value, md5(request()->fullUrl()), $settings);

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, $settingsCache);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'enabled' => ['sometimes', 'boolean'],
            'duration_minutes' => ['sometimes', 'integer', 'min:1', 'max:1440'],
            'fee' => ['sometimes', 'numeric', 'min:0'],
            'start_hour' => ['sometimes', 'string', 'date_format:H:i'],
            'end_hour' => ['sometimes', 'string', 'date_format:H:i'],
        ]);

        $this->repository->updateSettings($validated);
        $this->flushTag(FrontendResource::FAST_SHIPPING_SETTINGS->value);

        return $this->apiResponse(FAST_SHIPPING_SETTINGS_UPDATED, 200, true);
    }
}
