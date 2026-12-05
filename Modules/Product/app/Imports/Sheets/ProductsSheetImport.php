<?php

namespace Modules\Product\Imports\Sheets;

use Modules\Product\Workbook\ProductWorkbookSchema;

// Parity port of Marvel\Imports\Sheets\ProductsSheetImport
// (legacy packages/marvel/src/Imports/Sheets/ProductsSheetImport.php lines 1-15).

class ProductsSheetImport extends RowSheetImport
{
    protected const SHEET = ProductWorkbookSchema::PRODUCTS;

    protected function processRow(array $row, int $excelRow): void
    {
        $this->service->processProductRow($row, $excelRow);
    }
}
