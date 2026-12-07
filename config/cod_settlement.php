<?php

/*
 * COD settlement runtime knobs (legacy config/cod_settlement.php).
 */
return [
    // MySQL GET_LOCK timeout (seconds) for the statement scope lock.
    'scope_lock_timeout' => max(0, (int) env('COD_SETTLEMENT_SCOPE_LOCK_TIMEOUT', 5)),
];
