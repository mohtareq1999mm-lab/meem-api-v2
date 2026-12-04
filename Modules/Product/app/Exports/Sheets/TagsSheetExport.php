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

// Parity port of Marvel\Exports\Sheets\TagsSheetExport
// (legacy packages/marvel/src/Exports/Sheets/TagsSheetExport.php lines 1-51).
class TagsSheetExport implements FromQuery, WithHeadings, WithMapping, WithTitle
{
    /**
     * @param  array<string, mixed>  $filters
     */
    public function __construct(protected array $filters = []) {}

    public function title(): string
    {
        return ProductWorkbookSchema::title(ProductWorkbookSchema::TAGS);
    }

    public function query(): Builder
    {
        $query = DB::table('product_tag')
            ->join('products', 'products.id', '=', 'product_tag.product_id')
            ->join('tags', 'tags.id', '=', 'product_tag.tag_id')
            ->select(['products.sku as product_sku', 'tags.slug as tag_slug', 'product_tag.product_id']);

        ExportFilterApplier::apply($query, $this->filters, ProductWorkbookSchema::exportFilters(ProductWorkbookSchema::TAGS));

        return $query->orderBy('product_tag.product_id')->orderBy('tags.id');
    }

    /**
     * @return array<string, mixed>
     */
    public function map($row): array
    {
        return [
            'product_sku' => $row->product_sku,
            'tag_slug' => $row->tag_slug,
        ];
    }

    /**
     * @return array<int, string>
     */
    public function headings(): array
    {
        return ProductWorkbookSchema::headings(ProductWorkbookSchema::TAGS);
    }
}
