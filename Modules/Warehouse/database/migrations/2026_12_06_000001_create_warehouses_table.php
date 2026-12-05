<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Consolidates legacy 2026_09_22_081818_create_warehouses_table, 2026_10_03_000001_fulfillment_warehouse_hardening
// (single-default backstop) and 2026_10_06_000001_warehouse_soft_deletes (backstop scoped to non-deleted rows).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('warehouses', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique();
            $table->string('name');
            $table->text('address')->nullable();
            $table->string('city')->nullable();
            $table->string('country')->nullable();
            $table->string('status', 20)->default('active');
            $table->boolean('is_default')->default(false);
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'is_default']);
        });

        if (Schema::getConnection()->getDriverName() === 'mysql') {
            DB::statement(
                'ALTER TABLE `warehouses` ADD COLUMN `default_singleton` TINYINT(1) '.
                'GENERATED ALWAYS AS (IF(`is_default` AND `deleted_at` IS NULL, 1, NULL)) STORED, '.
                'ADD UNIQUE KEY `warehouses_single_default` (`default_singleton`)'
            );
        } else {
            DB::statement(
                'CREATE UNIQUE INDEX warehouses_single_default ON warehouses (is_default) WHERE is_default = 1 AND deleted_at IS NULL'
            );
        }

        Schema::create('warehouse_users', function (Blueprint $table) {
            $table->id();
            $table->foreignId('warehouse_id')->constrained('warehouses')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->boolean('is_primary')->default(true);
            $table->timestamps();

            $table->unique(['warehouse_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('warehouse_users');
        Schema::dropIfExists('warehouses');
    }
};
