<?php

declare(strict_types=1);

namespace App\Services\Payment;

use Modules\Currency\Services\CurrencyService;
use Modules\Order\Models\Order;
use Throwable;

/**
 * Catalog currency authority for the payment path.
 *
 * Parity port of legacy app/Services/Payment/PaymentCurrencyResolver.php (all 50 lines).
 *
 * Payment/order currency is ALWAYS the Admin catalog currency.
 *
 * Deviation D1: legacy's redundant `!== null` guards after isset() are dropped (PHPStan: the
 * strict comparison is always true); isset() alone carries the same meaning.
 */
final class PaymentCurrencyResolver
{
    public function __construct(
        private CurrencyService $currencyService,
    ) {}

    public function current(): string
    {
        return strtoupper(trim($this->currencyService->getCatalogCode()));
    }

    public function forOrder(Order $order): string
    {
        $catalog = isset($order->catalog_currency_code) && trim((string) $order->catalog_currency_code) !== ''
            ? trim((string) $order->catalog_currency_code)
            : null;

        if ($catalog !== null) {
            return strtoupper($catalog);
        }

        $currency = isset($order->currency_code) && trim((string) $order->currency_code) !== ''
            ? trim((string) $order->currency_code)
            : null;

        if ($currency !== null) {
            return strtoupper($currency);
        }

        try {
            return strtoupper(trim($this->currencyService->getCatalogCode()));
        } catch (Throwable $e) {
            return strtoupper(trim((string) config('payment.default_currency', 'KWD')));
        }
    }
}
