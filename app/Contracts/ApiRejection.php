<?php

namespace App\Contracts;

/** Parity port of legacy app/Contracts/ApiRejection.php. */
interface ApiRejection
{
    public function statusCode(): int;

    public function message(): string;

    public function errors(): array;

    public function data(): array;
}
