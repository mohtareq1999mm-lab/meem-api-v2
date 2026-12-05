<?php

namespace Modules\Product\Imports\Sheets;

use Modules\Product\Workbook\ProductWorkbookSchema;

// Parity port of Marvel\Imports\Sheets\ProductBarcodesSheetImport
// (legacy packages/marvel/src/Imports/Sheets/ProductBarcodesSheetImport.php lines 1-15).

class ProductBarcodesSheetImport extends RowSheetImport
{
    protected const SHEET = ProductWorkbookSchema::PRODUCT_BARCODES;

    protected function processRow(array $row, int $excelRow): void
    {
        $this->service->processBarcodeRow($row, $excelRow);
    }
}
