<?php

namespace Modules\Marketing\Http\Controllers;

use App\Http\Controllers\CoreController;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Marketing\Http\Controllers\Concerns\AuthorizesCouponAdmin;
use Modules\Marketing\Services\Coupon\CouponRuleMetadata;

// Parity port of legacy app/Http/Controllers/Api/Admin/CouponRulesController.php (all lines).
// Read-only coupon rule catalog for the admin targeting builder (static data).
class CouponRulesController extends CoreController
{
    use ApiResponse, AuthorizesCouponAdmin;

    public function show(Request $request): JsonResponse
    {
        $this->authorizeCouponRead($request);

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, [
            'rules' => CouponRuleMetadata::all(),
            'rule_tree' => CouponRuleMetadata::grammar(),
        ]);
    }
}
