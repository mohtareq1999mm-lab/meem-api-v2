<?php

namespace Modules\Marketing\Services;

use App\Services\General\ProductService;
use App\Traits\HasChannelFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Modules\Marketing\Models\FlashSale;
use Modules\Product\Models\Product;

// Parity port of App\Services\General\FlashSaleService
// (legacy app/Services/General/FlashSaleService.php, all lines).
class FlashSaleDataService
{
    use HasChannelFilter;

    public function __construct(private readonly ProductService $productService) {}

    /**
     * @return LengthAwarePaginator<int, FlashSale>
     */
    public function paginateFlashSales(Request $request): LengthAwarePaginator
    {
        $limit = $this->capLimit($request->get('limit', 10), 10);
        $startDate = $request->query('start_date');
        $endDate = $request->query('end_date');
        $flashSalesId = $request->query('flashSalesId');
        $order = $request->query('order', 'desc');
        if (! in_array($order, ['asc', 'desc'], true)) {
            $order = 'desc';
        }

        $query = FlashSale::query()->valid()
            ->when($startDate, function ($query) use ($startDate) {
                $query->where('created_at', '>=', $startDate);
            })
            ->when($endDate, function ($query) use ($endDate) {
                $query->where('created_at', '<=', $endDate);
            });

        if (! empty($flashSalesId)) {
            $ids = is_array($flashSalesId) ? $flashSalesId : explode(',', $flashSalesId);
            $ids = array_filter($ids, 'is_numeric');
            if (! empty($ids)) {
                $query->whereIn('id', $ids);
            }
        }

        return $query->orderBy('id', $order)->paginate($limit);
    }

    public function getFlashSaleBySlug(string $slug): ?FlashSale
    {
        $flashSale = FlashSale::valid()->search('slug', $slug, app()->getLocale())->first();
        if ($flashSale) {
            $flashSale->load(['products' => function ($q) {
                $q->active()->tap(fn ($qq) => $this->applyChannelHomeFilter($qq));
                $q->with(['media'])->withAvg($this->productService->approvedReviews(), 'rating');
            }]);
            $this->productService->enrichCollectionWithPricing($flashSale->products);
        }

        return $flashSale;
    }

    /**
     * @return Collection<int, Product>
     */
    public function getFlashSalesAndHereProductsByQtySet(Request $request): Collection
    {
        $qty = $this->capLimit($request->query('limit', 5), 5);
        $startDate = $request->query('start_date', '');
        $endDate = $request->query('end_date', '');

        $products = FlashSale::query()->valid()
            ->when($startDate, function ($query) use ($startDate) {
                $query->where('created_at', '>=', $startDate);
            })
            ->when($endDate, function ($query) use ($endDate) {
                $query->where('created_at', '<=', $endDate);
            })
            ->with([
                'products' => function ($query) use ($qty) {
                    $query->active()->tap(fn ($qq) => $this->applyChannelHomeFilter($qq));
                    $query->with([
                        'media',
                        'flash_sales' => fn ($q) => $q->valid(),
                    ])->withAvg($this->productService->approvedReviews(), 'rating')->limit($qty);
                },
            ])->get()
            ->pluck('products')
            ->flatten()
            ->unique('id')
            ->values();

        return $this->productService->enrichCollectionWithPricing(new Collection($products->all()));
    }

    /**
     * @return Collection<int, Product>
     */
    public function getFlashSaleProductsEndingThisWeek(Request $request): Collection
    {
        $limit = $this->capLimit($request->query('limit', 10), 10);
        $weekEnd = now()->endOfWeek();

        $query = $this->endingProductsQuery()
            ->whereExists(function ($query) use ($weekEnd) {
                $query->select(DB::raw(1))
                    ->from('flash_sale_products')
                    ->join('flash_sales', 'flash_sale_products.flash_sale_id', '=', 'flash_sales.id')
                    ->whereColumn('flash_sale_products.product_id', 'products.id')
                    ->whereNull('flash_sales.deleted_at')
                    ->where('flash_sales.status', true)
                    ->whereNotNull('flash_sales.end_date')
                    ->whereBetween('flash_sales.end_date', [today(), $weekEnd]);
            });

        return $this->finish($query, $limit);
    }

    /**
     * @return Collection<int, Product>
     */
    public function getFlashSaleProductsEndingToday(Request $request): Collection
    {
        $limit = $this->capLimit($request->query('limit', 10), 10);

        $query = $this->endingProductsQuery()
            ->whereExists(function ($query) {
                $query->select(DB::raw(1))
                    ->from('flash_sale_products')
                    ->join('flash_sales', 'flash_sale_products.flash_sale_id', '=', 'flash_sales.id')
                    ->whereColumn('flash_sale_products.product_id', 'products.id')
                    ->whereNull('flash_sales.deleted_at')
                    ->where('flash_sales.status', true)
                    ->whereNotNull('flash_sales.end_date')
                    ->whereDate('flash_sales.end_date', today());
            });

        return $this->finish($query, $limit);
    }

    /**
     * @return Builder<Product>
     */
    private function endingProductsQuery(): Builder
    {
        return Product::query()->active()
            ->with($this->endingRelations())
            ->withAvg($this->productService->approvedReviews(), 'rating')
            ->select([
                'id', 'name', 'slug', 'price', 'quantity',
                'product_type', 'stock_quantity', 'in_stock', 'is_fast_shipping_available',
                'has_discount', 'discount_type', 'discount_amount', 'discount_status',
                'start_date', 'end_date',
            ])
            ->whereNull('deleted_at')
            ->where('has_flash_sale', true);
    }

    /**
     * @return array<int|string, mixed>
     */
    private function endingRelations(): array
    {
        return [
            'categories' => fn ($q) => $q->active(),
            'variations',
            'brands' => fn ($q) => $q->active(),
            'media',
            'flash_sales' => fn ($q) => $q->valid(),
        ];
    }

    /**
     * @param  Builder<Product>  $query
     * @return Collection<int, Product>
     */
    private function finish(Builder $query, int $limit): Collection
    {
        $this->applyChannelHomeFilter($query);

        $products = $query
            ->orderByDesc('id')
            ->limit($limit)
            ->get();

        return $this->productService->enrichCollectionWithPricing($products)->values();
    }

    /**
     * Normalize a request limit to a safe positive value capped at 100.
     */
    private function capLimit(mixed $requested, int $default): int
    {
        $limit = (int) $requested;
        if ($limit <= 0) {
            return $default;
        }

        return min($limit, 100);
    }
}
