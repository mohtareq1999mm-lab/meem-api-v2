<?php

namespace Modules\Finance\Enums;

/**
 * #156: lifecycle state of a settlement line's order linkage.
 */
enum CodSettlementMatchStatus: string
{
    case MATCHED = 'matched';
    case UNMATCHED = 'unmatched';
}
