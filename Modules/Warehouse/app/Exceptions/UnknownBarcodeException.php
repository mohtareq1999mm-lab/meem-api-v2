<?php

namespace Modules\Warehouse\Exceptions;

use Illuminate\Support\Str;

// Parity port of App\Exceptions\UnknownBarcodeException (legacy app/Exceptions/UnknownBarcodeException.php lines 1-12).
class UnknownBarcodeException extends \RuntimeException
{
    public function __construct(string $code)
    {
        // The scanned code (or the 'empty' marker) stays machine-stable.
        // Capped: user-supplied scan input must not bloat the message.
        parent::__construct(__('wms.barcode.unknown', ['code' => Str::limit($code, 200)]));
    }
}
