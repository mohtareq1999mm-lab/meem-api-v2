<?php

namespace Modules\Product\Exports\Sheets;

use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithTitle;
use Modules\Product\Exports\ExportFilterApplier;
use Modules\Product\Models\Product;
use Modules\Product\Workbook\ProductWorkbookSchema;

// Parity port of Marvel\Exports\Sheets\ProductsSheetExport
// (legacy packages/marvel/src/Exports/Sheets/ProductsSheetExport.php lines 1-80).
// S25: the flash_sales and sliders eager-loads are dropped with those sheets.
class ProductsSheetExport implements FromQuery, WithHeadings, WithMapping, WithTitle
{
    /**
     * @param  array<string, mixed>  $filters
     */
    public function __construct(protected array $filters = []) {}

    public function title(): string
    {
        return ProductWorkbookSchema::title(ProductWorkbookSchema::PRODUCTS);
    }

    public function query(): Builder
    {
        $query = Product::query()
            ->with(['variations', 'categories', 'brands']);

        ExportFilterApplier::apply(
            $query,
            $this->filters,
            ProductWorkbookSchema::exportFilters(ProductWorkbookSchema::PRODUCTS),
            ExportFilterApplier::MODE_PRODUCT_COLUMNS
        );

        return $query->orderBy('id');
    }

    /**
     * @return array<int, string>
     */
    public function headings(): array
    {
        return ProductWorkbookSchema::headings(ProductWorkbookSchema::PRODUCTS);
    }

    /**
     * @param  Product  $product
     * @return array<string, mixed>
     */
    public function map($product): array
    {
        $translations = $product->getTranslations('name');
        $descTranslations = $product->getTranslations('description');

        return [
            'sku' => $product->sku,
            'name_en' => $translations['en'] ?? '',
            'name_ar' => $translations['ar'] ?? '',
            'description_en' => $descTranslations['en'] ?? '',
            'description_ar' => $descTranslations['ar'] ?? '',
            'price' => $product->price,
            'product_type' => $product->product_type,
            'item_type' => $product->item_type ?? 'PHYSICAL',
            'quantity' => $product->stock_quantity,
            'status' => (int) $product->status,
            'in_stock' => $product->in_stock ? '1' : '0',
            'has_discount' => $product->has_discount ? '1' : '0',
            'discount_type' => $product->discount_type,
            'discount_amount' => $product->discount_amount,
            'start_date' => $product->start_date,
            'end_date' => $product->end_date,
            'height' => $product->height,
            'width' => $product->width,
            'length' => $product->length,
            'weight' => $product->weight,
            'tax_enabled' => $product->tax_enabled ? '1' : '0',
            'tax_rate' => $product->tax_rate,
            'pieces' => $product->pieces ?? '',
            'has_flash_sale' => $product->has_flash_sale ? '1' : '0',
        ];
    }
}
