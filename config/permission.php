<?php

use Modules\Access\Models\Role;
use Spatie\Permission\Models\Permission;

/*
 * Parity port of legacy packages/marvel/config/permission.php (models block only).
 * The rest of the spatie config is merged from the package defaults.
 *
 * Legacy points the permission package at its own Role model so the role
 * `display_name` can be stored as translations (spatie/laravel-translatable).
 */
return [

    'models' => [

        'permission' => Permission::class,

        'role' => Role::class,

    ],

];
