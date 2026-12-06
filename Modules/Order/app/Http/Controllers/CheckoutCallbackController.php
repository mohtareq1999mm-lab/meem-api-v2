<?php

namespace Modules\Order\Http\Controllers;

use App\Events\PaymentFailed;
use App\Events\PaymentSucceeded;
use App\Exceptions\PaymentMismatchException;
use App\Exceptions\UnsupportedGatewayException;
use App\Services\Logging\OrderTrackingLogger;
use App\Services\Metrics\OrderTrackingMetrics;
use App\Services\Payment\Contracts\ReadonlyPaymentProbeContract;
use App\Services\Payment\PaymentCompletionOutcome;
use App\Services\Payment\PaymentCompletionService;
use App\Services\Payment\PaymentGatewayFactory;
use App\Traits\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Marketing\Exceptions\CouponConsumptionException;
use Modules\Order\Models\Transaction;
use Throwable;

// B8i6f: parity port of the two customer payment callbacks of legacy
// App\Http\Controllers\Api\General\OrderController
// (legacy app/Http/Controllers/Api/General/OrderController.php): checkoutCallback (lines 352-700),
// checkoutErrorCallback (702-955), and the private helpers they share — paymentReference (946-977),
// getCallbackType (979-996), isLifecycleAttempt (143-153), uxOnlyProbeResponse (155-176) and
// isTestGatewayBypassAllowed (998-1027) — all verbatim. Routes: legacy routes/api.php lines 146-147.
//
// Both callbacks are UX-only for lifecycle attempts (PM-7): the redirect never captures and never
// completes; completion stays with the webhooks and reconciliation.
class CheckoutCallbackController extends Controller
{
    use ApiResponse;

    public function __construct(
        private PaymentGatewayFactory $paymentGatewayFactory,
        private PaymentCompletionService $paymentCompletionService,
    ) {}

    /** PM-7: lifecycle-attempt detection (schema-guarded, cached per process). */
    private function isLifecycleAttempt(?Transaction $transaction): bool
    {
        if (! $transaction) {
            return false;
        }

        static $columnsAvailable = null;
        $columnsAvailable ??= Schema::hasColumn('transactions', 'dispatch_reference');

        return $columnsAvailable && $transaction->dispatch_reference !== null;
    }

    /** PM-7: read-only, display-only status response for lifecycle attempts. */
    private function uxOnlyProbeResponse($gateway, string $paymentId)
    {
        if ($gateway instanceof ReadonlyPaymentProbeContract) {
            try {
                $probe = $gateway->probePaymentStatus($paymentId);
            } catch (Throwable $e) {
                $probe = null;
            }

            $status = 'unknown';

            if ($probe !== null) {
                $status = ($probe->success && ($probe->status ?? null) === 'paid')
                    ? 'paid'
                    : (($probe->status ?? null) === 'failed' ? 'failed' : 'pending');
            }

            return $this->apiResponse(PAYMENT_SUCCESSFUL, 200, true, [
                'status' => $status,
                'redirect' => 'ux_only',
            ]);
        }

        // No probe contract available: display without any provider call.
        return $this->apiResponse(PAYMENT_SUCCESSFUL, 200, true, [
            'status' => 'pending',
            'redirect' => 'ux_only',
        ]);
    }

