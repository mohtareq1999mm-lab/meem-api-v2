<?php

namespace App\Enums;

use App\Enums\Concerns\ConstantValues;

/**
 * Class RoleType
 */
final class ProductType
{
    use ConstantValues;

    public const SIMPLE = 'simple';

    public const VARIABLE = 'variable';
}
