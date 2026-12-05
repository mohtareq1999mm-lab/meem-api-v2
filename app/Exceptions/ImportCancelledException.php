<?php

namespace App\Exceptions;

use RuntimeException;

// Parity port of Marvel\Exceptions\ImportCancelledException
// (legacy packages/marvel/src/Exceptions/ImportCancelledException.php lines 1-15).

class ImportCancelledException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Import was cancelled by user');
    }
}
