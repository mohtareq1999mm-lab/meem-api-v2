<?php

/*
 * API-only application (ADR 0028). The rest of the sanctum config is merged from the package defaults.
 *
 * Sanctum checks the guards listed here for a stateful (session) user before it falls back to the
 * bearer token (Laravel\Sanctum\Guard::__invoke). The package default is ['web'], and v2 has no
 * session guard, so the list is empty: every request is authenticated by its token only.
 */
return [

    'guard' => [],

];
