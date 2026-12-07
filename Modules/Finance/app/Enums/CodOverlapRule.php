<?php

namespace Modules\Finance\Enums;

enum CodOverlapRule: string
{
    case FLAG = 'flag';
    case REJECT = 'reject';
}
