<?php

use App\Enums\DiscountType;
use App\Enums\ItemType;
use App\Enums\ProductType;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Parity port of the legacy products schema, folded into its final shape:
// the products and product_variants blocks of
// packages/marvel/database/migrations/2020_06_02_051901_create_marvel_tables.php,
// plus add_item_type (2026_08_23_105834, with the SERVICE value already removed by
// 2026_08_23_120000), the tax_enabled/tax_rate columns of
// 2026_09_09_000001_simplify_tax_to_direct_rates, and
// make_product_variants_price_nullable (2026_10_15_000003).
// Also creates the pivots earlier tickets deferred to the products ticket:
// brand_product (K1 S2), category_product (K2 S5), attribute_product (K3 S7).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug');
            $table->text('description')->nullable();
            $table->decimal('price', 10, 2)->nullable();
            $table->string('sku')->nullable();
            $table->integer('quantity')->default(0);
            $table->integer('sold_quantity')->default(0);
            $table->boolean('in_stock')->default(true);
            $table->boolean('status')->default(false);
            $table->enum('product_type', ProductType::getValues())->default(ProductType::SIMPLE);
            $table->enum('item_type', ItemType::getValues())->default(ItemType::PHYSICAL)->index();
            $table->string('height')->nullable();
            $table->string('width')->nullable();
            $table->string('length')->nullable();
            $table->string('weight')->nullable();
            $table->integer('pieces')->default(1);
            $table->boolean('has_flash_sale')->default(false);
            $table->boolean('has_discount')->default(false);
            $table->enum('discount_type', DiscountType::getValues())->default(DiscountType::PERCENTAGE);
            $table->double('discount_amount', 10, 2)->default(0);
            $table->boolean('discount_status')->nullable();
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->decimal('price_after_discount', 10, 2)->nullable();
            $table->decimal('price_after_flash_sale', 10, 2)->nullable();
            $table->integer('stock_quantity')->default(0);
            $table->integer('reserved_quantity')->default(0);
            $table->boolean('is_fast_shipping_available')->default(false);
            $table->integer('in_flash_sale')->default(0);
            $table->boolean('tax_enabled')->default(false);
            $table->decimal('tax_rate', 6, 3)->nullable();
            $table->softDeletes();
            $table->timestamps();

            $table->index('price');
            $table->index('sold_quantity');
            $table->index('name');
            $table->index('slug');
            $table->index('sku');
            $table->index('is_fast_shipping_available');
            $table->index(['status', 'deleted_at', 'price'], 'idx_products_status_deleted_price');
            $table->index('height', 'idx_products_height');
            $table->index('width', 'idx_products_width');
            $table->index('length', 'idx_products_length');
            $table->index('weight', 'idx_products_weight');
        });

        Schema::create('product_variants', function (Blueprint $table) {
            $table->id();
            $table->string('sku')->nullable()->unique();
            $table->double('price', 10, 2)->nullable();
            $table->double('sale_price', 10, 2)->nullable();
            $table->boolean('in_stock')->default(true);
            $table->integer('quantity')->default(0);
            $table->string('height')->nullable();
            $table->string('width')->nullable();
            $table->string('weight')->nullable();
            $table->string('length')->nullable();
            $table->unsignedBigInteger('product_id');
            $table->foreign('product_id')->references('id')->on('products')->onDelete('cascade');
            $table->integer('stock_quantity')->default(0);
            $table->integer('reserved_quantity')->default(0);
            $table->integer('sold_quantity')->default(0);
            $table->timestamps();

            $table->index('product_id');
            $table->index('sku');
            $table->index('price', 'idx_variants_price');
            $table->index('height', 'idx_variants_height');
            $table->index('width', 'idx_variants_width');
            $table->index('length', 'idx_variants_length');
            $table->index('weight', 'idx_variants_weight');
        });

        Schema::create('attribute_product', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('attribute_value_id');
            $table->foreign('attribute_value_id')->references('id')->on('attribute_values')->onDelete('cascade');
            $table->unsignedBigInteger('product_variant_id');
            $table->foreign('product_variant_id')->references('id')->on('product_variants')->onDelete('cascade');
            $table->timestamps();

            $table->unique(['attribute_value_id', 'product_variant_id'], 'attribute_product_value_variant_unique');
            $table->index(['product_variant_id', 'attribute_value_id'], 'idx_attr_prod_variant_value');
            $table->index(['attribute_value_id', 'product_variant_id'], 'idx_attr_prod_value_variant');
        });

        Schema::create('category_product', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('category_id');
            $table->foreign('product_id')->references('id')->on('products')->onDelete('cascade');
            $table->foreign('category_id')->references('id')->on('categories')->onDelete('cascade');
            $table->unique(['category_id', 'product_id'], 'cat_prod_unique');
            $table->index(['product_id', 'category_id'], 'idx_cat_prod_product_category');
            $table->index(['category_id', 'product_id'], 'idx_cat_prod_category_product');
        });

        Schema::create('brand_product', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('brand_id');
            $table->unsignedBigInteger('product_id');
            $table->foreign('brand_id')->references('id')->on('brands')->onDelete('cascade');
            $table->foreign('product_id')->references('id')->on('products')->onDelete('cascade');
            $table->unique(['brand_id', 'product_id']);
            $table->index(['brand_id', 'product_id']);
        });

        Schema::create('tags', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('slug')->unique();
            $table->timestamps();
        });

        Schema::create('product_tag', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tag_id')->constrained('tags')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->timestamps();
        });

        Schema::create('product_barcodes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->unique()->constrained('products')->cascadeOnDelete();
            $table->string('piece_barcode', 64)->nullable()->unique();
            $table->string('carton_barcode', 64)->nullable()->unique();
            $table->unsignedInteger('pieces_per_carton')->nullable();
            $table->timestamps();
        });

        Schema::create('product_cross_sells', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('related_product_id');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->foreign('product_id')->references('id')->on('products')->onDelete('cascade');
            $table->foreign('related_product_id')->references('id')->on('products')->onDelete('cascade');
            $table->unique(['product_id', 'related_product_id']);
            $table->index(['product_id', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_cross_sells');
        Schema::dropIfExists('product_barcodes');
        Schema::dropIfExists('product_tag');
        Schema::dropIfExists('tags');
        Schema::dropIfExists('brand_product');
        Schema::dropIfExists('category_product');
        Schema::dropIfExists('attribute_product');
        Schema::dropIfExists('product_variants');
        Schema::dropIfExists('products');
    }
};
