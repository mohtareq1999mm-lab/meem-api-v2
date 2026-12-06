<?php

declare(strict_types=1);

namespace Modules\Invoice\Exceptions;

use Exception;

/**
 * Parity port of legacy app/Exceptions/CurrencyMismatchException.php: a fail-closed invoice snapshot failure. Generation
 * refuses the document rather than storing an inconsistent one.
 */
class CurrencyMismatchException extends Exception
{
    public function __construct(string $message = 'Currency mismatch detected')
    {
        parent::__construct($message);
    }
}