    public function checkoutCallback(Request $request)
    {
        $paymentId = $this->paymentReference($request);
        if (! $paymentId) {
            return $this->apiResponse(MISSING_PAYMENT_ID, 400, false);
        }
        if (! is_string($paymentId) || strlen($paymentId) > 191 || ! preg_match('/^[A-Za-z0-9\-_]+$/', $paymentId)) {
            return $this->apiResponse(MISSING_PAYMENT_ID, 400, false);
        }
        $callbackTypeInput = $request->input('type', $request->query('type'));
        if ($callbackTypeInput !== null && ! in_array($callbackTypeInput, ['web', 'mobile'], true)) {
            return $this->apiResponse(INVALID_PAYMENT_METHOD, 400, false);
        }

        $gatewayName = 'myfatoorah';

        $transaction = Transaction::where('gateway_transaction_id', $paymentId)
            ->orWhere('invoice_id', $paymentId)
            ->first();

        $gatewayName = $transaction?->payment_method ?? $gatewayName;

        try {
            // Verify path goes through the factory (which delegates to the
            // registry): disabled gateways still verify existing payments,
            // and factory mocks keep intercepting in tests.
            $gateway = $this->paymentGatewayFactory->make($gatewayName);
        } catch (UnsupportedGatewayException $e) {
            return $this->apiResponse(PAYMENT_GATEWAY_UNAVAILABLE, 500, false);
        }

        // PM-7: customer redirects are UX-ONLY for lifecycle attempts — the
        // redirect never captures, never completes. Display comes from a
        // read-only probe; completion stays with webhooks/reconciliation via
        // completeLocked. Legacy rows keep the existing combined flow.
        if ($this->isLifecycleAttempt($transaction)) {
            return $this->uxOnlyProbeResponse($gateway, $paymentId);
        }

        $result = $gateway->verifyPayment($paymentId);

        $verifiedInvoiceId = $result->gatewayTransactionId;

        if (! $transaction) {
            $transaction = Transaction::where('gateway_transaction_id', $verifiedInvoiceId)
                ->orWhere('invoice_id', $verifiedInvoiceId)
                ->first();
        }

        $order = $transaction?->order;

        // P2-5: Structured logging for payment verification
        try {
            if ($order) {
                $verifyResult = $result->success ? 'success' : 'failed';
                OrderTrackingLogger::logPaymentVerification($order, $verifyResult, is_array($result->rawResponse) ? $result->rawResponse : []);
                OrderTrackingMetrics::incrementPaymentVerification($verifyResult);
            }
        } catch (Throwable $e) {
        }

        $callbackType = $this->getCallbackType($transaction, $request);

        if (! $result->success) {
            if ($transaction) {
                $sanitizedFail = Str::limit(strip_tags((string) ($result->errorMessage ?? '')), 500, '');
                DB::transaction(function () use ($paymentId, $verifiedInvoiceId, $result, $sanitizedFail) {
                    $lt = Transaction::where('gateway_transaction_id', $paymentId)->orWhere('invoice_id', $paymentId)->lockForUpdate()->first();
                    if (! $lt) {
                        $lt = Transaction::where('gateway_transaction_id', $verifiedInvoiceId)->orWhere('invoice_id', $verifiedInvoiceId)->lockForUpdate()->first();
                    }
                    if (! $lt || $lt->status !== 'pending') {
                        return;
                    }
                    $existingResponse = is_array($lt->gateway_response) ? $lt->gateway_response : [];
                    $callbackType = $existingResponse['_callback_type'] ?? null;
                    $mergedResponse = is_array($result->rawResponse) ? $result->rawResponse : [];
                    if ($callbackType) {
                        $mergedResponse['_callback_type'] = $callbackType;
                    }
                    $lt->update([
                        'status' => $result->status ?? 'failed',
                        'gateway_response' => $mergedResponse,
                        'error_message' => $sanitizedFail,
                    ]);
                });
            }

            try {
                if ($order) {
                    event(new PaymentFailed($order));
                }
            } catch (Throwable $e) {
                report($e);
            }

            $rawError = $result->errorMessage ?? __(PAYMENT_FAILED);
            $errorMessage = Str::limit(strip_tags((string) $rawError), 500, '');

            if ($callbackType === 'mobile') {
                return $this->apiResponse(CHECKOUT_SUCCESSFUL, 200, true, [
                    'status' => 'failed',
                    'message' => $errorMessage,
                    'payment_id' => $paymentId,
                ]);
            }

            return redirect(config('app.app_url_frontend').'/'.app()->getLocale().'/payment/failed?'.http_build_query(array_filter([
                'status' => 'failed',
                'message' => $errorMessage,
                'order_id' => $order?->id,
            ], fn ($v) => $v !== null)));
        }

        // B4: gateway-verified but locally unknown payment. Fail SAFE — never
        // present a success UI for an order that does not exist locally.
        if (! $order) {
            Log::warning('Payment callback for unknown order blocked', [
                'payment_id' => $paymentId,
                'gateway_verified' => $result->success,
            ]);
            $unknownMessage = __(PAYMENT_FAILED);
            if ($callbackType === 'mobile') {
                return $this->apiResponse(PAYMENT_FAILED, 400, false, [
                    'status' => 'failed',
                    'message' => $unknownMessage,
                    'payment_id' => $paymentId,
                ]);
            }

            return redirect(config('app.app_url_frontend').'/'.app()->getLocale().'/payment/failed?'.http_build_query([
                'status' => 'failed',
                'message' => $unknownMessage,
            ]));
        }

        // Canonical completion runs inside PaymentCompletionService under the
        // same row locks. This controller keeps: txn lookup, verify call,
        // unknown-order fail-safe, DB::transaction + locks, coupon-blocked
        // catch + token rotation, mismatch → failed marking, events, and the
        // mobile-vs-redirect responses.
        $processed = false;
        $mismatchHandled = false;
        $couponBlocked = null;

        try {
            DB::transaction(function () use ($paymentId, $verifiedInvoiceId, $result, &$processed, &$mismatchHandled) {
                $lockedTransaction = Transaction::where('gateway_transaction_id', $paymentId)
                    ->orWhere('invoice_id', $paymentId)
                    ->lockForUpdate()
                    ->first();

                if (! $lockedTransaction) {
                    $lockedTransaction = Transaction::where('gateway_transaction_id', $verifiedInvoiceId)
                        ->orWhere('invoice_id', $verifiedInvoiceId)
                        ->lockForUpdate()
                        ->first();
                }

                if (! $lockedTransaction) {
                    return;
                }

                $lockedOrder = $lockedTransaction->order()->lockForUpdate()->first();

                try {
                    $outcome = $this->paymentCompletionService->completeLocked(
                        $lockedTransaction,
                        $lockedOrder,
                        $result,
                        ['test_bypass' => $this->isTestGatewayBypassAllowed()],
                    );
                } catch (PaymentMismatchException $e) {
                    // Fail-closed marking inside the same lock: the service changed
                    // nothing except the idempotency token, which is retained here
                    // exactly as the legacy inline path did.
                    Log::warning('Payment completion mismatch - blocking order', [
                        'transaction_id' => $lockedTransaction->id,
                        'reason' => $e->reason,
                        'context' => $e->context,
                    ]);
                    $existingResponse = is_array($lockedTransaction->gateway_response) ? $lockedTransaction->gateway_response : [];
                    $mergedResponse = is_array($result->rawResponse) ? $result->rawResponse : [];
                    // Preserve callback type if present
                    if (isset($existingResponse['_callback_type'])) {
                        $mergedResponse['_callback_type'] = $existingResponse['_callback_type'];
                    }
                    $sanitizedMismatch = Str::limit(strip_tags((string) ($result->errorMessage ?? 'Amount or currency mismatch')), 500, '');
                    $lockedTransaction->update([
                        'status' => 'failed',
                        'gateway_response' => $mergedResponse,
                        'error_message' => $sanitizedMismatch,
                    ]);
                    $mismatchHandled = true;

                    return;
                }

                // Processed → success event + success response below. Every other
                // outcome (idempotent replay, non-pending order, duplicate-hold,
                // unknown order) falls through silently with no event — identical
                // to the legacy early returns.
                if ($outcome === PaymentCompletionOutcome::Processed) {
                    $processed = true;
                }
            });
        } catch (CouponConsumptionException $e) {
            // M1: coupon consumption refused completion (fail-closed). The
            // callback transaction rolled back (order stays pending, no partial
            // usage). Record the failure visibly; reconciliation
            // (coupons:reconcile) surfaces the paid-at-gateway / pending-local
            // state for manual handling.
            $couponBlocked = $e;
        }

        if ($couponBlocked) {
            try {
                DB::transaction(function () use ($paymentId, $verifiedInvoiceId, $couponBlocked) {
                    $lt = Transaction::where('gateway_transaction_id', $paymentId)->orWhere('invoice_id', $paymentId)->lockForUpdate()->first();
                    if (! $lt) {
                        $lt = Transaction::where('gateway_transaction_id', $verifiedInvoiceId)->orWhere('invoice_id', $verifiedInvoiceId)->lockForUpdate()->first();
                    }
                    if ($lt && $lt->status === 'pending') {
                        // M2: rotate the idempotency token (the rolled-back attempt
                        // never persisted one) and stamp the block reason, so a
                        // legitimate retry after ops intervention reprocesses
                        // instead of wedging on a stale token. Status stays failed
                        // so automatic gateway retries cannot complete payment.
                        $merged = is_array($lt->gateway_response) ? $lt->gateway_response : [];
                        $merged['_coupon_blocked_at'] = now()->toIso8601String();
                        $merged['_coupon_blocked_reason'] = Str::limit(strip_tags($couponBlocked->getMessage()), 500, '');
                        $lt->update([
                            'status' => 'failed',
                            'idempotency_key' => null,
                            'gateway_response' => $merged,
                            'error_message' => Str::limit(strip_tags($couponBlocked->getMessage()), 500, ''),
                        ]);
                    }
                });
            } catch (Throwable $e) {
                report($e);
            }

            try {
                event(new PaymentFailed($order->fresh()));
            } catch (Throwable $e) {
                report($e);
            }

            $blockedMessage = Str::limit(strip_tags($couponBlocked->getMessage()), 500, '');
            if ($callbackType === 'mobile') {
                return $this->apiResponse(PAYMENT_FAILED, 400, false, [
                    'status' => 'failed',
                    'message' => $blockedMessage,
                    'payment_id' => $paymentId,
                ]);
            }

            return redirect(config('app.app_url_frontend').'/'.app()->getLocale().'/payment/failed?'.http_build_query(array_filter([
                'status' => 'failed',
                'message' => $blockedMessage,
                'order_id' => $order?->id,
            ], fn ($v) => $v !== null)));
        }

        if ($mismatchHandled) {
            try {
                event(new PaymentFailed($order));
            } catch (Throwable $e) {
                report($e);
            }
            $rawError = $result->errorMessage ?? __(PAYMENT_FAILED);
            $errorMessage = Str::limit(strip_tags((string) $rawError), 500, '');
            if ($callbackType === 'mobile') {
                return $this->apiResponse(PAYMENT_FAILED, 400, false, [
                    'status' => 'failed',
                    'message' => $errorMessage,
                    'payment_id' => $paymentId,
                ]);
            }

            return redirect(config('app.app_url_frontend').'/'.app()->getLocale().'/payment/failed?'.http_build_query(array_filter([
                'status' => 'failed',
                'message' => $errorMessage,
                'order_id' => $order?->id,
            ], fn ($v) => $v !== null)));
        }

        if ($processed) {
            // F-14: never dispatch PaymentSucceeded with null/invalid order.
            try {
                $fresh = $order ? $order->fresh() : null;
                if ($fresh) {
                    event(new PaymentSucceeded($fresh));
                } else {
                    Log::warning('PaymentSucceeded skipped: order missing in success-callback', ['payment_id' => $paymentId]);
                }
            } catch (Throwable $e) {
                report($e);
            }
        }

        if ($this->getCallbackType($transaction, $request) === 'mobile') {
            return $this->apiResponse(CHECKOUT_SUCCESSFUL, 200, true, [
                'status' => 'success',
                'message' => __(PAYMENT_SUCCESSFUL),
                'payment_id' => $paymentId,
                'order_id' => $order->id,
            ]);
        }

        return redirect(config('app.app_url_frontend').'/'.app()->getLocale().'/payment/success?'.http_build_query([
            'status' => 'success',
            'message' => __(PAYMENT_SUCCESSFUL),
            'order_id' => $order->id,
        ]));

    }

