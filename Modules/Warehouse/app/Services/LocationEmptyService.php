<?php

namespace Modules\Warehouse\Services;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Modules\Warehouse\Models\Location;
use Modules\Warehouse\Models\ProductLocation;

/**
 * Domain authority for emptying a Location of its placement hints.
 *
 * ProductLocation rows are non-authoritative hints: emptying deletes hint rows only and never writes
 * product stock. All-or-nothing: any physical stock, open picking task, unpicked fulfillment
 * commitment, active return or picking history refuses the whole operation.
 */
// Parity port of App\Services\Fulfillment\LocationEmptyService (all lines).
// The picking_tasks, fulfillment_items and return_items tables arrive with the fulfillment and returns
// tickets; until then each guard is skipped when its table does not exist (see B9b doc deviation 2).
class LocationEmptyService
{
    public const OPEN_TASK_STATUSES = ['pending', 'assigned', 'picking'];

    public const ACTIVE_FULFILLMENT_STATUSES = ['pending', 'picking'];

    /**
     * @return array{location_id:int,warehouse_id:int,removed:int,removed_ids:array<int>,remaining:int}
     *
     * @throws QueryException on a database failure.
     * @throws InvalidArgumentException with a translated wms.location.* message when unsafe.
     */
    public function empty(Location $location): array
    {
        return DB::transaction(function () use ($location) {
            $locked = Location::whereKey($location->id)->lockForUpdate()->firstOrFail();

            $placements = ProductLocation::where('location_id', $locked->id)
                ->lockForUpdate()
                ->orderBy('id')
                ->get();

            if ($placements->isEmpty()) {
                return [
                    'location_id' => (int) $locked->id,
                    'warehouse_id' => (int) $locked->warehouse_id,
                    'removed' => 0,
                    'removed_ids' => [],
                    'remaining' => 0,
                ];
            }

            $ids = $placements->pluck('id')->map(fn ($v) => (int) $v)->all();

            $withStock = $placements->first(
                fn (ProductLocation $p) => (float) $p->quantity > 0 || (float) $p->allocated_hint > 0
            );
            if ($withStock !== null) {
                throw new InvalidArgumentException(
                    __('wms.location.empty_stock', ['location' => $locked->id])
                );
            }

            if (Schema::hasTable('picking_tasks')) {
                $openTask = DB::table('picking_tasks')
                    ->whereIn('product_location_id', $ids)
                    ->whereIn('status', self::OPEN_TASK_STATUSES)
                    ->lockForUpdate()
                    ->first();
                if ($openTask !== null) {
                    throw new InvalidArgumentException(__('wms.location.empty_tasks', ['id' => $locked->id]));
                }
            }

            if (Schema::hasTable('fulfillment_items') && Schema::hasTable('fulfillments')) {
                $commitment = DB::table('fulfillment_items')
                    ->whereIn('product_location_id', $ids)
                    ->whereColumn('quantity_picked', '<', 'quantity')
                    ->whereIn('fulfillment_id', DB::table('fulfillments')->whereIn('status', self::ACTIVE_FULFILLMENT_STATUSES)->select('id'))
                    ->lockForUpdate()
                    ->first();
                if ($commitment !== null) {
                    throw new InvalidArgumentException(__('wms.location.empty_commitment', ['id' => $locked->id]));
                }
            }

            if (Schema::hasTable('return_items')) {
                $activeReturn = DB::table('return_items')
                    ->whereIn('product_location_id', $ids)
                    ->whereNull('restocked_at')
                    ->lockForUpdate()
                    ->first();
                if ($activeReturn !== null) {
                    throw new InvalidArgumentException(__('wms.location.empty_return', ['id' => $locked->id]));
                }
            }

            if (Schema::hasTable('picking_tasks')) {
                $history = DB::table('picking_tasks')
                    ->whereIn('product_location_id', $ids)
                    ->lockForUpdate()
                    ->first();
                if ($history !== null) {
                    throw new InvalidArgumentException(__('wms.location.empty_history'));
                }
            }

            ProductLocation::whereIn('id', $ids)->delete();

            $remaining = ProductLocation::where('location_id', $locked->id)->count();

            return [
                'location_id' => (int) $locked->id,
                'warehouse_id' => (int) $locked->warehouse_id,
                'removed' => count($ids),
                'removed_ids' => array_values($ids),
                'remaining' => (int) $remaining,
            ];
        });
    }
}
