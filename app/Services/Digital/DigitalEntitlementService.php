<?php

namespace App\Services\Digital;

use App\Audit\ActivityAuditService;
use App\Audit\ActivitySnapshot;
use App\Models\DigitalEntitlement;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Users\Models\User;

// Parity port of legacy app/Services/Digital/DigitalEntitlementService.php (lines 1-115).
// Deviation S40 (docs/specs/catalog/tickets/K6e-digital-entitlements.md): the orderItem.product eager
// load is dropped with the orders module; the row, its counters and the user stay.

/**
 * Admin-side entitlement management (Workstream 6).
 *
 * Business rules live here; the module controller stays CRUD. Revocation
 * reuses the fulfillment service so the download status gate keeps a single
 * revocation authority.
 *
 * Download-limit sentinel: 0 = UNLIMITED. The customer download gate treats
 * limit>0 as a hard cap and limit=0 as unbounded. Any positive value is a
 * normal cap.
 */
class DigitalEntitlementService
{
    public const UNLIMITED = 0;

    public function paginate(array $filters, int $perPage = 25): LengthAwarePaginator
    {
        return DigitalEntitlement::query()
            ->with('user')
            ->when($filters['uuid'] ?? null, fn ($q, $v) => $q->where('uuid', $v))
            ->when($filters['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($filters['order_id'] ?? null, fn ($q, $v) => $q->where('order_id', (int) $v))
            ->when($filters['user_id'] ?? null, fn ($q, $v) => $q->where('user_id', (int) $v))
            ->when(($filters['search'] ?? null) !== null && $filters['search'] !== '',
                fn ($q, $v) => $q->where('uuid', 'like', "%{$v}%"))
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    /**
     * Override the download cap. `null` sentinel input maps to UNLIMITED(0);
     * the previous value is returned for audit properties.
     */
    public function setDownloadLimit(DigitalEntitlement $entitlement, ?int $limit, ?User $actor): array
    {
        $previous = (int) $entitlement->download_limit;
        $new = $limit === null ? self::UNLIMITED : max(0, $limit);

        $entitlement->forceFill(['download_limit' => $new])->save();

        $this->log($entitlement, $actor, 'digital.entitlement.limit_changed', [
            'previous' => $previous,
            'new' => $new,
            'unlimited' => $new === self::UNLIMITED,
        ]);

        return ['previous' => $previous, 'new' => $new];
    }

    /** Revoke — delegates to the single fulfillment authority (D7-consistent). */
    public function revoke(DigitalEntitlement $entitlement, ?User $actor): void
    {
        if ($entitlement->status === DigitalEntitlement::STATUS_REVOKED) {
            return; // idempotent
        }

        app(DigitalFulfillmentService::class)->revoke($entitlement);

        $this->log($entitlement, $actor, 'digital.entitlement.revoked', [
            'revoked_at' => optional($entitlement->refresh()->revoked_at)->toIso8601String(),
        ]);
    }

    /**
     * Restore a REVOKED entitlement to DELIVERED. Terminal-state transition
     * only (pending/delivered are not restorable); every restore is
     * activity-logged for oversight because it re-opens paid access.
     */
    public function restore(DigitalEntitlement $entitlement, ?User $actor): void
    {
        if ($entitlement->status !== DigitalEntitlement::STATUS_REVOKED) {
            return; // idempotent no-op for non-revoked states
        }

        $entitlement->forceFill([
            'status' => DigitalEntitlement::STATUS_DELIVERED,
            'revoked_at' => null,
        ])->save();

        $this->log($entitlement, $actor, 'digital.entitlement.restored', [
            'restored_to' => DigitalEntitlement::STATUS_DELIVERED,
        ]);
    }

    private function log(DigitalEntitlement $entitlement, ?User $actor, string $event, array $properties): void
    {
        // Canonical audit API: a self-contained snapshot dispatched to the
        // configured medium queue (see ActivityAuditService::dispatch).
        // Legacy quirk kept: the event name is dotted, so __("activity.{$event}") resolves to the raw
        // key rather than the digital_entitlement_* translation. Parity, not an improvement.
        ActivityAuditService::dispatch(new ActivitySnapshot(
            logName: 'digital-entitlements',
            event: $event,
            description: __("activity.{$event}"),
            subjectType: DigitalEntitlement::class,
            subjectId: $entitlement->id,
            causerType: $actor ? $actor::class : null,
            causerId: $actor?->getAuthIdentifier(),
            context: $properties,
        ));
    }
}
