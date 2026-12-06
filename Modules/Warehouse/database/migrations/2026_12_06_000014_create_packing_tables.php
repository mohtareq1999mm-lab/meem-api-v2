<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Parity port of legacy 2026_09_22_190932_create_packing_stations_table,
// 2026_09_22_190957_create_packing_tasks_table and 2026_09_23_000004_create_packages_tables.
// The SUM(package_items.quantity) <= fulfillment_item.quantity_picked invariant stays transactional
// in PackingService (B9c5), exactly as in legacy.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('packing_stations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('warehouse_id')->constrained('warehouses')->onDelete('cascade');
            $table->string('code', 50)->unique();
            $table->string('name', 100);
            $table->string('status', 30)->default('active');
            $table->foreignId('assigned_to')->nullable()->constrained('users')->onDelete('set null');
            $table->integer('daily_capacity')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['warehouse_id', 'status']);
            $table->index('assigned_to');
        });

        Schema::create('packing_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fulfillment_id')->constrained('fulfillments')->onDelete('cascade');
            $table->foreignId('packing_station_id')->nullable()->constrained()->onDelete('set null');
            $table->foreignId('assigned_to')->nullable()->constrained('users')->onDelete('set null');
            $table->string('status', 30)->default('pending');
            $table->timestamp('assigned_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('packed_at')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->decimal('weight', 10, 2)->nullable();
            $table->json('dimensions')->nullable();
            $table->json('package_materials')->nullable();
            $table->text('notes')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['fulfillment_id', 'status']);
            $table->index(['packing_station_id', 'status']);
            $table->index('assigned_to');
        });

        Schema::create('packages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fulfillment_id')->constrained('fulfillments')->onDelete('cascade');
            $table->unsignedBigInteger('order_id')->nullable();
            $table->foreignId('packing_task_id')->nullable()->constrained('packing_tasks')->onDelete('set null');
            $table->string('package_number', 50)->unique();
            $table->string('barcode', 100)->unique()->nullable();
            $table->string('status', 20)->default('open');
            $table->decimal('weight', 10, 2)->nullable();
            $table->json('dimensions')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('sealed_at')->nullable();
            $table->timestamp('handed_off_at')->nullable();
            $table->timestamps();

            $table->index(['fulfillment_id', 'status']);
            $table->index(['order_id', 'status']);
        });

        Schema::create('package_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('package_id')->constrained('packages')->onDelete('cascade');
            $table->foreignId('fulfillment_item_id')->constrained('fulfillment_items')->onDelete('restrict');
            $table->unsignedBigInteger('order_item_id')->nullable();
            $table->decimal('quantity', 15, 2);
            $table->timestamps();

            $table->unique(['package_id', 'fulfillment_item_id']);
            $table->index(['fulfillment_item_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('package_items');
        Schema::dropIfExists('packages');
        Schema::dropIfExists('packing_tasks');
        Schema::dropIfExists('packing_stations');
    }
};
