<?php

namespace Modules\Currency\Http\Controllers;

use App\Enums\FrontendResource;
use App\Http\Controllers\CoreController;
use App\Traits\ApiResponse;
use App\Traits\HasCache;
use Illuminate\Http\JsonResponse;
use Modules\Currency\Http\Requests\SelectCurrencyRequest;
use Modules\Currency\Http\Resources\CurrencyResource;
use Modules\Currency\Models\Currency;
use Modules\Currency\Services\CurrencyService;
use Modules\Currency\Services\UserCurrencyPreferenceService;

// Parity port of App\Http\Controllers\Api\Currency\CurrencyController::select
// (legacy app/Http/Controllers/Api/Currency/CurrencyController.php lines 30-56).
//
// Storefront reads: `index` is legacy routes/api.php line 131 and `select` line 132,
// inside the `v1/general` group (api + throttle:public-api, no auth). A signed-in
// caller gets the choice stored as a user preference; a guest only gets the currency
// back, exactly as legacy does. `index` (legacy line 131) is not part of this ticket.
class GeneralCurrencyController extends CoreController
{
    use ApiResponse;
    use HasCache;

    public function index(): JsonResponse
    {
        // Lazy closure: the currencies query (and resource build) must run only
        // on cache miss; legacy ran the query on every request before this shape.
        $currenciesCache = $this->remember(
            FrontendResource::CURRENCIES->value,
            md5(request()->fullUrl()),
            fn () => CurrencyResource::collection(
                Currency::query()->active()->orderBy('sort_order')->orderBy('code')->get()
            ),
        );

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, $currenciesCache);
    }

    public function select(SelectCurrencyRequest $request): JsonResponse
    {
        $currencyCode = strtoupper($request->validated()['currency_code']);

        $user = auth('sanctum')->user() ?? auth()->user();

        $preferenceService = app(UserCurrencyPreferenceService::class);

        if ($user) {
            $preferenceService->setUserPreference($user, $currencyCode);
        }

        app(CurrencyService::class)->forgetEffectiveCode();

        $currency = Currency::query()->where('code', $currencyCode)->first();

        return $this->apiResponse(
            CURRENCY_SELECTED_SUCCESSFULLY,
            200,
            true,
            new CurrencyResource($currency)
        );
    }
}
