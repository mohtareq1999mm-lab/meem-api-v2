<?php

namespace Modules\Catalog\Imports\Sheets;

use App\Services\Import\BrandImportService;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\SkipsEmptyRows;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithTitle;

// Parity port of Marvel\Imports\Sheets\BrandSheetImport
// (legacy packages/marvel/src/Imports/Sheets/BrandSheetImport.php lines 1-30).
class BrandSheetImport implements SkipsEmptyRows, ToCollection, WithHeadingRow, WithTitle
{
    protected BrandImportService $service;

    public function __construct(BrandImportService $service)
    {
        $this->service = $service;
    }

    public function title(): string
    {
        return 'brands';
    }

    public function collection(Collection $rows): void
    {
        $this->service->processRows($rows);
    }
}
