<?php

// Parity port of the legacy config/marvel.php import block
// (legacy config/marvel.php lines 14-20). v2 has no config/marvel.php, so the
// import sample paths live in their own file (deviation S34, see
// docs/specs/catalog/tickets/K6c2-products-import.md). The category and brand
// sample paths landed with their own tickets (K4 brands, K5 categories).

return [
    /*
    |--------------------------------------------------------------------------
    | Import Sample Files
    |--------------------------------------------------------------------------
    |
    | Paths to the sample Excel files for import templates.
    | These files are used by the downloadSample endpoints.
    |
    */

    'samples' => [
        'product' => base_path('Modules/Product/resources/products/product-import-sample.xlsx'),
        // K4: legacy config/marvel.php brand sample path.
        'brand' => base_path('Modules/Catalog/resources/brands/brand-import-sample.xlsx'),
        // K5: legacy config/marvel.php category sample path.
        'category' => base_path('Modules/Catalog/resources/categories/category-import-sample.xlsx'),
    ],
];
