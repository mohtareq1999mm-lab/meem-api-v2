<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Parity port of legacy 2026_10_16_000001_create_warehouse_workflow_versions_table.
// The fulfillments.warehouse_workflow_version_id column (legacy 2026_10_16_000002) arrives with the fulfillments table.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('warehouse_workflow_versions', function (Blueprint $table) {
            $table->id();
            $table->boolean('picking_enabled')->default(true);
            $table->boolean('packing_enabled')->default(true);
            $table->boolean('shipping_enabled')->default(true);
            $table->boolean('order_received_enabled')->default(true);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('warehouse_workflow_versions');
    }
};
