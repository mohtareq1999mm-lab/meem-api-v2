<?php

namespace Modules\Product\Imports;

use App\Services\Import\ProductImportService;
use Maatwebsite\Excel\Concerns\Import;
use Maatwebsite\Excel\Concerns\SkipsUnknownSheets;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Modules\Product\Workbook\ProductWorkbookSchema;

// Parity port of Marvel\Imports\ProductsImport
// (legacy packages/marvel/src/Imports/ProductsImport.php lines 1-40).
//
// maatwebsite/excel v4 requires the Concerns\Import marker on the import object (the same v4 rule
// that requires Concerns\Export on exporters, see ADR 0046); the legacy class carried only the
// sheet concerns.

class ProductsImport implements Import, SkipsUnknownSheets, WithMultipleSheets
{
    protected ProductImportService $service;

    protected bool $withImages;

    public function __construct(ProductImportService $service, bool $withImages = true)
    {
        $this->service = $service;
        $this->withImages = $withImages;
    }

    /**
     * @return array<string, object>
     */
    public function sheets(): array
    {
        $sheets = [];

        foreach (ProductWorkbookSchema::importers() as $key => $importerClass) {
            if ($key === ProductWorkbookSchema::IMAGES && ! $this->withImages) {
                continue;
            }

            $sheets[ProductWorkbookSchema::title($key)] = new $importerClass($this->service);
        }

        return $sheets;
    }

    public function onUnknownSheet($sheetName): void
    {
        // Intentionally ignore unknown or omitted sheets (e.g. legacy 8-sheet
        // workbooks without product_barcodes)
    }
}
