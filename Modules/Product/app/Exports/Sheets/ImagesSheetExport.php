<?php

namespace Modules\Product\Exports\Sheets;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithTitle;
use Modules\Product\Exports\ExportFilterApplier;
use Modules\Product\Models\Product;
use Modules\Product\Workbook\ProductWorkbookSchema;

// Parity port of Marvel\Exports\Sheets\ImagesSheetExport
// (legacy packages/marvel/src/Exports/Sheets/ImagesSheetExport.php lines 1-77).
class ImagesSheetExport implements FromQuery, WithHeadings, WithMapping, WithTitle
{
    /**
     * @param  array<string, mixed>  $filters
     */
    public function __construct(protected array $filters = []) {}

    public function title(): string
    {
        return ProductWorkbookSchema::title(ProductWorkbookSchema::IMAGES);
    }

    public function query(): Builder
    {
        $query = DB::table('media')
            ->join('products', function ($join) {
                $join->on('products.id', '=', 'media.model_id')
                    ->where('media.model_type', '=', Product::class)
                    ->where('media.collection_name', '=', 'products');
            })
            ->whereNull('products.deleted_at')
            ->select(['products.sku as product_sku', 'media.id as media_id', 'media.file_name', 'media.disk', 'media.conversions_disk']);

        ExportFilterApplier::apply($query, $this->filters, ProductWorkbookSchema::exportFilters(ProductWorkbookSchema::IMAGES));

        return $query->orderBy('media.model_id')->orderBy('media.id');
    }

    /**
     * @return array<string, mixed>
     */
    public function map($row): array
    {
        // Avoid a per-row Media lookup: build the URL from the stored file_name/disk.
        $url = $row->file_name ?? '';
        if ($url !== '' && ! empty($row->disk)) {
            try {
                $disk = $row->disk;
                if (Storage::disk($disk)->exists($row->file_name)) {
                    $url = Storage::disk($disk)->url($row->file_name);
                } elseif (Storage::disk('products')->exists($row->file_name)) {
                    $url = Storage::disk('products')->url($row->file_name);
                } elseif (Storage::disk('public')->exists($row->file_name)) {
                    $url = Storage::disk('public')->url($row->file_name);
                }
            } catch (\Throwable $e) {
                $url = $row->file_name ?? '';
            }
        }

        return [
            'product_sku' => $row->product_sku,
            'image' => $url,
        ];
    }

    /**
     * @return array<int, string>
     */
    public function headings(): array
    {
        return ProductWorkbookSchema::headings(ProductWorkbookSchema::IMAGES);
    }
}
