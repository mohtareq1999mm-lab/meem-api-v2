<?php

declare(strict_types=1);

namespace Modules\Invoice\Services;

use Modules\Invoice\Contracts\SnapshotValidatorInterface;

/**
 * Runs every bound snapshot rule — parity port of legacy
 * app/Services/Invoice/InvoiceSnapshotValidator.php (all lines).
 *
 * The rule set is injected (see the InvoiceServiceProvider binding) so the order is explicit and a new rule
 * never edits this class.
 */
class InvoiceSnapshotValidator
{
    /**
     * @param  array<int, SnapshotValidatorInterface>  $validators
     */
    public function __construct(private readonly array $validators) {}

    /**
     * @param  array<string, mixed>  $snapshot
     */
    public function validate(array $snapshot): void
    {
        foreach ($this->validators as $validator) {
            $validator->validate($snapshot);
        }
    }
}
