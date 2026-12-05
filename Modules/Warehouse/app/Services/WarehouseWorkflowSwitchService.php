<?php

namespace Modules\Warehouse\Services;

use App\Models\Settings;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * Single runtime authority for the Warehouse Workflow ON/OFF switch (OFF = Orders-only mode).
 *
 * Tier 1 (deployment master): config('warehouse.workflow_enabled').
 * Tier 2 (admin runtime): Settings.options.warehouse.workflow_enabled (default true).
 * Fail-closed: unreadable stored state blocks creation of new fulfillments.
 */
// Parity port of App\Services\Warehouse\WarehouseWorkflowSwitchService (legacy, all lines).
class WarehouseWorkflowSwitchService
{
    public const CACHE_KEY = 'warehouse_workflow_switch';

    private const CACHE_TTL_SECONDS = 3600;

    public function isEnabled(): bool
    {
        if ($this->configEnabled() === false) {
            return false;
        }

        return $this->readStoredToggle() === true;
    }

    /**
     * Creation-boundary guard for NEW fulfillments.
     *
     * @throws RuntimeException when disabled by config, disabled by the admin toggle or unreadable.
     */
    public function assertNewFulfillmentAllowed(): void
    {
        if ($this->configEnabled() === false) {
            throw new RuntimeException(__('wms.workflow.switch_disabled'));
        }

        $stored = $this->readStoredToggle();

        if ($stored === null) {
            throw new RuntimeException(__('wms.workflow.switch_unreadable'));
        }

        if ($stored === false) {
            throw new RuntimeException(__('wms.workflow.switch_disabled'));
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function describe(): array
    {
        try {
            $stored = (bool) data_get($this->rememberedStoredState(), 'workflow_enabled', true);
        } catch (Throwable $e) {
            report($e);

            return [
                'config_enabled' => $this->configEnabled(),
                'stored_enabled' => null,
                'readable' => false,
                'effective_enabled' => false,
                'config_key' => 'warehouse.workflow_enabled',
                'env_key' => 'WAREHOUSE_WORKFLOW_ENABLED',
                'option_path' => 'settings.options.warehouse.workflow_enabled',
            ];
        }

        $configEnabled = $this->configEnabled();

        return [
            'config_enabled' => $configEnabled,
            'stored_enabled' => $stored,
            'readable' => true,
            'effective_enabled' => $configEnabled && $stored,
            'config_key' => 'warehouse.workflow_enabled',
            'env_key' => 'WAREHOUSE_WORKFLOW_ENABLED',
            'option_path' => 'settings.options.warehouse.workflow_enabled',
        ];
    }

    /**
     * Persist the admin toggle inside Settings.options.warehouse and drop this switch's cache.
     *
     * @param  array<string, mixed>  $validated
     * @return array{old_workflow_enabled: bool|null, workflow_enabled: bool}
     */
    public function update(array $validated): array
    {
        $enabled = (bool) $validated['workflow_enabled'];

        $old = DB::transaction(function () use ($enabled): ?bool {
            $settings = Settings::query()->lockForUpdate()->firstOrFail();
            $options = $settings->options ?? [];
            $warehouseGroup = (array) data_get($options, 'warehouse', []);

            $old = array_key_exists('workflow_enabled', $warehouseGroup)
                ? (bool) $warehouseGroup['workflow_enabled']
                : null;

            $warehouseGroup['workflow_enabled'] = $enabled;
            $options['warehouse'] = $warehouseGroup;

            $settings->update(['options' => $options]);

            return $old;
        });

        Cache::forget(self::CACHE_KEY);

        return ['old_workflow_enabled' => $old, 'workflow_enabled' => $enabled];
    }

    private function configEnabled(): bool
    {
        return (bool) config('warehouse.workflow_enabled', true);
    }

    private function readStoredToggle(): ?bool
    {
        try {
            return (bool) data_get($this->rememberedStoredState(), 'workflow_enabled', true);
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    /**
     * Raw persistence seam. Protected so tests can force an infrastructure read failure.
     *
     * @return array<string, mixed>
     */
    protected function fetchStoredState(): array
    {
        $options = Settings::query()->first()?->options ?? [];

        return (array) data_get($options, 'warehouse', []);
    }

    /**
     * @return array<string, mixed>
     */
    private function rememberedStoredState(): array
    {
        return Cache::remember(
            self::CACHE_KEY,
            self::CACHE_TTL_SECONDS,
            function (): array {
                return $this->fetchStoredState();
            }
        );
    }
}
