<?php

namespace Modules\Catalog\Imports\Sheets;

use App\Services\Import\CategoryImportService;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\SkipsEmptyRows;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithTitle;

// Parity port of Marvel\Imports\Sheets\CategoriesSheetImport
// (legacy packages/marvel/src/Imports/Sheets/CategoriesSheetImport.php lines 1-30).

class CategoriesSheetImport implements SkipsEmptyRows, ToCollection, WithHeadingRow, WithTitle
{
    protected CategoryImportService $service;

    public function __construct(CategoryImportService $service)
    {
        $this->service = $service;
    }

    public function title(): string
    {
        return 'categories';
    }

    public function collection(Collection $rows): void
    {
        $this->service->processRows($rows);
    }
}
