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

// Parity port of Marvel\Exports\Sheets\CategoriesSheetExport
// (legacy packages/marvel/src/Exports/Sheets/CategoriesSheetExport.php lines 1-51).
class CategoriesSheetExport implements FromQuery, WithHeadings, WithMapping, WithTitle
{
    /**
     * @param  array<string, mixed>  $filters
     */
    public function __construct(protected array $filters = []) {}

    public function title(): string
    {
        return ProductWorkbookSchema::title(ProductWorkbookSchema::CATEGORIES);
    }

    public function query(): Builder
    {
        $query = DB::table('category_product')
            ->join('products', 'products.id', '=', 'category_product.product_id')
            ->join('categories', 'categories.id', '=', 'category_product.category_id')
            ->select(['products.sku as product_sku', 'categories.slug as category_slug', 'category_product.product_id']);

        ExportFilterApplier::apply($query, $this->filters, ProductWorkbookSchema::exportFilters(ProductWorkbookSchema::CATEGORIES));

        return $query->orderBy('category_product.product_id')->orderBy('categories.id');
    }

    /**
     * @return array<string, mixed>
     */
    public function map($row): array
    {
        return [
            'product_sku' => $row->product_sku,
            'category_slug' => $row->category_slug,
        ];
    }

    /**
     * @return array<int, string>
     */
    public function headings(): array
    {
        return ProductWorkbookSchema::headings(ProductWorkbookSchema::CATEGORIES);
    }
}
