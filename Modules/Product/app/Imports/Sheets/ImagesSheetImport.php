<?php

namespace Modules\Product\Imports\Sheets;

use Modules\Product\Workbook\ProductWorkbookSchema;

// Parity port of Marvel\Imports\Sheets\ImagesSheetImport
// (legacy packages/marvel/src/Imports/Sheets/ImagesSheetImport.php lines 1-24).

class ImagesSheetImport extends RowSheetImport
{
    protected const SHEET = ProductWorkbookSchema::IMAGES;

    protected function processRow(array $row, int $excelRow): void
    {
        $keyColumn = ProductWorkbookSchema::keyColumn(static::SHEET);
        $sku = $row[$keyColumn] ?? '';

        if (empty($sku)) {
            return;
        }

        foreach (ProductWorkbookSchema::imageUrls($row) as $imageUrl) {
            $this->service->processProductImage($sku, $imageUrl, $excelRow);
        }
    }
}
