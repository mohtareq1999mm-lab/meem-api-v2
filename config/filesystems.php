<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Filesystem Disk
    |--------------------------------------------------------------------------
    |
    | Here you may specify the default filesystem disk that should be used
    | by the framework. The "local" disk, as well as a variety of cloud
    | based disks are available to your application for file storage.
    |
    */

    'default' => env('FILESYSTEM_DISK', 'local'),

    /*
    |--------------------------------------------------------------------------
    | Filesystem Disks
    |--------------------------------------------------------------------------
    |
    | Below you may configure as many filesystem disks as necessary, and you
    | may even configure multiple disks for the same driver. Examples for
    | most supported storage drivers are configured here for reference.
    |
    | Supported drivers: "local", "ftp", "sftp", "s3"
    |
    */

    'disks' => [

        'local' => [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            'serve' => true,
            'throw' => false,
            'report' => false,
        ],

        'public' => [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => rtrim(env('APP_URL', 'http://localhost'), '/').'/storage',
            'visibility' => 'public',
            'throw' => false,
            'report' => false,
        ],

        // Parity: legacy config/filesystems.php lines 38-42. Digital-asset storage.
        'private' => [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            'visibility' => 'private',
        ],

        // Parity: legacy config/filesystems.php lines 44-48. Import workbooks and
        // generated exports live here, private and outside the public web root.
        'imports' => [
            'driver' => 'local',
            'root' => storage_path('app/private/imports'),
            'visibility' => 'private',
            'throw' => false,
            'report' => false,
        ],

        'users' => [
            'driver' => 'local',
            'root' => storage_path('app/public/users'),
            'url' => env('APP_URL').'/storage/users',
            'visibility' => 'public',
        ],

        'brands' => [
            'driver' => 'local',
            'root' => storage_path('app/public/brands'),
            'url' => env('APP_URL').'/storage/brands',
            'visibility' => 'public',
        ],

        'promotions' => [
            'driver' => 'local',
            'root' => storage_path('app/public/promotions'),
            'url' => env('APP_URL').'/storage/promotions',
            'visibility' => 'public',
        ],

        'settings' => [
            'driver' => 'local',
            'root' => storage_path('app/public/settings'),
            'url' => env('APP_URL').'/storage/settings',
            'visibility' => 'public',
        ],

        'coupons' => [
            'driver' => 'local',
            'root' => storage_path('app/public/coupons'),
            'url' => env('APP_URL').'/storage/coupons',
            'visibility' => 'public',
        ],

        'flashSales' => [
            'driver' => 'local',
            'root' => storage_path('app/public/flash-sales'),
            'url' => env('APP_URL').'/storage/flash-sales',
            'visibility' => 'public',
        ],

        'tags' => [
            'driver' => 'local',
            'root' => storage_path('app/public/tags'),
            'url' => env('APP_URL').'/storage/tags',
            'visibility' => 'public',
        ],

        'categories' => [
            'driver' => 'local',
            'root' => storage_path('app/public/categories'),
            'url' => env('APP_URL').'/storage/categories',
            'visibility' => 'public',
        ],

        // M1: legacy config/filesystems.php lines 80-85.
        'banners' => [
            'driver' => 'local',
            'root' => storage_path('app/public/banners'),
            'url' => env('APP_URL').'/storage/banners',
            'visibility' => 'public',
        ],

        // M2: legacy config/filesystems.php lines 86-91.
        'sliders' => [
            'driver' => 'local',
            'root' => storage_path('app/public/sliders'),
            'url' => env('APP_URL').'/storage/sliders',
            'visibility' => 'public',
        ],

        // M3: legacy config/filesystems.php lines 140-145.
        'heroes' => [
            'driver' => 'local',
            'root' => storage_path('app/public/heroes'),
            'url' => env('APP_URL').'/storage/heroes',
            'visibility' => 'public',
        ],

        // M7: legacy config/filesystems.php lines 134-139.
        'static-pages' => [
            'driver' => 'local',
            'root' => storage_path('app/public/static-pages'),
            'url' => env('APP_URL').'/storage/static-pages',
            'visibility' => 'public',
        ],

        // K6a: legacy config/filesystems.php lines 92-97.
        'products' => [
            'driver' => 'local',
            'root' => storage_path('app/public/products'),
            'url' => env('APP_URL').'/storage/products',
            'visibility' => 'public',
        ],

        // B4: legacy config/filesystems.php lines 110-115.
        'reviews' => [
            'driver' => 'local',
            'root' => storage_path('app/public/reviews'),
            'url' => env('APP_URL').'/storage/reviews',
            'visibility' => 'public',
        ],

        's3' => [
            'driver' => 's3',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION'),
            'bucket' => env('AWS_BUCKET'),
            'url' => env('AWS_URL'),
            'endpoint' => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            'throw' => false,
            'report' => false,
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Symbolic Links
    |--------------------------------------------------------------------------
    |
    | Here you may configure the symbolic links that will be created when the
    | `storage:link` Artisan command is executed. The array keys should be
    | the locations of the links and the values should be their targets.
    |
    */

    'links' => [
        public_path('storage') => storage_path('app/public'),
    ],

];
