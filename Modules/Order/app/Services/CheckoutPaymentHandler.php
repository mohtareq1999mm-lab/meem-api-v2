<?php

namespace Modules\Order\Services;

use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Marketing\Models\Coupon;
use Modules\Marketing\Services\Coupon\CouponReservationService;
use Modules\Order\Models\Order;
use Modules\Order\Models\Transaction;
use RuntimeException;

// Parity port of the offline half of legacy App\Services\Payment\PaymentCheckoutHandler
// (legacy app/Services/Payment/PaymentCheckoutHandler.php): handleCodPayment (lines 277-308)
// and handleCashierQrPayment (lines 310-341), both verbatim.
//
// Deviation D1: legacy's unreachable `if (!$transaction)` guard after Transaction::create()
// is dropped (PHPStan: always false); the ticket doc records it.
//
// The online half (handleOnlinePayment, lines 39-275) is NOT here: it resolves a provider
// through PaymentGatewayFactory and dispatches the real gateway call. That is the documented
// B8i6 seam — see docs/specs/remaining/tickets/B8i5-checkout-endpoints.md.
class CheckoutPaymentHandler
{
    use ApiResponse;

    public function __construct(
        private CouponReservationService $couponReservationService,
    ) {}

    public function handleCodPayment(Request $request, Order $order, string $shippingMethod = 'scheduled'): JsonResponse
    {
        // Reserve coupon for COD payment (Rule 9)
        if ($order->coupon) {
            try {
                // CP-09: canonical lookup (case-insensitive, trimmed).
                $coupon = Coupon::byCode($order->coupon)->first();
                if ($coupon) {
                    $this->couponReservationService->reserve($order, $coupon);
                }
            } catch (RuntimeException $e) {
                return $this->apiResponse($e->getMessage(), 422, false);
            }
        }

        $transaction = Transaction::create([
            'order_id' => $order->id,
            'user_id' => $request->user()?->id,
            'payment_method' => 'cod',
            'status' => 'pending',
            'amount' => $order->total_price,
            'currency' => $this->transactionCurrency($order),
        ]);

        return $this->apiResponse(__('checkout.cod_success'), 200, true, [
            'order_id' => $order->id,
        ]);
    }

    public function handleCashierQrPayment(Request $request, Order $order, string $shippingMethod = 'scheduled'): JsonResponse
    {
        // Reserve coupon for cashier payment (Rule 9)
        if ($order->coupon) {
            try {
                // CP-09: canonical lookup (case-insensitive, trimmed).
                $coupon = Coupon::byCode($order->coupon)->first();
                if ($coupon) {
                    $this->couponReservationService->reserve($order, $coupon);
                }
            } catch (RuntimeException $e) {
                return $this->apiResponse($e->getMessage(), 422, false);
            }
        }

        $transaction = Transaction::create([
            'order_id' => $order->id,
            'user_id' => $request->user()?->id,
            'payment_method' => 'pay_at_cashier',
            'status' => 'pending',
            'amount' => $order->total_price,
            'currency' => $this->transactionCurrency($order),
        ]);

        return $this->apiResponse(CHECKOUT_SUCCESSFUL, 200, true, [
            'order_id' => $order->id,
        ]);
    }

    /**
     * Legacy resolves this through PaymentCurrencyResolver::forOrder(). That resolver
     * belongs to the payment-gateway stack (B8i6); for the offline methods the order's
     * own currency is the answer, falling back to the configured default.
     */
    private function transactionCurrency(Order $order): string
    {
        $currency = $order->currency_code ?: config('payment.default_currency', 'KWD');

        return (string) $currency;
    }
}
