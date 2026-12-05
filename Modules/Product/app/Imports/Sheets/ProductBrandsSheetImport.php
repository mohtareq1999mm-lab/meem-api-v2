<?php

namespace Modules\Product\Imports\Sheets;

use Modules\Product\Workbook\ProductWorkbookSchema;

// Parity port of Marvel\Imports\Sheets\ProductBrandsSheetImport
// (legacy packages/marvel/src/Imports/Sheets/ProductBrandsSheetImport.php lines 1-20).

class ProductBrandsSheetImport extends TaxonomySheetImport
{
    protected const SHEET = ProductWorkbookSchema::BRANDS;

    protected function slugColumn(): string
    {
        return 'brand_slug';
    }

    protected function queue(string $sku, array $slugs): void
    {
        $this->service->queueBrands($sku, $slugs);
    }
}
