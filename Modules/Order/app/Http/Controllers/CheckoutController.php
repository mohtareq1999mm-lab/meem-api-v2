<?php

namespace Modules\Order\Http\Controllers;

use App\Exceptions\UnsupportedGatewayException;
use App\Services\Payment\CurrencyPrecision;
use App\Services\Payment\PaymentCurrencyResolver;
use App\Services\Payment\ZeroValueOrderCompletionService;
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
// The online branch (B8i6f) ports legacy lines 245-262 verbatim: round the total to the order
// currency exponent, complete a zero-value order locally (D-05) and otherwise dispatch through
// CheckoutPaymentHandler::handleOnlinePayment.
class CheckoutController extends Controller
{
    use ApiResponse;

    public function __construct(
        private OrderService $orderService,
        private CartInventoryService $cartInventoryService,
        private CheckoutPaymentHandler $paymentCheckoutHandler,
        private PaymentCurrencyResolver $currencyResolver,
        private ZeroValueOrderCompletionService $zeroValueCompletion,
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
            // Round to the order currency exponent so 3dp totals (KWD/...) reach
            // the gateway intact instead of being truncated to 2dp here.
            $orderPrice = CurrencyPrecision::roundForCurrency(
                (float) $order->total_price,
                $this->currencyResolver->forOrder($order)
            );
            if ($orderPrice <= 0) {
                // D-05: zero-value online orders complete WITHOUT the gateway.
                // No invoice, no redirect, no provider call — a paid zero-amount
                // transaction plus the canonical completed transition.
                return $this->completeZeroValueOnlineOrder($request, $order, $gateway);
            }

            return $this->paymentCheckoutHandler->handleOnlinePayment($request, $order, $orderPrice, $gateway);
        }

        if ($paymentMethod === 'cod') {
            return $this->paymentCheckoutHandler->handleCodPayment($request, $order);
        }

        if ($paymentMethod === 'pay_at_cashier') {
            return $this->paymentCheckoutHandler->handleCashierQrPayment($request, $order);
        }

        return $this->apiResponse(INVALID_PAYMENT_METHOD, 422, false);
    }

    /**
     * D-05 zero-value policy: an online order totaling <= 0 completes
     * locally. The gateway is never called (there is nothing to collect):
     * its enabled/configured state is therefore irrelevant here (explicit
     * gateway-bypass exemption — no invoice, no redirect, no provider call).
     * The order currency must still be one the gateway claims to support, so
     * a zero-value order cannot complete in a currency no provider would
     * settle. Canonical completion runs through OrderTransitionService — the same
     * path as manual mark-paid — so inventory, coupons, promotions, invoice,
     * and the PaymentSucceeded lifecycle behave identically.
     */
    private function completeZeroValueOnlineOrder(Request $request, Order $order, string $gateway): JsonResponse
    {
        try {
            $this->zeroValueCompletion->assertSupported($gateway, $order);
        } catch (UnsupportedGatewayException $e) {
            return $this->apiResponse(PAYMENT_GATEWAY_UNAVAILABLE, 422, false);
        } catch (RuntimeException $e) {
            return $this->apiResponse($e->getMessage(), 422, false);
        }

        try {
            $this->zeroValueCompletion->complete($order, $gateway, $request->user()?->id);
        } catch (RuntimeException $e) {
            return $this->apiResponse($e->getMessage(), 422, false);
        }

        return $this->apiResponse(CHECKOUT_SUCCESSFUL, 200, true, [
            'order_id' => $order->id,
        ]);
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
