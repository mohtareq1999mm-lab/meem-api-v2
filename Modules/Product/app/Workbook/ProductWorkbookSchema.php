<?php

namespace Modules\Product\Workbook;

use InvalidArgumentException;
use Modules\Product\Exports\Sheets\BrandsSheetExport;
use Modules\Product\Exports\Sheets\CategoriesSheetExport;
use Modules\Product\Exports\Sheets\ImagesSheetExport;
use Modules\Product\Exports\Sheets\ProductBarcodesSheetExport;
use Modules\Product\Exports\Sheets\ProductsSheetExport;
use Modules\Product\Exports\Sheets\ProductVariantsSheetExport;
use Modules\Product\Exports\Sheets\TagsSheetExport;
use Modules\Product\Imports\Sheets\ImagesSheetImport;
use Modules\Product\Imports\Sheets\ProductBarcodesSheetImport;
use Modules\Product\Imports\Sheets\ProductBrandsSheetImport;
use Modules\Product\Imports\Sheets\ProductCategoriesSheetImport;
use Modules\Product\Imports\Sheets\ProductsSheetImport;
use Modules\Product\Imports\Sheets\ProductVariantsSheetImport;
use Modules\Product\Imports\Sheets\TagsSheetImport;

// Parity port of Marvel\Workbook\ProductWorkbookSchema
// (legacy packages/marvel/src/Workbook/ProductWorkbookSchema.php lines 1-291).
//
// S25 (docs/specs/catalog/tickets/K6c-products-export.md): the legacy workbook
// carries nine sheets; the `flash_sales` and `sliders` sheets are dropped here
// because those modules are stripped in v2 (K6a S14 and S16), so their pivots do
// not exist. The remaining seven sheets keep the legacy titles, headings, key
// columns, chunk sizes and export-filter contract.
//
// The import half of the schema (importer classes, image helpers) lands with the
// products-import ticket (K6c2); only the export half is defined here.

/**
 * The product workbook contract: one definition per sheet.
 */
final class ProductWorkbookSchema
{
    public const PRODUCTS = 'products';

    public const PRODUCT_BARCODES = 'product_barcodes';

    public const PRODUCT_VARIANTS = 'product_variants';

    public const IMAGES = 'images';

    public const CATEGORIES = 'categories';

    public const BRANDS = 'brands';

    public const TAGS = 'tags';

    /**
     * @var array<string, array{
     *     title: string,
     *     importer: class-string,
     *     exporter: class-string,
     *     key_column: string,
     *     chunk_size: int,
     *     dispatch_chunk_size?: int,
     *     headings: array<int, string>,
     *     export_filters: array<int, string>
     * }>
     */
    private const SHEETS = [
        self::PRODUCTS => [
            'title' => 'products',
            'exporter' => ProductsSheetExport::class,
            'importer' => ProductsSheetImport::class,
            'key_column' => 'sku',
            'chunk_size' => 1000,
            'headings' => [
                'sku',
                'name_en',
                'name_ar',
                'description_en',
                'description_ar',
                'price',
                'product_type',
                'item_type',
                'quantity',
                'status',
                'in_stock',
                'has_discount',
                'discount_type',
                'discount_amount',
                'start_date',
                'end_date',
                'height',
                'width',
                'length',
                'weight',
                'tax_enabled',
                'tax_rate',
                'pieces',
                'has_flash_sale',
            ],
            'export_filters' => ['status', 'product_type', 'item_type', 'category_id', 'brand_id'],
        ],
        self::PRODUCT_BARCODES => [
            'title' => 'product_barcodes',
            'exporter' => ProductBarcodesSheetExport::class,
            'importer' => ProductBarcodesSheetImport::class,
            'key_column' => 'product_sku',
            'chunk_size' => 500,
            'headings' => ['product_sku', 'piece_barcode', 'carton_barcode', 'pieces_per_carton'],
            'export_filters' => ['status', 'product_type', 'item_type', 'category_id', 'brand_id'],
        ],
        self::PRODUCT_VARIANTS => [
            'title' => 'product_variants',
            'exporter' => ProductVariantsSheetExport::class,
            'importer' => ProductVariantsSheetImport::class,
            'key_column' => 'product_sku',
            'chunk_size' => 1000,
            'headings' => [
                'variant_sku',
                'product_sku',
                'price',
                'sale_price',
                'quantity',
                'in_stock',
                'height',
                'width',
                'length',
                'weight',
                'attributes',
            ],
            'export_filters' => ['status', 'product_type', 'item_type', 'category_id', 'brand_id'],
        ],
        self::CATEGORIES => [
            'title' => 'categories',
            'exporter' => CategoriesSheetExport::class,
            'importer' => ProductCategoriesSheetImport::class,
            'key_column' => 'product_sku',
            'chunk_size' => 500,
            'headings' => ['product_sku', 'category_slug'],
            'export_filters' => ['status', 'product_type', 'item_type', 'category_id', 'brand_id'],
        ],
        self::BRANDS => [
            'title' => 'brands',
            'exporter' => BrandsSheetExport::class,
            'importer' => ProductBrandsSheetImport::class,
            'key_column' => 'product_sku',
            'chunk_size' => 500,
            'headings' => ['product_sku', 'brand_slug'],
            'export_filters' => ['status', 'product_type', 'item_type', 'category_id', 'brand_id'],
        ],
        self::TAGS => [
            'title' => 'tags',
            'exporter' => TagsSheetExport::class,
            'importer' => TagsSheetImport::class,
            'key_column' => 'product_sku',
            'chunk_size' => 500,
            'headings' => ['product_sku', 'tag_slug'],
            'export_filters' => ['status', 'product_type', 'item_type', 'category_id', 'brand_id'],
        ],
        // Images last: the legacy import appends this sheet last.
        self::IMAGES => [
            'title' => 'images',
            'exporter' => ImagesSheetExport::class,
            'importer' => ImagesSheetImport::class,
            'key_column' => 'product_sku',
            'chunk_size' => 200,
            'dispatch_chunk_size' => 500,
            'headings' => ['product_sku', 'image'],
            'export_filters' => ['status', 'product_type', 'item_type', 'category_id', 'brand_id'],
        ],
    ];

