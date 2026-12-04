<?php

namespace Modules\Product\Exports\Sheets;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithTitle;
use Modules\Product\Exports\ExportFilterApplier;
use Modules\Product\Workbook\ProductWorkbookSchema;

// Parity port of Marvel\Exports\Sheets\BrandsSheetExport
// (legacy packages/marvel/src/Exports/Sheets/BrandsSheetExport.php lines 1-51).
class BrandsSheetExport implements FromQuery, WithHeadings, WithMapping, WithTitle
{
    /**
     * @param  array<string, mixed>  $filters
     */
    public function __construct(protected array $filters = []) {}

    public function title(): string
    {
        return ProductWorkbookSchema::title(ProductWorkbookSchema::BRANDS);
    }

    public function query(): Builder
    {
        $query = DB::table('brand_product')
            ->join('products', 'products.id', '=', 'brand_product.product_id')
            ->join('brands', 'brands.id', '=', 'brand_product.brand_id')
            ->select(['products.sku as product_sku', 'brands.slug as brand_slug', 'brand_product.product_id']);

        ExportFilterApplier::apply($query, $this->filters, ProductWorkbookSchema::exportFilters(ProductWorkbookSchema::BRANDS));

        return $query->orderBy('brand_product.product_id')->orderBy('brands.id');
    }

    /**
     * @return array<string, mixed>
     */
    public function map($row): array
    {
        return [
            'product_sku' => $row->product_sku,
            'brand_slug' => $row->brand_slug,
        ];
    }

    /**
     * @return array<int, string>
     */
    public function headings(): array
    {
        return ProductWorkbookSchema::headings(ProductWorkbookSchema::BRANDS);
    }
}
