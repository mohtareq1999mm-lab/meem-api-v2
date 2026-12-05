<?php

namespace Modules\Catalog\Imports;

use App\Services\Import\CategoryImportService;
use Maatwebsite\Excel\Concerns\Import;
use Maatwebsite\Excel\Concerns\SkipsUnknownSheets;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Modules\Catalog\Imports\Sheets\CategoriesSheetImport;

// Parity port of Marvel\Imports\CategoriesImport
// (legacy packages/marvel/src/Imports/CategoriesImport.php lines 1-29).

class CategoriesImport implements Import, SkipsUnknownSheets, WithMultipleSheets
{
    protected CategoryImportService $service;

    public function __construct(CategoryImportService $service)
    {
        $this->service = $service;
    }

    public function sheets(): array
    {
        return [
            0 => new CategoriesSheetImport($this->service),
        ];
    }

    public function onUnknownSheet($sheetName): void
    {
        // Ignore stray sheets
    }
}
