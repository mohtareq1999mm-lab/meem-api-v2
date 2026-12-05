<?php

namespace Modules\Warehouse\Http\Controllers;

use App\Enums\Permission;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Modules\Warehouse\Http\Requests\CheckLocationOccupancyRequest;
use Modules\Warehouse\Http\Requests\CreateLocationRequest;
use Modules\Warehouse\Http\Requests\UpdateLocationRequest;
use Modules\Warehouse\Http\Resources\LocationResource;
use Modules\Warehouse\Models\Location;
use Modules\Warehouse\Models\Warehouse;
use Modules\Warehouse\Services\LocationEmptyService;
use Modules\Warehouse\Services\LocationOccupancyService;
use Modules\Warehouse\Services\WarehouseAccess;
use RuntimeException;

/**
 * P9-2: location HTTP adapter. CRUD-only, no domain service beyond the model-level
 * D-LOC-MOVE immutability guard. warehouse_id is never updatable; status moves via activate/deactivate.
 */
// Parity port of the legacy LocationController (app/Http/Controllers/Api/Admin/Wms/LocationController.php, all lines).
class LocationController extends WmsAdminController
{
    public function __construct(
        private WarehouseAccess $access,
        private LocationEmptyService $emptyService,
    ) {
        $this->middleware('permission:'.Permission::LOCATIONS_INDEX, ['only' => ['index']]);
        $this->middleware('permission:'.Permission::LOCATIONS_SHOW, ['only' => ['show']]);
        $this->middleware('permission:'.Permission::LOCATIONS_CHECK_OCCUPANCY, ['only' => ['checkOccupancy']]);
        $this->middleware('permission:'.Permission::LOCATIONS_CREATE, ['only' => ['store']]);
        $this->middleware('permission:'.Permission::LOCATIONS_UPDATE, ['only' => ['update']]);
        $this->middleware('permission:'.Permission::LOCATIONS_ACTIVATE, ['only' => ['activate']]);
        $this->middleware('permission:'.Permission::LOCATIONS_DEACTIVATE, ['only' => ['deactivate']]);
        $this->middleware('permission:'.Permission::LOCATIONS_DELETE, ['only' => ['destroy']]);
        $this->middleware('permission:'.Permission::LOCATIONS_EMPTY_PRODUCTS, ['only' => ['emptyProducts']]);
    }

    /**
     * GET /api/v1/admin/locations
     */
    public function index(Request $request): JsonResponse
    {
        $query = Location::query()->orderBy('id');
        $filter = (int) $request->get('warehouse_id', 0) ?: null;

        if (auth()->user()->can('manage-warehouse')) {
            if ($filter !== null) {
                $query->where('warehouse_id', $filter);
            }
        } else {
            $home = $this->access->warehouseIdFor(auth()->user());
            if ($home === null) {
                throw new AuthorizationException('Forbidden warehouse operation.');
            }
            if ($filter !== null) {
                $this->authorizeWarehouseScope($filter, 'view-location', true);
                $query->where('warehouse_id', $filter);
            } else {
                $query->where('warehouse_id', $home);
            }
        }

        if ($request->filled('barcode')) {
            $query->where('barcode', $request->get('barcode'));
        }

        if ($request->filled('code')) {
            $query->where('code', $request->get('code'));
        }

        if ($request->filled('type')) {
            $query->where('type', $request->get('type'));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->get('status'));
        }

