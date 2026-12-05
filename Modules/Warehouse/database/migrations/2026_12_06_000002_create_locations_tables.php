<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Consolidates legacy 2026_09_22_081824_create_locations_table, 2026_09_22_081825_create_product_locations_table,
// 2026_09_23_000002_add_wms_barcode_and_hint_fields and 2026_10_15_000001_add_variant_to_wms_inventory
// (final shape only: barcode, allocated_hint, variant dimension and the SKU-level unique key).
// The inventory_operations variant column belongs to the inventory ticket.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('locations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('warehouse_id')->constrained()->cascadeOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('locations')->nullOnDelete();
            $table->string('code', 50);
            $table->string('barcode', 100)->nullable()->unique();
            $table->string('name');
            $table->string('type', 30)->nullable();
            $table->string('status', 20)->default('active');
            $table->integer('priority')->default(0);
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique(['warehouse_id', 'code']);
            $table->index(['warehouse_id', 'status', 'priority']);
        });

        Schema::create('product_locations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained('product_variants')->cascadeOnDelete();
            $table->foreignId('location_id')->constrained()->cascadeOnDelete();
            $table->foreignId('warehouse_id')->constrained()->cascadeOnDelete();
            $table->decimal('quantity', 15, 2)->default(0);
            $table->decimal('allocated_hint', 15, 2)->default(0);
            $table->timestamps();

            $table->unique(['product_id', 'location_id', 'product_variant_id'], 'product_locations_sku_location_unique');
            $table->index(['warehouse_id', 'product_id']);
            $table->index(['location_id', 'quantity']);
        });

        if (Schema::getConnection()->getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE product_locations ADD CONSTRAINT check_quantity_non_negative CHECK (quantity >= 0)');
            DB::statement('ALTER TABLE product_locations ADD CONSTRAINT check_allocated_non_negative CHECK (allocated_hint >= 0)');
            DB::statement('ALTER TABLE product_locations ADD CONSTRAINT check_allocated_lte_quantity CHECK (allocated_hint <= quantity)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('product_locations');
        Schema::dropIfExists('locations');
    }
};
