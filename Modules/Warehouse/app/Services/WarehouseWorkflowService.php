<?php

namespace Modules\Warehouse\Services;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Modules\Warehouse\Models\WarehouseWorkflowVersion;
use RuntimeException;

/**
 * Warehouse Workflow configuration authority (Q-02 global, Q-03 validated skipping,
 * Q-04 version pinning, Q-05 shipping gate, Q-07 mandatory Order Received, Q-01 QC excluded).
 */
// Parity port of App\Services\Warehouse\WarehouseWorkflowService (legacy, all lines).
// The three fulfillment methods take any object with the pinned-version attribute: the Fulfillment model arrives
// with the fulfillment ticket (see B9b-workflow doc deviation 1).
class WarehouseWorkflowService
{
    /**
     * Safe legacy defaults when nothing is published yet.
     *
     * @return array<string, bool>
     */
    public function defaults(): array
    {
        return [
            'picking_enabled' => true,
            'packing_enabled' => true,
            'shipping_enabled' => true,
            'order_received_enabled' => true,
        ];
    }

    public function current(): ?WarehouseWorkflowVersion
    {
        if (Schema::hasTable('warehouse_workflow_versions') === false) {
            return null;
        }

        return WarehouseWorkflowVersion::current();
    }

    /**
     * @return array<string, mixed>
     */
    public function currentOrDefaults(): array
    {
        $current = $this->current();

        if ($current === null) {
            return $this->defaults() + ['version_id' => null, 'legacy' => true];
        }

        return [
            'picking_enabled' => (bool) $current->picking_enabled,
            'packing_enabled' => (bool) $current->packing_enabled,
            'shipping_enabled' => (bool) $current->shipping_enabled,
            'order_received_enabled' => (bool) $current->order_received_enabled,
            'version_id' => (int) $current->id,
            'legacy' => false,
        ];
    }

    /**
     * @return LengthAwarePaginator<int, WarehouseWorkflowVersion>
     */
    public function history(int $perPage = 15): LengthAwarePaginator
    {
        return WarehouseWorkflowVersion::query()
            ->orderByDesc('id')
            ->paginate(max(1, min($perPage, 100)));
    }

    /**
     * Publish a new immutable version. Append-only, so concurrent admins never lose updates.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws RuntimeException on an unsupported combination (mapped to 422 in the controller).
     */
    public function publish(array $data, mixed $actorId = null): WarehouseWorkflowVersion
    {
        if (array_key_exists('quality_check_enabled', $data)) {
            throw new RuntimeException(__('wms.workflow.quality_check_not_supported'));
        }

        $picking = array_key_exists('picking_enabled', $data) ? (bool) $data['picking_enabled'] : true;
        $packing = array_key_exists('packing_enabled', $data) ? (bool) $data['packing_enabled'] : true;
        $shipping = array_key_exists('shipping_enabled', $data) ? (bool) $data['shipping_enabled'] : true;
        $orderReceived = array_key_exists('order_received_enabled', $data) ? (bool) $data['order_received_enabled'] : true;

        // Q-07: Order Received is mandatory.
        if ($orderReceived === false) {
            throw new RuntimeException(__('wms.workflow.order_received_mandatory'));
        }

        // Q-03: pending goes to picking or cancelled only, so picking has no safe skip.
        if ($picking === false) {
            throw new RuntimeException(__('wms.workflow.picking_cannot_be_disabled'));
        }

        // packing to ready_to_ship is mandatory.
        if ($packing === false) {
            throw new RuntimeException(__('wms.workflow.packing_cannot_be_disabled'));
        }

        // shipping=false IS allowed: it blocks new shipments without fabricating completion.

        return DB::transaction(function () use ($picking, $packing, $shipping, $actorId, $data) {
            $version = WarehouseWorkflowVersion::create([
                'picking_enabled' => $picking,
                'packing_enabled' => $packing,
                'shipping_enabled' => $shipping,
                'order_received_enabled' => true,
                'created_by' => $actorId,
                'published_at' => now(),
                'notes' => $data['notes'] ?? null,
            ]);

            Log::info('Warehouse workflow published', [
                'version_id' => $version->id,
                'picking_enabled' => $picking,
                'packing_enabled' => $packing,
                'shipping_enabled' => $shipping,
                'actor_id' => $actorId,
            ]);

            return $version->fresh() ?? $version;
        });
    }

    /**
     * Q-04: version pinned at fulfillment creation. NULL = legacy (no version published yet).
     */
    public function resolvePinnedVersionId(): ?int
    {
        return $this->current()?->id;
    }

    public function versionForFulfillment(object $fulfillment): ?WarehouseWorkflowVersion
    {
        if (Schema::hasColumn('fulfillments', 'warehouse_workflow_version_id') === false) {
            return null;
        }

        $id = data_get($fulfillment, 'warehouse_workflow_version_id');
        if ($id === null) {
            return null;
        }

        return WarehouseWorkflowVersion::query()->find($id);
    }

    public function isShippingEnabledForFulfillment(object $fulfillment): bool
    {
        $version = $this->versionForFulfillment($fulfillment);

        if ($version === null) {
            // Pinned but missing is data corruption: fail closed.
            $pinned = data_get($fulfillment, 'warehouse_workflow_version_id');
            if ($pinned !== null) {
                throw new RuntimeException(
                    __('wms.workflow.invalid_version', ['id' => $pinned])
                );
            }

            return true;
        }

        return (bool) $version->shipping_enabled;
    }

    /**
     * Q-05 gate, called inside shipment transactions after locking the fulfillment.
     *
     * @throws RuntimeException when shipping is disabled for the pinned version.
     */
    public function assertShipmentAllowedFor(object $fulfillment): void
    {
        if ($this->isShippingEnabledForFulfillment($fulfillment) === false) {
            Log::warning('Shipment creation blocked: shipping disabled by workflow', [
                'fulfillment_id' => data_get($fulfillment, 'id'),
                'workflow_version_id' => data_get($fulfillment, 'warehouse_workflow_version_id'),
            ]);

            throw new RuntimeException(__('wms.workflow.shipping_disabled'));
        }
    }
}
