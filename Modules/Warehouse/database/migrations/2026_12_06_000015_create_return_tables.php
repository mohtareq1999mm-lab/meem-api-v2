<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Parity port of legacy 2026_09_22_192635_create_return_requests_table and
// 2026_09_22_192643_create_return_items_table, with 2026_11_23_000006_add_provider_return_to_return_requests
// folded in (shipment_id FK + provider_return_metadata JSON).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('return_requests', function (Blueprint $table) {
            $table->id();
            $table->string('return_number', 50)->unique();
            $table->foreignId('order_id')->constrained('orders')->onDelete('cascade');
            $table->foreignId('fulfillment_id')->nullable()->constrained('fulfillments')->onDelete('set null');
            $table->foreignId('shipment_id')->nullable()->constrained('shipments')->nullOnDelete();
            $table->foreignId('warehouse_id')->constrained('warehouses')->onDelete('cascade');
            $table->foreignId('customer_id')->constrained('users')->onDelete('cascade');
            $table->string('status', 30)->default('pending');
            $table->text('reason')->nullable();
            $table->text('customer_notes')->nullable();
            $table->text('admin_notes')->nullable();
            $table->foreignId('requested_by')->nullable()->constrained('users')->onDelete('set null');
            $table->foreignId('approved_by')->nullable()->constrained('users')->onDelete('set null');
            $table->foreignId('inspected_by')->nullable()->constrained('users')->onDelete('set null');
            $table->timestamp('requested_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('rejected_at')->nullable();
            $table->timestamp('received_at')->nullable();
            $table->timestamp('inspected_at')->nullable();
            $table->timestamp('restocked_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->json('images')->nullable();
            $table->json('metadata')->nullable();
            $table->json('provider_return_metadata')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('return_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('return_request_id')->constrained('return_requests')->onDelete('cascade');
            $table->foreignId('order_item_id')->constrained('order_products')->onDelete('cascade');
            $table->foreignId('product_id')->constrained('products')->onDelete('cascade');
            $table->foreignId('fulfillment_item_id')->nullable()->constrained('fulfillment_items')->onDelete('set null');
            $table->integer('quantity_returned');
            $table->integer('quantity_approved')->default(0);
            $table->integer('quantity_restocked')->default(0);
            $table->string('condition', 30)->default('unknown');
            $table->text('inspection_notes')->nullable();
            $table->foreignId('restocked_location_id')->nullable()->constrained('locations')->onDelete('set null');
            $table->foreignId('product_location_id')->nullable()->constrained('product_locations')->onDelete('set null');
            $table->timestamp('inspected_at')->nullable();
            $table->timestamp('restocked_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('return_items');
        Schema::dropIfExists('return_requests');
    }
};
