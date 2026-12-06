<?php

declare(strict_types=1);

namespace Modules\Invoice\Services\Validators;

use Modules\Invoice\Contracts\SnapshotValidatorInterface;
use Modules\Invoice\Exceptions\SnapshotValidationException;

/**
 * Money fields are numeric with at most three decimals — parity port of legacy
 * app/Services/Invoice/Validators/MoneyValidator.php (all lines).
 */
class MoneyValidator implements SnapshotValidatorInterface
{
    private const MAX_DECIMAL_PLACES = 3;

    /**
     * @param  array<string, mixed>  $snapshot
     */
    public function validate(array $snapshot): void
    {
        $pricing = (array) ($snapshot['pricing_breakdown'] ?? []);

        $this->validateMoneyField($pricing['subtotal'] ?? null, 'subtotal');
        $this->validateMoneyField($pricing['promotion_discount'] ?? null, 'promotion_discount');
        $this->validateMoneyField($pricing['coupon_discount'] ?? null, 'coupon_discount');
        $this->validateMoneyField($pricing['shipping_price'] ?? null, 'shipping_price');
        $this->validateMoneyField($pricing['total'] ?? null, 'total');

        foreach ((array) ($snapshot['items'] ?? []) as $index => $item) {
            $item = (array) $item;
            $this->validateMoneyField($item['unit_price'] ?? null, "items[{$index}].unit_price");
            $this->validateMoneyField($item['total_price'] ?? null, "items[{$index}].total_price");
        }
    }

    private function validateMoneyField(mixed $value, string $field): void
    {
        if ($value === null) {
            return;
        }

        if (! is_numeric($value)) {
            throw new SnapshotValidationException(
                "{$field} must be numeric, got ".gettype($value)
            );
        }

        $parts = explode('.', (string) $value);

        if (isset($parts[1]) && strlen($parts[1]) > self::MAX_DECIMAL_PLACES) {
            throw new SnapshotValidationException(
                "{$field} has more than ".self::MAX_DECIMAL_PLACES.' decimal places'
            );
        }
    }
}
