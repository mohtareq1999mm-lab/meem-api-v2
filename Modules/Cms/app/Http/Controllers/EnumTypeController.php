<?php

namespace Modules\Cms\Http\Controllers;

use App\Enums\CouponType;
use App\Enums\DiscountType;
use App\Enums\FlashSaleType;
use App\Enums\ProductType;
use App\Enums\PromotionMountType;
use App\Enums\PromotionType;
use App\Http\Controllers\CoreController;
use Illuminate\Http\JsonResponse;

// Parity port of the closure at legacy Rest/Routes.php lines 626-638, as a controller
// (a closure route has no module owner for the route-parity gate).
class EnumTypeController extends CoreController
{
    public function __invoke(): JsonResponse
    {
        return response()->json(
            [
                'discount-type' => DiscountType::getValues(),
                'coupon-type' => CouponType::getValues(),
                'product-type' => ProductType::getValues(),
                'promotion-type' => PromotionType::getValues(),
                'promotion-mount-type' => PromotionMountType::getValues(),
                'flash-sale-type' => FlashSaleType::getValues(),
            ],
            200
        );
    }
}
