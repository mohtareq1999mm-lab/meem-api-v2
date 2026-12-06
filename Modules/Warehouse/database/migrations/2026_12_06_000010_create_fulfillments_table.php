<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Parity port of legacy 2026_09_22_130803_create_fulfillments_table plus every later fulfillment-only
// alteration folded into the fresh v2 create: 2026_09_23_000001 (idempotency_key, ready_to_ship_at),
// 2026_10_03_000001 (warehouse_code/warehouse_name snapshot; its warehouse single-default backstop already
// exists in v2 warehouses), 2026_10_07_000001 (cancelled_by, cancel_source + index) and
// 2026_10_16_000002 (warehouse_workflow_version_id + index + FK).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fulfillments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->onDelete('cascade');
            $table->foreignId('warehouse_id')->constrained()->onDelete('restrict');
            $table->foreignId('warehouse_workflow_version_id')->nullable()
                ->constrained('warehouse_workflow_versions')->nullOnDelete();
            $table->string('warehouse_code', 50)->nullable();
            $table->string('warehouse_name')->nullable();
            $table->string('fulfillment_number', 50)->unique();
            $table->string('idempotency_key', 64)->nullable()->unique();
            $table->string('status', 30)->default('pending');
            $table->string('priority', 20)->default('normal');
            $table->foreignId('assigned_to')->nullable()->constrained('users')->onDelete('set null');
            $table->timestamp('picking_started_at')->nullable();
            $table->timestamp('picking_completed_at')->nullable();
            $table->timestamp('packing_started_at')->nullable();
            $table->timestamp('packing_completed_at')->nullable();
            $table->timestamp('ready_to_ship_at')->nullable();
            $table->timestamp('shipped_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->onDelete('set null');
            $table->string('cancel_source', 32)->nullable();
            $table->text('notes')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['order_id', 'status']);
            $table->index(['warehouse_id', 'status', 'priority']);
            $table->index(['assigned_to', 'status']);
            $table->index('fulfillment_number');
            $table->index('warehouse_workflow_version_id', 'fulfillments_workflow_version_idx');
            $table->index('cancel_source', 'fulfillments_cancel_source_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fulfillments');
    }
};
