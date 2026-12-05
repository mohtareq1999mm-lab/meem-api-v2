<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * B8a: carts + cart_items consolidated from legacy
 *  - packages/marvel/database/migrations/2020_06_02_051901_create_marvel_tables.php (lines 288-301, 323-341)
 *  - packages/marvel/database/migrations/2026_07_17_000001_fix_cart_foreign_key_cascades.php
 *    (FK behaviour folded into the CREATE; the legacy migration is a sqlite no-op)
 *  - database/migrations/2026_08_13_000001_add_reminder_sent_at_to_carts_table.php
 *
 * Guest columns (carts.guest_id UNIQUE FK to guest_identities, guest_expires_at) belong to the
 * guest-checkout ticket and are added there together with the guest_identities table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('carts', function (Blueprint $table) {
            $table->id();
            $table->string('coupon')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->decimal('total_price', 10, 2)->default(0);
            $table->enum('status', ['active', 'expired', 'checked_out'])->default('active');
            $table->timestamp('reserved_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('reminder_sent_at')->nullable();
            $table->unique('user_id');
            $table->timestamps();

            $table->index(['user_id', 'status']);
            $table->index(['status', 'expires_at']);
        });

        Schema::create('cart_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cart_id')->constrained('carts')->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->integer('quantity');
            $table->foreignId('product_variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $table->decimal('price', 10, 2);
            $table->decimal('total_price', 10, 2);
            $table->json('attributes')->nullable();
            $table->integer('reserved_quantity')->default(0);
            $table->decimal('discount_amount', 10, 2)->default(0);
            $table->string('shipping_method', 20)->default('scheduled');
            $table->boolean('is_gift')->default(false);
            $table->foreignId('promotion_id')->nullable()->constrained('promotions')->nullOnDelete();
            $table->timestamps();

            $table->index(['cart_id', 'product_id', 'product_variant_id']);
            $table->index(['cart_id', 'is_gift'], 'cart_items_cart_gift_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cart_items');
        Schema::dropIfExists('carts');
    }
};
