<?php

namespace App\Enums\Concerns;

use ReflectionClass;

// Stand-in for the BenSampo `Enum::getValues()` the legacy product enums relied on
// (ADR 0045: BenSampo not installed; the enums stay constant classes).
trait ConstantValues
{
    /**
     * @return array<int, string>
     */
    public static function getValues(): array
    {
        return array_values((new ReflectionClass(static::class))->getConstants());
    }
}