        if ($request->filled('search')) {
            $search = addcslashes((string) $request->get('search'), '%_\\');
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%")
                    ->orWhere('barcode', 'like', "%{$search}%");
            });
        }

        $perPage = min((int) $request->get('limit', 15), 100);

        return $this->apiResponse(
            __('wms.location.fetched_many'),
            200,
            true,
            LocationResource::collection($query->paginate($perPage))
        );
    }

    /**
     * GET /api/v1/admin/locations/{id}
     */
    public function show(int $id): JsonResponse
    {
        $location = Location::whereKey($id)->firstOrFail();
        $this->authorizeWarehouseScope($location->warehouse_id, 'view-location', true);

        return $this->apiResponse(
            __('wms.location.fetched_one'),
            200,
            true,
            LocationResource::make($location->loadMissing('productLocations.product'))
        );
    }

    /**
     * POST /api/v1/admin/locations
     */
    public function store(CreateLocationRequest $request): JsonResponse
    {
        $data = $request->validated();
        $this->authorizeWarehouseScope((int) $data['warehouse_id'], 'manage-location');

        Warehouse::whereKey($data['warehouse_id'])->firstOrFail();

        if ((int) ($data['parent_id'] ?? 0) > 0) {
            $parent = Location::whereKey($data['parent_id'])->firstOrFail();
            if ((int) $parent->warehouse_id !== (int) $data['warehouse_id']) {
                $this->unprocessable(__('wms.location.parent_warehouse'));
            }
        }

        $location = Location::create($data);

        return $this->apiResponse(
            __('wms.location.created'),
            201,
            true,
            LocationResource::make($location)
        );
    }

    /**
     * PUT /api/v1/admin/locations/{id} (non-warehouse fields only).
     */
    public function update(UpdateLocationRequest $request, int $id): JsonResponse
    {
        $location = Location::whereKey($id)->firstOrFail();
        $this->authorizeWarehouseScope($location->warehouse_id, 'manage-location');

        $data = $request->validated();

        if ((int) ($data['parent_id'] ?? 0) > 0) {
            $parent = Location::whereKey($data['parent_id'])->firstOrFail();
            if ((int) $parent->warehouse_id !== (int) $location->warehouse_id) {
                $this->unprocessable(__('wms.location.parent_warehouse'));
            }
        }

        $location->update($data);

        return $this->apiResponse(
            __('wms.location.updated'),
            200,
            true,
            LocationResource::make($location->fresh() ?? $location)
        );
    }

    /**
     * POST /api/v1/admin/locations/{id}/activate
     */
    public function activate(int $id): JsonResponse
    {
        $location = Location::whereKey($id)->firstOrFail();
        $this->authorizeWarehouseScope($location->warehouse_id, 'manage-location');

        $location->update(['status' => Location::STATUS_ACTIVE]);

        return $this->apiResponse(
            __('wms.location.activated'),
            200,
            true,
            LocationResource::make($location->fresh() ?? $location)
        );
    }

    /**
     * POST /api/v1/admin/locations/{id}/deactivate
     */
    public function deactivate(int $id): JsonResponse
    {
        $location = Location::whereKey($id)->firstOrFail();
        $this->authorizeWarehouseScope($location->warehouse_id, 'manage-location');

        $location->update(['status' => Location::STATUS_INACTIVE]);

        return $this->apiResponse(
            __('wms.location.deactivated'),
            200,
            true,
            LocationResource::make($location->fresh() ?? $location)
        );
    }

    /**
     * DELETE /api/v1/admin/locations/{id}
     *
     * Guards: child locations, physical stock, open picking tasks, picking history (any status).
     * The picking guards apply once the picking_tasks table exists (see B9b doc deviation 2).
     */
    public function destroy(int $id): JsonResponse
    {
        $location = Location::whereKey($id)->firstOrFail();
        $this->authorizeWarehouseScope($location->warehouse_id, 'manage-location');

        if ($location->children()->exists()) {
            return $this->apiResponse(__('wms.location.delete_children'), 422, false);
        }

        $hasStock = $location->productLocations()
            ->where(function ($q) {
                $q->where('quantity', '>', 0)
                    ->orWhere('allocated_hint', '>', 0);
            })
            ->exists();

        if ($hasStock) {
            return $this->apiResponse(__('wms.location.delete_stock'), 422, false);
        }

        $placementIds = $location->productLocations()->pluck('id');
        $hasTasksTable = Schema::hasTable('picking_tasks');

        $hasActiveTasks = $hasTasksTable && $placementIds->isNotEmpty() && DB::table('picking_tasks')
            ->whereIn('product_location_id', $placementIds)
            ->whereIn('status', ['pending', 'assigned', 'picking'])
            ->exists();

        if ($hasActiveTasks) {
            return $this->apiResponse(__('wms.location.delete_tasks'), 422, false);
        }

        $hasHistory = $hasTasksTable && $placementIds->isNotEmpty() && DB::table('picking_tasks')
            ->whereIn('product_location_id', $placementIds)
            ->exists();

        if ($hasHistory) {
            return $this->apiResponse(__('wms.location.delete_history'), 422, false);
        }

        try {
            DB::transaction(function () use ($location, $hasTasksTable) {
                $lockedIds = $location->productLocations()->lockForUpdate()->pluck('id');
                $raced = $hasTasksTable && $lockedIds->isNotEmpty() && DB::table('picking_tasks')
                    ->whereIn('product_location_id', $lockedIds)
                    ->lockForUpdate()
                    ->first() !== null;
                if ($raced) {
                    throw new RuntimeException(__('wms.location.delete_history'));
                }
                $location->productLocations()->delete();
                $location->delete();
            });
        } catch (RuntimeException $e) {
            return $this->apiResponse($e->getMessage(), 422, false);
        } catch (QueryException $e) {
            if (($e->errorInfo[1] ?? null) === 1451) {
                return $this->apiResponse(__('wms.location.delete_history'), 422, false);
            }
            throw $e;
        }

        return $this->apiResponse(__('message.MESSAGE.WMS_LOCATION_DELETED'), 200, true);
    }

    /**
     * DELETE /api/v1/admin/locations/{location}/products
     */
    public function emptyProducts(int $location): JsonResponse
    {
        $loc = Location::whereKey($location)->firstOrFail();
        $this->authorizeWarehouseScope($loc->warehouse_id, 'manage-location');

        try {
            $result = $this->emptyService->empty($loc);
        } catch (InvalidArgumentException $e) {
            return $this->apiResponse($e->getMessage(), 422, false);
        } catch (QueryException $e) {
            if (($e->errorInfo[1] ?? null) === 1451) {
                return $this->apiResponse(__('wms.location.empty_history'), 422, false);
            }
            throw $e;
        }

        $message = $result['removed'] > 0
            ? __('wms.location.emptied')
            : __('wms.location.already_empty');

        return $this->apiResponse(
            $message,
            200,
            true,
            [
                'location_id' => $result['location_id'],
                'warehouse_id' => $result['warehouse_id'],
                'removed' => $result['removed'],
                'removed_ids' => array_values($result['removed_ids']),
                'remaining' => $result['remaining'],
            ]
        );
    }

    /**
     * POST /api/v1/admin/locations/check-occupancy
     */
    public function checkOccupancy(
        CheckLocationOccupancyRequest $request,
        LocationOccupancyService $occupancyService
    ): JsonResponse {
        $warehouseId = $request->input('warehouse_id');
        if ($warehouseId !== null) {
            $this->authorizeWarehouseScope((int) $warehouseId, 'view-location', true);
        }

        $result = $occupancyService->checkOccupancy(
            $request->locationIds(),
            $warehouseId !== null ? (int) $warehouseId : null,
            auth()->user()
        );

        return $this->apiResponse(
            __('wms.location.occupancy_checked'),
            200,
            true,
            $result
        );
    }
}
