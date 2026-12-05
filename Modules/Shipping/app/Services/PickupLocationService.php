<?php

namespace Modules\Shipping\Services;

use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Modules\Shipping\Models\PickupLocation;

// Parity port of App\Services\General\PickupLocationService
// (legacy app/Services/General/PickupLocationService.php, all lines).
class PickupLocationService
{
    /**
     * @return LengthAwarePaginator<int, PickupLocation>
     */
    public function getPickupLocations(Request $request): LengthAwarePaginator
    {
        $limit = min(100, max(1, (int) $request->get('limit', 10)));
        $search = $request->query('search');
        $default = $request->query('default', false);

        $query = PickupLocation::active()->ordered();

        if ($search) {
            $query->where('store_name', 'like', "%{$search}%");
        }
        if ($default) {
            $query->where('is_default', true);
        }

        return $query->paginate($limit);
    }

    public function getPickupLocationById(int|string $id): PickupLocation
    {
        return PickupLocation::active()->findOrFail($id);
    }

    public function getDefaultPickupLocation(): ?PickupLocation
    {
        return PickupLocation::default()->active()->first();
    }
}
