<?php

namespace Modules\Marketing\Repositories;

use App\Exceptions\MarvelBadRequestException;
use App\Traits\MediaManager;
use Exception;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Marketing\Models\Coupon;

// Parity port of Marvel\Database\Repositories\CouponRepository
// (legacy packages/marvel/src/Database/Repositories/CouponRepository.php, all lines).
// Plain class instead of the Prettus BaseRepository (ADR 0024). addCouponToCart has no legacy
// route (dead path, relies on the checkout orchestrator) and is not ported.
class CouponRepository
{
    use MediaManager;

    /**
     * @var array<int, string>
     */
    protected array $dataArray = [
        'name',
        'slug',
        'discount',
        'discount_type',
        'border_color',
        'borderless',
        'start_date',
        'end_date',
        'limiter',
        'status',
        'max_discount_amount',
        'is_public',
    ];

    /**
     * @return array<int, string>
     */
    public function getDataArray(): array
    {
        return $this->dataArray;
    }

    /**
     * @return Builder<Coupon>
     */
    public function modelQuery(): Builder
    {
        return Coupon::query();
    }

    public function findOrFail(int|string $id): Coupon
    {
        return Coupon::query()->findOrFail($id);
    }

    public function storeCoupon(Request $request): Coupon
    {
        try {
            DB::beginTransaction();
            /** @var Coupon $coupon */
            $coupon = Coupon::query()->create($request->only($this->dataArray));

            if ($request->hasFile('image-desktop')) {
                if (! $this->uploadSingleImage($request, 'image-desktop', $coupon, 'coupons-desktop', 'coupons')) {
                    throw new MarvelBadRequestException(COULD_NOT_CREATE_THE_RESOURCE);
                }
            }
            if ($request->hasFile('image-mobile')) {
                if (! $this->uploadSingleImage($request, 'image-mobile', $coupon, 'coupons-mobile', 'coupons')) {
                    throw new MarvelBadRequestException(COULD_NOT_CREATE_THE_RESOURCE);
                }
            }

            DB::commit();

            return $coupon;
        } catch (Exception $th) {
            DB::rollBack();
            report($th);
            throw new MarvelBadRequestException(COULD_NOT_CREATE_THE_RESOURCE);
        }
    }

    public function updateCoupon(int|string $id, Request $request): Coupon
    {
        try {
            DB::beginTransaction();
            $coupon = Coupon::query()->find($id);
            if (! $coupon) {
                throw new MarvelBadRequestException(COULD_NOT_UPDATE_THE_RESOURCE);
            }
            $data = $request->only($this->dataArray);

            $coupon->update($data);

            if ($request->hasFile('image-desktop')) {
                if (! $this->updateSingleImage($request, 'image-desktop', $coupon, 'coupons-desktop', 'coupons')) {
                    throw new MarvelBadRequestException(COULD_NOT_UPDATE_THE_RESOURCE);
                }
            }
            if ($request->hasFile('image-mobile')) {
                if (! $this->updateSingleImage($request, 'image-mobile', $coupon, 'coupons-mobile', 'coupons')) {
                    throw new MarvelBadRequestException(COULD_NOT_UPDATE_THE_RESOURCE);
                }
            }
            DB::commit();

            return $coupon;
        } catch (Exception $th) {
            DB::rollBack();
            report($th);
            throw new MarvelBadRequestException(COULD_NOT_UPDATE_THE_RESOURCE);
        }
    }
}
