<?php

namespace Modules\Order\Http\Controllers;

use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Modules\Order\Exceptions\CartEmptyException;
use Modules\Order\Exceptions\FlowInputValidationException;
use Modules\Order\Http\Requests\OrderCreateRequest;
use Modules\Order\Models\Order;
use Modules\Order\Services\CartInventoryService;
use Modules\Order\Services\CheckoutPaymentHandler;
use Modules\Order\Services\OrderService;
use RuntimeException;

// Parity port of the checkout doors of legacy App\Http\Controllers\Api\General\OrderController
// (legacy app/Http/Controllers/Api/General/OrderController.php): eligiblePromotions (lines 192-201),
// checkout (lines 203-272), markCodAsPaid (306-317), markCashierPaid (319-330) and
// manualPaidReason (341-350). Routes: legacy routes/api.php lines 273-283.
//
// The online branch stops at the documented B8i6 seam: currency precision, zero-value
// completion and PaymentCheckoutHandler::handleOnlinePayment all belong to the gateway stack.
class CheckoutController extends Controller
{
    use ApiResponse;

    public function __construct(
        private OrderService $orderService,
        private CartInventoryService $cartInventoryService,
        private CheckoutPaymentHandler $paymentCheckoutHandler,
    ) {}

    public function eligiblePromotions(): JsonResponse
    {
        $payload = $this->orderService->eligiblePromotionsForUser();

        if (! $payload) {
            return $this->apiResponse(CART_NOT_FOUND, 400, false);
        }

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, $payload);
    }

    public function checkout(OrderCreateRequest $request)
    {
        $cart = $this->cartInventoryService->getActiveCartForUser($request->user());
        if (! $cart) {
            return $this->apiResponse(CART_NOT_FOUND, 400, false);
        }

        $paymentMethod = $request->input('payment_method', 'online');
        $gateway = $request->input('gateway', config('payment.default_gateway', 'myfatoorah'));
        $fulfillmentType = $request->input('fulfillment_type', 'delivery');
        // Flow selector: optional, defaults to local in the service layer.
        $shippingType = $request->input('shipping_type');

        if ($paymentMethod === 'cod' && $fulfillmentType === 'pickup') {
            return $this->apiResponse(COD_NOT_AVAILABLE_FOR_PICKUP, 422, false);
        }

        $request->merge([
            'fulfillment_type' => $fulfillmentType,
            'payment_method' => $paymentMethod,
            'payment_gateway' => $paymentMethod === 'online' ? $gateway : null,
            'shipping_type' => $shippingType,
        ]);

        try {
            $order = $this->orderService->addItemsInOrder($request);
        } catch (CartEmptyException $e) {
            // Concurrent/previous checkout already consumed this cart.
            return $this->apiResponse(CART_NOT_FOUND, 400, false);
        } catch (FlowInputValidationException $e) {
            // Dynamic Flow Input failure: fail closed, nothing persisted.
            return $this->apiResponse($e->getMessage(), 422, false, ['errors' => $e->errors()]);
        } catch (InvalidArgumentException $e) {
            // Includes fail-closed shipping-type unavailability.
            return $this->apiResponse($e->getMessage(), 422, false);
        }

        if (! $order) {
            return $this->apiResponse(ERROR_ADDING_ITEMS_TO_ORDER, 500, false);
        }

        if ($paymentMethod === 'online') {
            // B8i6 seam: legacy rounds the total for the order currency, completes
            // zero-value orders locally and otherwise dispatches the gateway through
            // PaymentCheckoutHandler::handleOnlinePayment. None of that is ported yet,
            // so an online checkout keeps the order it created and reports the gap
            // instead of faking a payment session.
            return $this->apiResponse(__('checkout.online_payment_pending'), 501, false);
        }

        if ($paymentMethod === 'cod') {
            return $this->paymentCheckoutHandler->handleCodPayment($request, $order);
        }

        if ($paymentMethod === 'pay_at_cashier') {
            return $this->paymentCheckoutHandler->handleCashierQrPayment($request, $order);
        }

        return $this->apiResponse(INVALID_PAYMENT_METHOD, 422, false);
    }

    public function markCodAsPaid(int $orderId, Request $request): JsonResponse
    {
        $order = Order::query()->findOrFail($orderId);

        try {
            $this->orderService->markCodAsPaid($order, $this->manualPaidReason($request));
        } catch (RuntimeException $e) {
            return $this->apiResponse($e->getMessage(), 422, false);
        }

        return $this->apiResponse(PAYMENT_SUCCESSFUL, 200, true);
    }

    public function markCashierPaid(int $orderId, Request $request): JsonResponse
    {
        $order = Order::query()->findOrFail($orderId);

        try {
            $this->orderService->markCashierPaid($order, $this->manualPaidReason($request));
        } catch (RuntimeException $e) {
            return $this->apiResponse($e->getMessage(), 422, false);
        }

        return $this->apiResponse(PAYMENT_SUCCESSFUL, 200, true);
    }

    /**
     * Optional manual-payment audit reason. Unvalidated free text is never
     * trusted: non-strings are dropped, tags stripped, length capped. The
     * service re-sanitizes before persisting to history metadata.
     *
     * NOTE (truncation): capped at 500 chars to fit the order_status_history
     * metadata JSON column and keep admin audit rows bounded — longer input
     * is cut, never rejected, so a verbose reason can't 422 a valid mark-paid.
     */
    private function manualPaidReason(Request $request): ?string
    {
        $reason = $request->input('reason');

        if (! is_string($reason) || trim($reason) === '') {
            return null;
        }

        return Str::limit(strip_tags($reason), 500, '');
    }
}
