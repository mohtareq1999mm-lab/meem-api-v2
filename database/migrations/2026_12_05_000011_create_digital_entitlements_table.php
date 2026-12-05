<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Parity port of legacy database/migrations/2026_08_23_120300_create_digital_entitlements_table.php.
//
// Deviation S37 (docs/specs/catalog/tickets/K6d-digital-assets.md): order_id and
// order_product_id keep the legacy columns and the unique order_product_id anchor,
// but the foreign keys to orders/order_products are dropped because the orders
// module is out of scope in v2 and those tables do not exist.

return new class extends Migration
{
    /**
     * One entitlement per DIGITAL order-product line (D6).
     * UNIQUE(order_product_id) is the exactly-once idempotency anchor.
     */
    public function up(): void
    {
        Schema::create('digital_entitlements', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('order_product_id')->unique();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('status', 20)->default('pending');
            $table->timestamp('delivered_at')->nullable();
            $table->unsignedInteger('download_limit')->default(5);
            $table->unsignedInteger('download_count')->default(0);
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status'], 'digital_entitlements_user_status_idx');
            $table->index('order_id', 'digital_entitlements_order_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('digital_entitlements');
    }
};
