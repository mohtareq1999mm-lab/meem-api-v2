<?php

namespace Modules\Product\Exports;

use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Product\Workbook\ProductWorkbookSchema;

// Parity port of Marvel\Exports\ProductsExport
// (legacy packages/marvel/src/Exports/ProductsExport.php lines 1-37).
class ProductsExport implements Export, WithMultipleSheets
{
    /**
     * @param  array<string, mixed>  $filters
     */
    public function __construct(protected array $filters = []) {}

    /**
     * @return array<string, object>
     */
    public function sheets(): array
    {
        $sheets = [];

        foreach (ProductWorkbookSchema::exporters() as $key => $exporterClass) {
            $sheets[ProductWorkbookSchema::title($key)] = new $exporterClass($this->filters);
        }

        return $sheets;
    }

    public function store(string $filename, string $disk)
    {
        return Excel::store($this, $filename, $disk);
    }
}
