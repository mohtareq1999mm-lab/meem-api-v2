<?php

namespace Modules\Cms\Http\Controllers\General;

use App\Http\Controllers\CoreController;
use App\Services\General\NavDataService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

// Port of App\Http\Controllers\Api\General\HomeController::navData
// (legacy app/Http/Controllers/Api/General/HomeController.php lines 34-41; `index` is unrouted in legacy). Renamed per ADR 0039.
class NavDataController extends CoreController
{
    use ApiResponse;

    public function __construct(private readonly NavDataService $navDataService) {}

    public function navData(Request $request): JsonResponse
    {
        $level = $request->integer('level');
        $level = $level > 0 ? $level : null;

        $data = $this->navDataService->getNavData($level);

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, $data);
    }
}