    public function checkoutErrorCallback(Request $request)
    {
        $paymentId = $this->paymentReference($request);
        if (! $paymentId) {
            return $this->apiResponse(MISSING_PAYMENT_ID, 400, false);
        }
        if (! is_string($paymentId) || strlen($paymentId) > 191 || ! preg_match('/^[A-Za-z0-9\-_]+$/', $paymentId)) {
            return $this->apiResponse(MISSING_PAYMENT_ID, 400, false);
        }
        $callbackTypeInput = $request->input('type', $request->query('type'));
        if ($callbackTypeInput !== null && ! in_array($callbackTypeInput, ['web', 'mobile'], true)) {
            return $this->apiResponse(INVALID_PAYMENT_METHOD, 400, false);
        }

        $gatewayName = 'myfatoorah';

        $transaction = Transaction::where('gateway_transaction_id', $paymentId)
            ->orWhere('invoice_id', $paymentId)
            ->first();

        $gatewayName = $transaction?->payment_method ?? $gatewayName;

        try {
            // Verify path goes through the factory (which delegates to the
            // registry): disabled gateways still verify existing payments,
            // and factory mocks keep intercepting in tests.
            $gateway = $this->paymentGatewayFactory->make($gatewayName);
        } catch (UnsupportedGatewayException $e) {
            return $this->apiResponse(PAYMENT_GATEWAY_UNAVAILABLE, 500, false);
        }

        // PM-7: UX-only for lifecycle attempts (never captures/completes).
        if ($this->isLifecycleAttempt($transaction)) {
            return $this->uxOnlyProbeResponse($gateway, $paymentId);
        }

        $result = $gateway->verifyPayment($paymentId);

        $verifiedInvoiceId = $result->gatewayTransactionId;

        if (! $transaction) {
            $transaction = Transaction::where('gateway_transaction_id', $verifiedInvoiceId)
                ->orWhere('invoice_id', $verifiedInvoiceId)
                ->first();
        }

        $order = $transaction?->order;

        // P2-5: Structured logging for error callback verification
        try {
            if ($order) {
                $verifyResult = $result->success ? 'success' : 'failed';
                OrderTrackingLogger::logPaymentVerification($order, $verifyResult, is_array($result->rawResponse) ? $result->rawResponse : []);
                OrderTrackingMetrics::incrementPaymentVerification($verifyResult);
            }
        } catch (Throwable $e) {
        }

        $errorCallbackType = $this->getCallbackType($transaction, $request);

        if ($result->success) {
            $mismatchInError = false;
            $processedErrorSuccess = false;
            $couponBlockedError = null;
            try {
                DB::transaction(function () use ($paymentId, $verifiedInvoiceId, $result, &$mismatchInError, &$processedErrorSuccess) {
                    $lt = Transaction::where('gateway_transaction_id', $paymentId)->orWhere('invoice_id', $paymentId)->lockForUpdate()->first();
                    if (! $lt) {
                        $lt = Transaction::where('gateway_transaction_id', $verifiedInvoiceId)->orWhere('invoice_id', $verifiedInvoiceId)->lockForUpdate()->first();
                    }
                    if (! $lt) {
                        return;
                    }
                    $lockedOrder = $lt->order()->lockForUpdate()->first();
                    try {
                        $outcome = $this->paymentCompletionService->completeLocked(
                            $lt,
                            $lockedOrder,
                            $result,
                            ['test_bypass' => $this->isTestGatewayBypassAllowed()],
                        );
                    } catch (PaymentMismatchException $e) {
                        // F-09 parity: fail-closed marking inside the same lock.
                        Log::warning('Payment completion mismatch in error-callback - blocking order', [
                            'transaction_id' => $lt->id,
                            'reason' => $e->reason,
                            'context' => $e->context,
                        ]);
                        $sanitized = Str::limit(strip_tags((string) ($result->errorMessage ?? 'Amount or currency mismatch')), 500, '');
                        $merged = is_array($result->rawResponse) ? $result->rawResponse : [];
                        if (isset($lt->gateway_response['_callback_type'])) {
                            $merged['_callback_type'] = $lt->gateway_response['_callback_type'];
                        }
                        $lt->update(['status' => 'failed', 'gateway_response' => $merged, 'error_message' => $sanitized]);
                        $mismatchInError = true;

                        return;
                    }
                    // Only a fresh canonical completion flips the success flag;
                    // replays, non-pending orders, duplicate-holds, and unknown
                    // orders fall through with no second completion and no event.
                    if ($outcome === PaymentCompletionOutcome::Processed) {
                        $processedErrorSuccess = true;
                    }
                });
            } catch (CouponConsumptionException $e) {
                // F-01: mirror success-callback handling. Coupon refused completion
                // (fail-closed): transaction rolled back, order stays pending.
                // Record failure visibly; reconciliation surfaces paid-at-gateway /
                // pending-local for manual handling. Never bubble as 500.
                $couponBlockedError = $e;
            }
            if ($couponBlockedError) {
                try {
                    DB::transaction(function () use ($paymentId, $verifiedInvoiceId, $couponBlockedError) {
                        $lt = Transaction::where('gateway_transaction_id', $paymentId)->orWhere('invoice_id', $paymentId)->lockForUpdate()->first();
                        if (! $lt) {
                            $lt = Transaction::where('gateway_transaction_id', $verifiedInvoiceId)->orWhere('invoice_id', $verifiedInvoiceId)->lockForUpdate()->first();
                        }
                        if ($lt && $lt->status === 'pending') {
                            // M2 parity with success-callback: rotate token + stamp
                            // block reason so legitimate retry reprocesses.
                            $mergedErr = is_array($lt->gateway_response) ? $lt->gateway_response : [];
                            $mergedErr['_coupon_blocked_at'] = now()->toIso8601String();
                            $mergedErr['_coupon_blocked_reason'] = Str::limit(strip_tags($couponBlockedError->getMessage()), 500, '');
                            $lt->update([
                                'status' => 'failed',
                                'idempotency_key' => null,
                                'gateway_response' => $mergedErr,
                                'error_message' => Str::limit(strip_tags($couponBlockedError->getMessage()), 500, ''),
                            ]);
                        }
                    });
                } catch (Throwable $e) {
                    report($e);
                }
                try {
                    if ($order) {
                        event(new PaymentFailed($order->fresh()));
                    }
                } catch (Throwable $e) {
                    report($e);
                }
                $blockedMessage = Str::limit(strip_tags($couponBlockedError->getMessage()), 500, '');
                if ($errorCallbackType === 'mobile') {
                    return $this->apiResponse(PAYMENT_FAILED, 400, false, ['status' => 'failed', 'message' => $blockedMessage, 'payment_id' => $paymentId]);
                }

                return redirect(config('app.app_url_frontend').'/'.app()->getLocale().'/payment/failed?'.http_build_query(array_filter(['status' => 'failed', 'message' => $blockedMessage, 'order_id' => $order?->id], fn ($v) => $v !== null)));
            }
            if ($mismatchInError) {
                $sanitized = Str::limit(strip_tags((string) ($result->errorMessage ?? 'Amount or currency mismatch')), 500, '');
                try {
                    if ($order) {
                        event(new PaymentFailed($order));
                    }
                } catch (Throwable $e) {
                    report($e);
                }
                if ($errorCallbackType === 'mobile') {
                    return $this->apiResponse(PAYMENT_FAILED, 400, false, ['status' => 'failed', 'message' => $sanitized, 'payment_id' => $paymentId]);
                }

                return redirect(config('app.app_url_frontend').'/'.app()->getLocale().'/payment/failed?'.http_build_query(array_filter(['status' => 'failed', 'message' => $sanitized, 'order_id' => $order?->id], fn ($v) => $v !== null)));
            }
            if ($processedErrorSuccess) {
                // F-14: PaymentSucceeded contract never receives null. Only dispatch
                // when the authoritative order exists; otherwise skip (logged).
                try {
                    $fresh = $order ? $order->fresh() : null;
                    if ($fresh) {
                        event(new PaymentSucceeded($fresh));
                    } else {
                        Log::warning('PaymentSucceeded skipped: order missing in error-callback', ['payment_id' => $paymentId]);
                    }
                } catch (Throwable $e) {
                    report($e);
                }
            }
            // B4 parity: gateway-verified but locally unknown payment. Fail SAFE —
            // never present a success UI for an order that does not exist locally.
            if (! $order) {
                Log::warning('Payment error-callback for unknown order blocked', [
                    'payment_id' => $paymentId,
                    'gateway_verified' => $result->success,
                ]);
                $unknownMessage = __(PAYMENT_FAILED);
                if ($errorCallbackType === 'mobile') {
                    return $this->apiResponse(PAYMENT_FAILED, 400, false, [
                        'status' => 'failed',
                        'message' => $unknownMessage,
                        'payment_id' => $paymentId,
                    ]);
                }

                return redirect(config('app.app_url_frontend').'/'.app()->getLocale().'/payment/failed?'.http_build_query([
                    'status' => 'failed',
                    'message' => $unknownMessage,
                ]));
            }
            if ($errorCallbackType === 'mobile') {
                return $this->apiResponse(CHECKOUT_SUCCESSFUL, 200, true, [
                    'status' => 'success',
                    'message' => __(PAYMENT_SUCCESSFUL),
                    'payment_id' => $paymentId,
                ]);
            }

            return redirect(config('app.app_url_frontend').'/'.app()->getLocale().'/payment/success?'.http_build_query([
                'status' => 'success',
                'message' => __(PAYMENT_SUCCESSFUL),
                'order_id' => $order->id,
            ]));
        }

        $rawError = $result->errorMessage ?? __(PAYMENT_FAILED);
        $errorMessage = Str::limit(strip_tags((string) $rawError), 500, '');

        DB::transaction(function () use ($paymentId, $verifiedInvoiceId, $result, $errorMessage) {
            $lockedTransaction = Transaction::where('gateway_transaction_id', $paymentId)
                ->orWhere('invoice_id', $paymentId)
                ->lockForUpdate()
                ->first();

            if (! $lockedTransaction) {
                $lockedTransaction = Transaction::where('gateway_transaction_id', $verifiedInvoiceId)
                    ->orWhere('invoice_id', $verifiedInvoiceId)
                    ->lockForUpdate()
                    ->first();
            }

            if (! $lockedTransaction) {
                return;
            }
            if ($lockedTransaction->status !== 'pending') {
                return;
            }

            $existingResponse = is_array($lockedTransaction->gateway_response) ? $lockedTransaction->gateway_response : [];
            $callbackType = $existingResponse['_callback_type'] ?? null;
            $mergedResponse = is_array($result->rawResponse) ? $result->rawResponse : [];
            if ($callbackType) {
                $mergedResponse['_callback_type'] = $callbackType;
            }

            $lockedTransaction->update([
                'status' => 'failed',
                'gateway_response' => $mergedResponse,
                'error_message' => $errorMessage,
            ]);
        });

        try {
            if ($order) {
                event(new PaymentFailed($order));
            }
        } catch (Throwable $e) {
            report($e);
        }

        if ($errorCallbackType === 'mobile') {
            return $this->apiResponse(PAYMENT_FAILED, 400, false, [
                'status' => 'failed',
                'error' => $errorMessage,
                'payment_id' => $paymentId,
            ]);
        }

        return redirect(config('app.app_url_frontend').'/'.app()->getLocale().'/payment/failed?'.http_build_query(array_filter([
            'status' => 'failed',
            'error' => $errorMessage,
            'order_id' => $order?->id,
        ], fn ($v) => $v !== null)));
    }

