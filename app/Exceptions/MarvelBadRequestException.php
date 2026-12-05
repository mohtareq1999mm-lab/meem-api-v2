<?php

namespace App\Exceptions;

use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

// Parity port of Marvel\Exceptions\MarvelBadRequestException
// (legacy packages/marvel/src/Exceptions/MarvelBadRequestException.php). An HttpException, so the
// global handler renders it with its own status (400 by default), not as a MarvelException.
class MarvelBadRequestException extends HttpException
{
    /**
     * @param  array<string, string>  $headers
     */
    public function __construct(string $message = SOMETHING_WENT_WRONG, int $statusCode = Response::HTTP_BAD_REQUEST, ?Throwable $previous = null, array $headers = [], int $code = 0)
    {
        parent::__construct($statusCode, $message, $previous, $headers, $code);
    }
}
