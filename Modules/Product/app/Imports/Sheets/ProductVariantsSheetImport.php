<?php

namespace Modules\Product\Imports\Sheets;

use Modules\Product\Workbook\ProductWorkbookSchema;

// Parity port of Marvel\Imports\Sheets\ProductVariantsSheetImport
// (legacy packages/marvel/src/Imports/Sheets/ProductVariantsSheetImport.php lines 1-15).

class ProductVariantsSheetImport extends RowSheetImport
{
    protected const SHEET = ProductWorkbookSchema::PRODUCT_VARIANTS;

    protected function processRow(array $row, int $excelRow): void
    {
        $this->service->processVariantRow($row, $excelRow);
    }
}
