<?php

namespace Modules\Product\Exports\Sheets;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithTitle;
use Modules\Product\Exports\ExportFilterApplier;
use Modules\Product\Workbook\ProductWorkbookSchema;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;

// Parity port of Marvel\Exports\Sheets\ProductBarcodesSheetExport
// (legacy packages/marvel/src/Exports/Sheets/ProductBarcodesSheetExport.php lines 1-75).
// Barcodes are written as text so long digit strings keep their leading zeros.
class ProductBarcodesSheetExport extends DefaultValueBinder implements FromQuery, WithCustomValueBinder, WithHeadings, WithMapping, WithTitle
{
    /**
     * @param  array<string, mixed>  $filters
     */
    public function __construct(protected array $filters = []) {}

    public function title(): string
    {
        return ProductWorkbookSchema::title(ProductWorkbookSchema::PRODUCT_BARCODES);
    }

    public function query(): Builder
    {
        $query = DB::table('product_barcodes')
            ->join('products', 'products.id', '=', 'product_barcodes.product_id')
            ->whereNull('products.deleted_at')
            ->select([
                'products.sku as product_sku',
                'product_barcodes.piece_barcode',
                'product_barcodes.carton_barcode',
                'product_barcodes.pieces_per_carton',
                'product_barcodes.product_id',
            ]);

        ExportFilterApplier::apply($query, $this->filters, ProductWorkbookSchema::exportFilters(ProductWorkbookSchema::PRODUCT_BARCODES));

        return $query->orderBy('product_barcodes.product_id');
    }

    /**
     * @return array<string, mixed>
     */
    public function map($row): array
    {
        return [
            'product_sku' => $row->product_sku ?? '',
            'piece_barcode' => $row->piece_barcode ?? '',
            'carton_barcode' => $row->carton_barcode ?? '',
            'pieces_per_carton' => $row->pieces_per_carton ?? '',
        ];
    }

    /**
     * @return array<int, string>
     */
    public function headings(): array
    {
        return ProductWorkbookSchema::headings(ProductWorkbookSchema::PRODUCT_BARCODES);
    }

    public function bindValue(Cell $cell, $value): bool
    {
        if (in_array($cell->getColumn(), ['B', 'C'], true) && $cell->getRow() > 1 && $value !== null && $value !== '') {
            $cell->setValueExplicit((string) $value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }
}
