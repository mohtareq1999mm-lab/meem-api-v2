<?php

/*
 * Broadcasting config (owner decision, T7 option أ).
 *
 * `App\Events\AdminLoggedIn` forces the `pusher` connection (legacy parity), and v2 has no Pusher account yet.
 * The connection therefore uses Laravel's `log` driver: broadcasts are written to the log instead of being sent.
 * Swap this driver to `pusher` (and set the PUSHER_* env vars) when real-time admin notifications land.
 *
 * The rest of the framework's broadcasting config is merged from the framework defaults.
 */
return [

    'default' => env('BROADCAST_CONNECTION', 'log'),

    'connections' => [

        'pusher' => [
            'driver' => 'log',
        ],

        'log' => [
            'driver' => 'log',
        ],

    ],

];
