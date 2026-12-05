<?php

use App\Enums\DiscountType;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Consolidated parity of the legacy coupon migrations: coupons (2020_06_02 marvel tables, free_shipping
// 2026_07_12, is_public 2026_09_27), coupon_product, coupon_usages (2024_12_27), coupon_assignments,
// coupon_assignment_usages (order_id NOT NULL per 2026_09_11), coupon_targetings (max_claims rename,
// claim_ttl_hours), coupon_claims (claim lifecycle, no unique). The order foreign keys are added with
// the orders module (B8): orders does not exist yet, so order_id is a plain indexed column here.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('coupons', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('name');
            $table->string('slug');
            $table->enum('discount_type', DiscountType::getValues())->nullable();
            $table->decimal('discount', 8, 3)->nullable();
            $table->decimal('max_discount_amount', 10, 2)->nullable();
            $table->date('start_date');
            $table->date('end_date');
            $table->integer('limiter')->nullable();
            $table->integer('used')->default(0);
            $table->boolean('status')->default(true);
            $table->string('border_color')->nullable();
            $table->boolean('borderless')->default(false);
            $table->boolean('is_public')->default(false);
            $table->timestamps();
        });

        Schema::create('coupon_product', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('coupon_id');
            $table->unsignedBigInteger('product_id');
            $table->foreign('coupon_id')->references('id')->on('coupons')->onDelete('cascade');
            $table->foreign('product_id')->references('id')->on('products')->onDelete('cascade');
            $table->unique(['coupon_id', 'product_id']);
        });

        Schema::create('coupon_usages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('coupon_id')->constrained('coupons')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('order_id')->nullable()->index();
            $table->timestamp('used_at')->nullable();
            $table->timestamps();
            $table->unique(['coupon_id', 'user_id']);
        });

        Schema::create('coupon_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('coupon_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('max_uses')->default(1);
            $table->unsignedInteger('used')->default(0);
            $table->timestamp('assigned_at')->useCurrent();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
            $table->unique(['coupon_id', 'user_id']);
        });

        Schema::create('coupon_assignment_usages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('coupon_assignment_id')->constrained('coupon_assignments')->cascadeOnDelete();
            $table->unsignedBigInteger('order_id');
            $table->timestamp('used_at')->useCurrent();
            $table->timestamps();
            $table->index('created_at');
            $table->index(['coupon_assignment_id', 'created_at']);
            $table->unique(['coupon_assignment_id', 'order_id'], 'uq_coupon_assignment_order');
        });

        Schema::create('coupon_targetings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('coupon_id')->constrained()->cascadeOnDelete();
            $table->enum('mode', ['assignment', 'dynamic'])->default('assignment');
            $table->boolean('require_claim')->default(false);
            $table->unsignedInteger('max_claims')->nullable();
            $table->unsignedInteger('claim_ttl_hours')->nullable();
            $table->json('rule_tree')->nullable();
            $table->timestamps();
            $table->unique('coupon_id');
            $table->index('require_claim');
        });

        Schema::create('coupon_claims', function (Blueprint $table) {
            $table->id();
            $table->foreignId('coupon_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->enum('status', ['active', 'expired', 'redeemed'])->default('active');
            $table->timestamp('claimed_at')->useCurrent();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('redeemed_at')->nullable();
            $table->json('eligibility_snapshot')->nullable();
            $table->timestamps();
            $table->index('user_id');
            $table->index(['coupon_id', 'claimed_at']);
            $table->index(['coupon_id', 'user_id', 'status'], 'idx_claim_lookup');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('coupon_claims');
        Schema::dropIfExists('coupon_targetings');
        Schema::dropIfExists('coupon_assignment_usages');
        Schema::dropIfExists('coupon_assignments');
        Schema::dropIfExists('coupon_usages');
        Schema::dropIfExists('coupon_product');
        Schema::dropIfExists('coupons');
    }
};
