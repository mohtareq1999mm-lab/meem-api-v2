<?php

namespace Modules\Product\Http\Controllers;

use App\Http\Controllers\CoreController;
use Illuminate\Http\JsonResponse;

// Parity port of the closure at legacy Rest/Routes.php lines 395-414, as an invokable controller
// (a closure route has no module owner for the route-parity gate). Raw map, no envelope, no permission.
class ProductTypeController extends CoreController
{
    private const KEYS = [
        'best_product_sales',
        'brands_product',
        'new_arrivals',
        'all_product_discounts',
        'product_discount_today_or_low_qty',
        'flash_sales_product',
        'flash_sales_end_today',
        'product_for_parent_category',
        'flash_sales_end_week',
    ];

    public function __invoke(): JsonResponse
    {
        $result = [];
        foreach (self::KEYS as $key) {
            $result[$key] = __('message.PRODUCT_TYPE.'.strtoupper($key));
        }

        return response()->json($result);
    }
}
