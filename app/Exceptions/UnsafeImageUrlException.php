<?php

namespace App\Exceptions;

use RuntimeException;

// Parity port of Marvel\Services\Import\UnsafeImageUrlException
// (legacy packages/marvel/src/Services/Import/UnsafeImageUrlException.php).
// Thrown by the SSRF guard when a URL fails the safe-import policy. The reason
// is internal detail; callers translate it into their own user-facing failure
// mode (bare exception, translated runtime exception).

class UnsafeImageUrlException extends RuntimeException {}