    /**
     * Callback reference resolution: `paymentId` keeps precedence; Tap
     * redirects (DOC-FACT: developers.tap.company/docs/redirect) carry the
     * charge id as `tap_id` instead; Tabby HPP redirects append `payment_id`
     * (DOC-FACT: docs.tabby.ai payment-processing — the redirect urls are
     * called with the payment id); Tamara merchant_urls (success/failure/
     * cancel) carry Tamara's echo params — Tamara's own sample checkout URL
     * carries `orderId=`, so `order_id` then `orderId` are accepted as the
     * LOWEST-precedence fallbacks (UNVERIFIED exact param names — Tamara's
     * current docs do not pin the appended redirect params; the webhook +
     * reconciliation cover a customer who never returns). Fallback source
     * only — the id stays an untrusted lookup hint; the outcome is decided
     * by the server-side re-verification each callback performs.
     */
    private function paymentReference(Request $request): ?string
    {
        $paymentId = $request->query('paymentId', $request->input('paymentId'));

        if (! $paymentId) {
            $paymentId = $request->query('tap_id', $request->input('tap_id'));
        }

        if (! $paymentId) {
            $paymentId = $request->query('payment_id', $request->input('payment_id'));
        }

        if (! $paymentId) {
            $paymentId = $request->query('order_id', $request->input('order_id'));
        }

        if (! $paymentId) {
            $paymentId = $request->query('orderId', $request->input('orderId'));
        }

        return $paymentId;
    }

