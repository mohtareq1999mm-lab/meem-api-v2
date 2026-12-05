<?php

namespace Modules\Cms\Http\Controllers\General;

use App\Http\Controllers\CoreController;
use App\Services\General\HomeService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

// Parity port of App\Http\Controllers\Api\General\HomeController::navData
// (legacy app/Http/Controllers/Api/General/HomeController.php lines 34-41). `index` is unrouted in legacy.
class HomeController extends CoreController
{
    use ApiResponse;

    public function __construct(private readonly HomeService $homeService) {}

    public function navData(Request $request): JsonResponse
    {
        $level = $request->integer('level');
        $level = $level > 0 ? $level : null;

        $data = $this->homeService->getNavData($level);

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, $data);
    }
}
