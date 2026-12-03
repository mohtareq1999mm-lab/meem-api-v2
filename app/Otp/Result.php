<?php

namespace App\Otp;

use InvalidArgumentException;

// Parity port of Marvel\Otp\Result (legacy packages/marvel/src/Otp/Result.php lines 1-120).
class Result
{
    /**
     * @var bool
     */
    private $valid;

    /**
     * @var array
     */
    private $errors;

    /**
     * @var string
     */
    private $id;

    /**
     * True when the failure came from the PROVIDER (outage, refused
     * dispatch, transport error) rather than from a rejected code or id.
     *
     * @var bool
     */
    private $providerError = false;

    /**
     * Result constructor.
     *
     * @param  mixed  $value  => string $id | array $errors
     */
    public function __construct($value)
    {
        if (is_string($value)) {
            $this->id = $value;
            $this->valid = true;
        } elseif (is_array($value)) {
            $this->errors = $value;
            $this->valid = false;
        } else {
            throw new InvalidArgumentException('Invalid argument: Only string or array allowed.');
        }
    }

    /**
     * A provider-originated failure: the gateway could not complete its
     * work (outage, transport error, refused dispatch). Still invalid for
     * every existing isValid() consumer; additionally classifiable.
     */
    public static function providerError(array $errors): self
    {
        $result = new self($errors);
        $result->providerError = true;

        return $result;
    }

    public function isProviderError(): bool
    {
        return $this->providerError;
    }

    public function isValid(): bool
    {
        return $this->valid;
    }

    public function getErrors(): array
    {
        return $this->errors;
    }

    public function getId(): string
    {
        return $this->id;
    }
}
