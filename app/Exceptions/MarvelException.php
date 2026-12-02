<?php

namespace App\Exceptions;

use Exception;

/**
 * Parity port of Marvel\Exceptions\MarvelException
 * (legacy packages/marvel/src/Exceptions/PickbazarException.php lines 8-52).
 * The GraphQL `RendersErrorsExtensions` interface is dropped (no GraphQL in this project).
 */
class MarvelException extends Exception
{
    protected $reason;

    public function __construct(string $message = '', string $reason = '')
    {
        parent::__construct($message);

        $this->reason = $reason;
    }

    public function isClientSafe(): bool
    {
        return true;
    }

    public function getCategory(): string
    {
        return 'marvel';
    }

    public function extensionsContent(): array
    {
        return [
            'reason' => $this->reason,
        ];
    }
}
