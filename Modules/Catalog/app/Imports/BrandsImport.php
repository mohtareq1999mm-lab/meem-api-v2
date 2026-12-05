<?php

namespace Modules\Catalog\Imports;

use App\Services\Import\BrandImportService;
use Maatwebsite\Excel\Concerns\Import;
use Maatwebsite\Excel\Concerns\SkipsUnknownSheets;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Modules\Catalog\Imports\Sheets\BrandSheetImport;

// Parity port of Marvel\Imports\BrandsImport
// (legacy packages/marvel/src/Imports/BrandsImport.php lines 1-30).
class BrandsImport implements Import, SkipsUnknownSheets, WithMultipleSheets
{
    protected BrandImportService $service;

    public function __construct(BrandImportService $service)
    {
        $this->service = $service;
    }

    public function sheets(): array
    {
        return [
            0 => new BrandSheetImport($this->service),
        ];
    }

    public function onUnknownSheet($sheetName): void
    {
        // Intentionally ignore unknown sheets (e.g., stray 'Notes' sheet)
    }
}
