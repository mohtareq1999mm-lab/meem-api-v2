<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * B8g: shipments + order_tracking_events, the legacy FINAL shapes.
 *
 * Ported from legacy 2026_07_28_000004_create_shipments_table.php and every later shipment alter
 * (2026_09_22_191253, 2026_09_23_000005, 2026_10_08_000001, 2026_11_23_000001/4/5,
 * 2026_11_23_235951, 2026_11_24_000001), merged into one create exactly as B8c merged the orders alters;
 * and from 2026_09_20_194034_create_order_tracking_events_table.php plus 2026_11_24_000001/2.
 *
 * Deviation 1 (ticket doc): fulfillment_id / packing_task_id carry no foreign keys because the
 * fulfillments / packing_tasks tables are not ported.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shipments', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('order_id')->constrained('orders')->restrictOnDelete();
            $table->unsignedBigInteger('fulfillment_id')->nullable();
            $table->unsignedBigInteger('packing_task_id')->nullable();

            $table->string('tracking_number', 100)->nullable()->unique();
            $table->string('provider_shipment_id', 191)->nullable();
            $table->string('idempotency_key', 64)->nullable()->unique();
            $table->string('courier', 50)->nullable();
            $table->string('provider_code', 50)->nullable();
            $table->string('provider_mode', 20)->nullable();
            $table->string('mapping_version', 32)->nullable();
            $table->string('provider_service_level', 50)->nullable();
            $table->boolean('provider_override')->default(false);
            $table->timestamp('awb_created_at')->nullable();
            $table->string('external_booking_state', 32)->nullable();
            $table->string('external_booking_reference', 128)->nullable();
            $table->timestamp('external_booking_reconciled_at')->nullable();
            $table->text('external_booking_reconciliation_note')->nullable();
            $table->string('status', 30)->default('pending');

            $table->string('shipping_method', 30)->nullable();
            $table->decimal('shipping_cost', 10, 3)->default(0);
            $table->string('currency', 3)->default('EGP');

            $table->json('origin_address')->nullable();
            $table->json('destination_address')->nullable();

            $table->json('items')->nullable();
            $table->decimal('total_weight', 10, 3)->nullable();
            $table->string('weight_unit', 10)->default('kg');

            $table->timestamp('shipped_at')->nullable();
            $table->timestamp('estimated_delivery_at')->nullable();
            $table->timestamp('delivered_at')->nullable();

            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('cancel_source', 32)->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->text('cancel_reason')->nullable();

            $table->text('notes')->nullable();
            $table->json('metadata')->nullable();

            $table->timestamps();

            $table->index('order_id', 'idx_ship_order_id');
            $table->index('status', 'idx_ship_status');
            $table->index('tracking_number', 'idx_ship_tracking');
            $table->index('provider_code', 'idx_ship_provider_code');
            $table->index(['external_booking_state'], 'shipments_external_booking_state_idx');
            $table->unique(['external_booking_reference'], 'shipments_external_booking_reference_unique');
            $table->unique(
                ['provider_code', 'provider_mode', 'provider_shipment_id'],
                'uq_ship_provider_shipment_identity',
            );
        });

        // D8-1 backstop, verbatim from 2026_10_08_000001: MySQL-only VIRTUAL generated column so a second
        // ACTIVE shipment per fulfillment aborts loudly while terminal history rows stay unconstrained.
        if (Schema::getConnection()->getDriverName() === 'mysql') {
            DB::statement(
                'ALTER TABLE `shipments` ADD COLUMN `active_fulfillment_id` BIGINT UNSIGNED '.
                'GENERATED ALWAYS AS (CASE WHEN `fulfillment_id` IS NULL '.
                "OR `status` IN ('cancelled', 'delivered', 'returned') ".
                'THEN NULL ELSE `fulfillment_id` END) VIRTUAL'
            );
            DB::statement(
                'CREATE UNIQUE INDEX `shipments_active_fulfillment_unique` '.
                'ON `shipments` (`active_fulfillment_id`)'
            );
        }

        Schema::create('order_tracking_events', function (Blueprint $table): void {
            $table->id();

            $table->unsignedBigInteger('order_id')->index();
            $table->foreignId('shipment_id')->nullable()->constrained('shipments')->nullOnDelete();
            $table->string('event_type', 50)->index();
            $table->timestamp('event_timestamp')->index();

            $table->string('actor_type', 50)->nullable();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('actor_name', 100)->nullable();

            $table->string('old_status', 50)->nullable();
            $table->string('new_status', 50)->nullable()->index();

            $table->json('metadata')->nullable();

            $table->boolean('customer_visible')->default(true)->index();
            $table->string('customer_label_key', 100);
            $table->text('customer_description_key')->nullable();

            $table->text('admin_notes')->nullable();

            $table->string('source', 50)->default('system');
            $table->string('ip_address', 45)->nullable();

            $table->timestamps();

            $table->index(['order_id', 'event_timestamp']);
            $table->index(['order_id', 'customer_visible']);
            $table->index(['shipment_id', 'event_timestamp'], 'order_tracking_events_shipment_event_ts_idx');

            $table->foreign('order_id')->references('id')->on('orders')->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_tracking_events');

        if (Schema::getConnection()->getDriverName() === 'mysql') {
            DB::statement('DROP INDEX `shipments_active_fulfillment_unique` ON `shipments`');
            Schema::table('shipments', function (Blueprint $table): void {
                $table->dropColumn('active_fulfillment_id');
            });
        }

        Schema::dropIfExists('shipments');
    }
};
