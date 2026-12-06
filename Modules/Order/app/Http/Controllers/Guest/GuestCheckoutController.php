<?php

namespace Modules\Order\Http\Controllers\Guest;

use App\Http\Controllers\CoreController;
use App\Services\Guest\GuestCheckoutService;
use App\Services\Guest\GuestIdentityService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Modules\Order\Exceptions\CartEmptyException;
use Modules\Order\Exceptions\FlowInputValidationException;
use Modules\Order\Http\Requests\OrderCreateRequest;

/**
 * Guest order creation. Delegates to the canonical OrderService path through
 * GuestCheckoutService — no parallel order authority.
 *
 * Parity port of legacy App\Http\Controllers\Api\General\Guest\GuestCheckoutController
 * (all 41 lines). The guest identity comes from the verified credential
 * (GuestIdentityService::current), never from the request body.
 */
class GuestCheckoutController extends CoreController
{
    use ApiResponse;

    public function __construct(
        private GuestCheckoutService $checkoutService,
        private GuestIdentityService $identities,
    ) {}

    public function checkout(OrderCreateRequest $request): JsonResponse
    {
        $identity = $this->identities->current($request);

        if (! $identity) {
            return $this->apiResponse(CART_NOT_FOUND, 400, false);
        }

        try {
            $payload = $this->checkoutService->checkout($request, $identity);

            return $this->apiResponse(CHECKOUT_SUCCESSFUL, 201, true, $payload);
        } catch (CartEmptyException $e) {
            return $this->apiResponse(CART_NOT_FOUND, 400, false);
        } catch (FlowInputValidationException $e) {
            return $this->apiResponse($e->getMessage(), 422, false, ['errors' => $e->errors()]);
        } catch (InvalidArgumentException $e) {
            return $this->apiResponse($e->getMessage(), 422, false);
        }
    }
}
