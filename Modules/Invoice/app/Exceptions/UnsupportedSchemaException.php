<?php

declare(strict_types=1);

namespace Modules\Invoice\Exceptions;

use Exception;

/**
 * Parity port of legacy app/Exceptions/UnsupportedSchemaException.php: a fail-closed invoice snapshot failure. Generation
 * refuses the document rather than storing an inconsistent one.
 */
class UnsupportedSchemaException extends Exception
{
    public function __construct(string $message = 'Unsupported snapshot schema version')
    {
        parent::__construct($message);
    }
}
