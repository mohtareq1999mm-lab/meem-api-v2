<?php

declare(strict_types=1);

namespace Modules\Invoice\Exceptions;

use Exception;

/**
 * Parity port of legacy app/Exceptions/FinancialInvariantException.php: a fail-closed invoice snapshot failure. Generation
 * refuses the document rather than storing an inconsistent one.
 */
class FinancialInvariantException extends Exception
{
    public function __construct(string $message = 'Financial invariant violation')
    {
        parent::__construct($message);
    }
}
