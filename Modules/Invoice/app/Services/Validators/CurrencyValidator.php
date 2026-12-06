<?php

declare(strict_types=1);

namespace Modules\Invoice\Services\Validators;

use Modules\Invoice\Contracts\SnapshotValidatorInterface;
use Modules\Invoice\Exceptions\CurrencyMismatchException;

/**
 * The snapshot currency must be a checkout-supported currency — parity port of legacy
 * app/Services/Invoice/Validators/CurrencyValidator.php (all lines).
 *
 * The configured gateway list is the single source of truth; the hardcoded fallback only covers tests and
 * early boot, and stays a subset of what checkout accepts.
 */
class CurrencyValidator implements SnapshotValidatorInterface
{
    private const FALLBACK_CURRENCIES = ['EGP', 'USD', 'EUR', 'GBP', 'SAR', 'AED', 'KWD', 'BHD', 'QAR', 'OMR'];

    /**
     * @param  array<string, mixed>  $snapshot
     */
    public function validate(array $snapshot): void
    {
        $currency = (array) ($snapshot['pricing_breakdown'] ?? []);
        $currency = $currency['currency'] ?? null;

        if ($currency === null) {
            throw new CurrencyMismatchException('Currency is missing from pricing_breakdown');
        }

        $configured = config('payment.gateways.myfatoorah.supported_currencies', []);
        $allowed = is_array($configured) && $configured !== []
            ? array_map('strtoupper', array_map('strval', $configured))
            : self::FALLBACK_CURRENCIES;

        if (! in_array(strtoupper((string) $currency), $allowed, true)) {
            throw new CurrencyMismatchException("Unsupported currency: {$currency}");
        }
    }
}
