<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Consolidates legacy 2026_10_13_000001_create_inventory_operations_table and the inventory_operations half of
// 2026_10_15_000001_add_variant_to_wms_inventory (nullable product_variant_id, FK nullOnDelete).
// Ledger rows are immutable history: no FK on product, warehouse or locations by design.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_operations', function (Blueprint $table) {
            $table->id();
            $table->string('idempotency_key', 64)->unique();
            $table->string('operation', 20);
            $table->unsignedBigInteger('product_id')->index();
            $table->foreignId('product_variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $table->unsignedBigInteger('warehouse_id')->nullable();
            $table->unsignedBigInteger('source_location_id')->nullable();
            $table->unsignedBigInteger('destination_location_id')->nullable();
            $table->decimal('quantity', 15, 2);
            $table->string('reference', 255)->nullable();
            $table->string('status', 20)->default('processing');
            $table->json('result')->nullable();
            $table->timestamps();

            $table->index(['product_id', 'operation']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_operations');
    }
};
