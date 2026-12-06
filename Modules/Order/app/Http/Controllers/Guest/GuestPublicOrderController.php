<?php

namespace Modules\Order\Http\Controllers\Guest;

use App\Exceptions\GuestCheckoutConflictException;
use App\Http\Controllers\CoreController;
use App\Services\Guest\GuestTrackingService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Public (token-authenticated) guest order surfaces.
 *
 * Tokens are accepted in the POST body — never in the URL — so web-server /
 * proxy access logs cannot capture the credential.
 */
class GuestPublicOrderController extends CoreController
{
    use ApiResponse;

    public function __construct(private GuestTrackingService $tracking) {}

    public function track(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string', 'max:200'],
        ]);

        try {
            $payload = $this->tracking->track($validated['token']);

            return $this->apiResponse(__('guest_checkout.tracking_retrieved'), 200, true, $payload);
        } catch (GuestCheckoutConflictException $e) {
            return $this->apiResponse($e->getMessage(), $e->httpStatus(), false);
        }
    }
}