    /**
     * @return array<int, string>
     */
    public static function keys(): array
    {
        return array_keys(self::SHEETS);
    }

    public static function title(string $sheet): string
    {
        return self::definition($sheet)['title'];
    }

    /**
     * The sheet importer classes, keyed by sheet. ProductsImport builds one
     * sheet importer per entry.
     *
     * @return array<string, class-string>
     */
    public static function importers(): array
    {
        $importers = [];

        foreach (self::SHEETS as $key => $definition) {
            $importers[$key] = $definition['importer'];
        }

        return $importers;
    }

    /**
     * The images sheet carries either a single image column or the legacy
     * pipe-separated gallery column.
     *
     * @return array{0: string, 1: string}
     */
    public static function imageColumns(): array
    {
        return ['image', 'images'];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<int, string>
     */
    public static function imageUrls(array $row): array
    {
        [$singleColumn, $pipeColumn] = self::imageColumns();

        if (! empty($row[$singleColumn])) {
            return [(string) $row[$singleColumn]];
        }

        if (empty($row[$pipeColumn])) {
            return [];
        }

        return array_values(array_filter(array_map(
            'trim',
            explode('|', (string) $row[$pipeColumn])
        )));
    }

    /**
     * @return array<string, class-string>
     */
    public static function exporters(): array
    {
        $exporters = [];

        foreach (self::SHEETS as $key => $definition) {
            $exporters[$key] = $definition['exporter'];
        }

        return $exporters;
    }

    public static function keyColumn(string $sheet): string
    {
        return self::definition($sheet)['key_column'];
    }

    public static function chunkSize(string $sheet): int
    {
        return self::definition($sheet)['chunk_size'];
    }

    /**
     * Rows per dispatched async job. Defaults to the Excel read chunk size.
     */
    public static function dispatchChunkSize(string $sheet): int
    {
        $definition = self::definition($sheet);

        return $definition['dispatch_chunk_size'] ?? $definition['chunk_size'];
    }

    /**
     * The full export/sample column contract for a sheet.
     *
     * @return array<int, string>
     */
    public static function headings(string $sheet): array
    {
        return self::definition($sheet)['headings'];
    }

    /**
     * The export filter contract for a sheet: which product filters the
     * sheet's exporter applies.
     *
     * @return array<int, string>
     */
    public static function exportFilters(string $sheet): array
    {
        return self::definition($sheet)['export_filters'];
    }

    /**
     * @return array{title: string, importer: class-string, exporter: class-string, key_column: string, chunk_size: int, dispatch_chunk_size?: int, headings: array<int, string>, export_filters: array<int, string>}
     */
    private static function definition(string $sheet): array
    {
        if (! isset(self::SHEETS[$sheet])) {
            throw new InvalidArgumentException("Unknown product workbook sheet '{$sheet}'.");
        }

        return self::SHEETS[$sheet];
    }
}
