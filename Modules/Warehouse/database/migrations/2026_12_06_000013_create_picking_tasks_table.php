<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Parity port of legacy 2026_09_22_190356_create_picking_tasks_table with the Phase 8 order-picking columns of
// 2026_09_23_000003_add_claim_fields_to_picking_tasks folded in (nullable batch_id = order picking,
// claim protocol, order_id/order_item_id denormalization, op_seq + scan_log).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('picking_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('batch_id')->nullable()->constrained('fulfillment_batches')->onDelete('cascade');
            $table->foreignId('fulfillment_item_id')->constrained()->onDelete('cascade');
            $table->unsignedBigInteger('order_id')->nullable();
            $table->unsignedBigInteger('order_item_id')->nullable();
            $table->foreignId('product_location_id')->constrained()->onDelete('restrict');
            $table->decimal('quantity_to_pick', 15, 2);
            $table->decimal('quantity_picked', 15, 2)->default(0);
            $table->string('status', 30)->default('pending');
            $table->integer('sequence')->default(0);
            $table->timestamp('picked_at')->nullable();
            $table->foreignId('claimed_by')->nullable()->constrained('users')->onDelete('set null');
            $table->timestamp('claimed_at')->nullable();
            $table->timestamp('claim_expires_at')->nullable();
            $table->unsignedInteger('op_seq')->default(0);
            $table->json('scan_log')->nullable();
            $table->text('notes')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['batch_id', 'sequence']);
            $table->index(['fulfillment_item_id']);
            $table->index(['product_location_id', 'status']);
            $table->index(['order_id', 'status']);
            $table->index(['claimed_by', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('picking_tasks');
    }
};