    private function getCallbackType(?Transaction $transaction, Request $request): string
    {
        if ($transaction && is_array($transaction->gateway_response)) {
            $storedType = $transaction->gateway_response['_callback_type'] ?? null;
            if ($storedType && in_array($storedType, ['web', 'mobile'], true)) {
                return $storedType;
            }
        }
        $requested = $request->input('type', $request->query('type'));
        if (in_array($requested, ['web', 'mobile'], true)) {
            return $requested;
        }

        return 'web';
    }

    /**
     * B5: test-gateway amount/currency bypass gate. The canonical base URL
     * lives in the `payment` tree (config/payment.php
     * gateways.myfatoorah.base_url, as the registry documents); the legacy
     * `services` tree (config/services.php myfatoorah.base_url) is read as a
     * fallback. When both are set, BOTH must point at the apitest host — a
     * split-brain config (one live, one test) fails closed. Bypass
     * additionally requires the explicit `payment.test_gateway_bypass_enabled`
     * flag AND a local/testing environment. Staging/QA pointing at apitest
     * therefore still blocks mismatches.
     */
    private function isTestGatewayBypassAllowed(): bool
    {
        $paymentUrl = trim((string) config('payment.gateways.myfatoorah.base_url', ''));
        $servicesUrl = trim((string) config('services.myfatoorah.base_url', ''));

        $candidates = array_values(array_filter([$paymentUrl, $servicesUrl], fn (string $url): bool => $url !== ''));

        // No URL configured anywhere → never bypass. Otherwise every
        // configured URL must indicate the test host.
        if ($candidates === []) {
            return false;
        }

        foreach ($candidates as $url) {
            if (! str_contains($url, 'apitest')) {
                return false;
            }
        }

        if (! config('payment.test_gateway_bypass_enabled', false)) {
            return false;
        }

        return app()->environment('local', 'testing');
    }
}
