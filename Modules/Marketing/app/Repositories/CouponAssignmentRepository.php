<?php

namespace Modules\Marketing\Repositories;

use App\Exceptions\MarvelBadRequestException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Modules\Marketing\Events\CouponAssigned;
use Modules\Marketing\Models\Coupon;
use Modules\Marketing\Models\CouponAssignment;
use Modules\Marketing\Services\Coupon\Discovery\CouponDiscoveryCache;

// Parity port of Marvel\Database\Repositories\CouponAssignmentRepository
// (legacy packages/marvel/src/Database/Repositories/CouponAssignmentRepository.php, all lines).
// Plain class instead of the Prettus BaseRepository (ADR 0024).
class CouponAssignmentRepository
{
    /**
     * @return LengthAwarePaginator<int, CouponAssignment>
     */
    public function listByCoupon(int $couponId, int $perPage = 15): LengthAwarePaginator
    {
        return CouponAssignment::where('coupon_id', $couponId)
            ->with('user')
            ->orderBy('assigned_at', 'desc')
            ->paginate($perPage);
    }

    public function findAssignment(int $couponId, int $assignmentId): CouponAssignment
    {
        $assignment = CouponAssignment::where('coupon_id', $couponId)
            ->where('id', $assignmentId)
            ->with('user')
            ->first();

        if (! $assignment) {
            throw new ModelNotFoundException('Assignment not found for this coupon.');
        }

        return $assignment;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function assignCoupon(int $couponId, array $data): CouponAssignment
    {
        Coupon::findOrFail($couponId);

        $exists = CouponAssignment::where('coupon_id', $couponId)
            ->where('user_id', $data['user_id'])
            ->exists();

        if ($exists) {
            throw new MarvelBadRequestException('COUPON_ALREADY_ASSIGNED_TO_USER');
        }

        // Concurrent inserts can both pass exists(); unique(coupon_id,user_id) is the arbiter
        // and its violation maps to a controlled 409 (legacy F-08/N-03).
        try {
            $assignment = DB::transaction(function () use ($couponId, $data) {
                $assignment = CouponAssignment::create([
                    'coupon_id' => $couponId,
                    'user_id' => $data['user_id'],
                    'max_uses' => $data['max_uses'],
                    'expires_at' => $data['expires_at'] ?? null,
                ]);

                return $assignment->fresh() ?? $assignment;
            });
        } catch (QueryException $e) {
            if ($this->isUniqueViolation($e)) {
                throw new MarvelBadRequestException('COUPON_ALREADY_ASSIGNED_TO_USER');
            }
            throw $e;
        }

        event(new CouponAssigned($assignment));

        CouponDiscoveryCache::invalidate();

        return $assignment;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateAssignment(int $couponId, int $assignmentId, array $data): CouponAssignment
    {
        $assignment = $this->findAssignment($couponId, $assignmentId);

        if (isset($data['max_uses']) && (int) $data['max_uses'] < $assignment->used) {
            throw new MarvelBadRequestException('MAX_USES_BELOW_USED_COUNT');
        }

        $allowed = [];

        if (array_key_exists('max_uses', $data)) {
            $allowed['max_uses'] = (int) $data['max_uses'];
        }

        if (array_key_exists('expires_at', $data)) {
            $allowed['expires_at'] = $data['expires_at'];
        }

        if (! empty($allowed)) {
            $assignment->update($allowed);
            CouponDiscoveryCache::invalidate();
        }

        return $assignment->fresh()->load('user');
    }

    public function removeAssignment(int $couponId, int $assignmentId): void
    {
        DB::transaction(function () use ($couponId, $assignmentId) {
            $assignment = CouponAssignment::where('coupon_id', $couponId)
                ->where('id', $assignmentId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($assignment->used > 0) {
                throw new MarvelBadRequestException('CANNOT_DELETE_ASSIGNMENT_WITH_USAGE');
            }

            $assignment->delete();

            CouponDiscoveryCache::invalidate();
        });
    }

    private function isUniqueViolation(QueryException $e): bool
    {
        $sqlState = $e->getCode();
        $message = strtolower($e->getMessage());

        return $sqlState === '23000'
            || str_contains($message, 'unique')
            || str_contains($message, 'duplicate')
            || str_contains($message, 'unique constraint');
    }
}
