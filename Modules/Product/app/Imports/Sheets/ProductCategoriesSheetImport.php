<?php

namespace Modules\Product\Imports\Sheets;

use Modules\Product\Workbook\ProductWorkbookSchema;

// Parity port of Marvel\Imports\Sheets\ProductCategoriesSheetImport
// (legacy packages/marvel/src/Imports/Sheets/ProductCategoriesSheetImport.php lines 1-20).

class ProductCategoriesSheetImport extends TaxonomySheetImport
{
    protected const SHEET = ProductWorkbookSchema::CATEGORIES;

    protected function slugColumn(): string
    {
        return 'category_slug';
    }

    protected function queue(string $sku, array $slugs): void
    {
        $this->service->queueCategories($sku, $slugs);
    }
}
