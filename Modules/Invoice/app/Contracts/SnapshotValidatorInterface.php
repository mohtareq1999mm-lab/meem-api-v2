<?php

declare(strict_types=1);

namespace Modules\Invoice\Contracts;

use Modules\Invoice\Exceptions\SnapshotValidationException;

/**
 * One snapshot rule — parity port of legacy app/Contracts/Services/Invoice/SnapshotValidatorInterface.php.
 *
 * The aggregate InvoiceSnapshotValidator runs every implementation in container order, so a new rule is one
 * class and one binding, never an edit to the aggregator.
 */
interface SnapshotValidatorInterface
{
    /**
     * @param  array<string, mixed>  $snapshot
     *
     * @throws SnapshotValidationException
     */
    public function validate(array $snapshot): void;
}
