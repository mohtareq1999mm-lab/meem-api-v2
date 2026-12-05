<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Order\Services\OrderFlowService;

/**
 * Orders foundation — consolidated parity port of the legacy order schema.
 *
 * Sources (all read at port time):
 *  - packages/marvel/database/migrations/2020_06_02_051901_create_marvel_tables.php (orders 179-217,
 *    order_products 219-240, transactions 241-259)
 *  - database/migrations/2026_07_08_141643, 2026_07_11_000001, 2026_07_14_103540, 2026_07_27_081603,
 *    2026_07_28_000007, 2026_08_10_000004, 2026_08_11_000001, 2026_08_11_000003, 2026_08_23_120100,
 *    2026_08_23_130000, 2026_08_26_100001, 2026_08_31_120000, 2026_08_31_130000, 2026_09_08_000002,
 *    2026_09_08_000003, 2026_09_09_000001, 2026_09_11_000001, 2026_09_21_074300, 2026_09_21_121356,
 *    2026_09_22_000001, 2026_09_23_000006, 2026_09_28_000002, 2026_09_29_000001, 2026_09_30_000002,
 *    2026_09_30_000003, 2026_10_02_000001, 2026_10_02_000002, 2026_10_04_000001, 2026_10_15_000002,
 *    2026_11_23_200000.
 *
 * The column set is the legacy FINAL state (every alter folded in), which is why the tax columns are the
 * direct-rate ones from 2026_09_09 rather than the tax-class pair that migration dropped.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->string('order_number', 20)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            // Guest ownership (2026_11_11_000001): the FK to guest_identities lands with the guest
            // checkout ticket, which creates that table. Credentials are 1-way hashes only.
            $table->unsignedBigInteger('guest_id')->nullable();
            $table->char('guest_tracking_token_hash', 64)->nullable()->unique('uq_orders_guest_tracking_token');
            $table->timestamp('guest_tracking_revoked_at')->nullable();
            $table->char('guest_cancellation_token_hash', 64)->nullable()->unique('uq_orders_guest_cancel_token');
            $table->timestamp('guest_cancellation_token_used_at')->nullable();
            $table->timestamp('guest_cancellation_token_expires_at')->nullable();
            $table->unsignedBigInteger('governorate_id')->nullable();
            $table->foreignId('origin_country_id')->nullable()->constrained('countries')->restrictOnDelete();
            $table->foreignId('destination_country_id')->nullable()->constrained('countries')->restrictOnDelete();
            $table->string('customs_reference', 100)->nullable();

            // Recipient + address snapshot (address is a JSON document; nullable for phone-only orders).
            $table->string('name')->nullable();
            $table->string('user_phone')->nullable();
            $table->string('user_email')->nullable();
            $table->json('address')->nullable();
            $table->string('notes')->nullable();

            $table->enum('shipping_method', ['SCHEDULED', 'FAST'])->default('SCHEDULED');
            $table->string('shipping_type', 30)->default(OrderFlowService::SHIPPING_LOCAL);
            $table->foreignId('flow_id')->constrained('order_flows')->restrictOnDelete();
            $table->foreignId('current_status_id')->constrained('order_statuses')->restrictOnDelete();
            $table->string('fulfillment_type', 20)->default('delivery');
            $table->string('payment_method', 30)->nullable();
            $table->string('payment_gateway', 50)->nullable();

            // Lifecycle: status mirrors current_status_id (legacy compatibility), order_status is the
            // legacy prefixed code column some old writers still touch.
            $table->enum('status', OrderFlowService::ALL_STATUS_CODES)->default('pending');
            $table->string('order_status', 50)->nullable();
            $table->string('payment_status')->nullable();
            $table->string('fulfillment_status')->nullable();
            $table->string('shipment_status')->nullable();
            $table->string('tracking_number')->nullable();
            $table->string('courier_name')->nullable();
            $table->timestamp('estimated_delivery_at')->nullable();
            $table->timestamp('actual_delivery_at')->nullable();
            $table->string('cancellation_reason')->nullable();
            $table->enum('cancellation_trigger', ['auto', 'manual'])->nullable();
            $table->boolean('coupon_consumed')->default(false);
            $table->boolean('promotion_consumed')->default(false);
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();

            // Money (catalog + order currency snapshots).
            $table->decimal('price', 8, 3);
            $table->decimal('total_price', 8, 3);
            $table->string('currency_code', 3)->nullable();
            $table->string('catalog_currency_code', 3)->nullable();
            $table->string('base_currency_code', 3)->nullable();
            $table->decimal('currency_rate', 20, 10)->nullable();
            $table->date('currency_rate_date')->nullable();
            $table->decimal('converted_total_price', 10, 3)->nullable();
            $table->string('legacy_currency_status', 32)->nullable();
            $table->decimal('shipping_price', 8, 3)->default(0);
            $table->decimal('cod_fee', 12, 3)->nullable();
            $table->json('shipping_breakdown')->nullable();
            $table->decimal('fast_shipping_fee', 12, 2)->default(0);

            // Coupon + promotion snapshot.
            $table->string('coupon')->nullable();
            $table->decimal('coupon_discount', 10, 3)->nullable();
            $table->string('coupon_discount_type')->nullable();
            $table->decimal('coupon_discount_max_amount', 10, 3)->nullable();
            $table->foreignId('promotion_id')->nullable()->constrained('promotions')->nullOnDelete();
            $table->string('promotion_code')->nullable();
            $table->string('promotion_type')->nullable();
            $table->decimal('promotion_discount', 10, 3)->default(0);

            // Tax snapshot (direct-rate model, 2026_09_09).
            $table->decimal('product_taxable_amount', 10, 3)->nullable();
            $table->decimal('product_tax_amount', 10, 3)->default(0);
            $table->decimal('order_tax_rate', 8, 3)->nullable();
            $table->decimal('order_taxable_amount', 10, 3)->nullable();
            $table->decimal('order_tax_amount', 10, 3)->default(0);

            // Delivery expectations + pickup snapshot.
            $table->timestamp('expected_delivery_at')->nullable();
            $table->unsignedBigInteger('pickup_location_id')->nullable();
            $table->string('pickup_location_name')->nullable();
            $table->text('pickup_location_address')->nullable();
            $table->string('pickup_location_phone')->nullable();
            $table->string('pickup_location_coordinates')->nullable();

            // Inventory reservation state machine.
            $table->enum('inventory_state', ['none', 'active', 'released', 'committed'])->default('none');
            $table->timestamp('inventory_reserved_at')->nullable();
            $table->timestamp('reservation_expires_at')->nullable();
            $table->timestamp('inventory_state_restored_at')->nullable();
            $table->timestamp('inventory_restored_at')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->index(['user_id', 'created_at'], 'orders_user_id_created_at_index');
            $table->index('status', 'orders_status_index');
            $table->index('shipping_method');
            $table->index('shipping_type', 'orders_shipping_type_idx');
            $table->index('legacy_currency_status', 'orders_legacy_currency_status_idx');
            $table->index(['status', 'reservation_expires_at'], 'orders_status_reservation_expires_idx');
            $table->index(['guest_id', 'created_at'], 'idx_orders_guest_created');
        });

        Schema::table('orders', function (Blueprint $table): void {
            $table->foreign('governorate_id')->references('id')->on('governorates')->nullOnDelete();
        });

        $this->createPendingOrderUniqueIndex();
        $this->createPendingGuestOrderUniqueIndex();

        Schema::create('order_products', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $table->string('product_name');
            $table->string('product_sku')->nullable();
            $table->json('attributes')->nullable();
            $table->integer('product_quantity');
            $table->integer('restored_quantity')->default(0);
            $table->decimal('product_price', 8, 3);
            $table->decimal('product_total_price', 8, 3);
            $table->decimal('product_discount_price', 10, 3)->nullable();
            $table->decimal('product_flash_sale_price', 10, 3)->nullable();
            $table->decimal('promotion_discount_amount', 10, 2)->default(0);
            $table->boolean('is_gift')->default(false);
            $table->foreignId('promotion_id')->nullable()->constrained('promotions')->nullOnDelete();
            $table->string('currency_code', 3)->nullable();
            $table->string('catalog_currency_code', 3)->nullable();
            $table->decimal('catalog_price', 8, 3)->nullable();
            $table->decimal('catalog_total_price', 8, 3)->nullable();
            $table->string('item_type', 16)->default('PHYSICAL');
            $table->decimal('product_tax_rate', 8, 3)->nullable();
            $table->decimal('product_tax_amount', 10, 3)->default(0);
            $table->decimal('product_taxable_amount', 10, 3)->nullable();
            $table->timestamps();

            $table->index('order_id', 'order_products_order_id_index');
            $table->index(['order_id', 'is_gift'], 'order_products_order_gift_index');
            $table->index(['order_id', 'item_type'], 'order_products_order_item_type_idx');
        });

        Schema::create('transactions', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->nullable()->unique();
            $table->integer('invoice_id')->nullable();
            $table->bigInteger('user_id')->nullable();
            $table->string('payment_method');
            $table->string('status', 30)->default('pending');
            $table->decimal('amount', 10, 2)->nullable();
            $table->string('currency', 3)->default('EGP');
            $table->string('gateway_transaction_id', 255)->nullable();
            $table->json('gateway_response')->nullable();
            $table->text('error_message')->nullable();
            $table->string('qr_code_url', 500)->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->index('status', 'txn_status_idx');
            $table->index('uuid', 'txn_uuid_idx');
        });

        Schema::create('order_status_history', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->string('old_status')->nullable();
            $table->string('new_status');
            $table->string('old_payment_status')->nullable();
            $table->string('new_payment_status')->nullable();
            $table->string('old_fulfillment_status')->nullable();
            $table->string('new_fulfillment_status')->nullable();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('changed_by_type')->default('user');
            $table->text('notes')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('changed_at');
            $table->timestamps();

            $table->index(['order_id', 'changed_at']);
            $table->index('changed_by');
            $table->index('new_status');
        });

        Schema::create('order_flow_values', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->foreignId('flow_id')->constrained('order_flows')->restrictOnDelete();
            $table->string('input_key', 50);
            $table->json('value')->nullable();
            $table->string('context', 60)->default('checkout');
            $table->timestamp('validated_at')->nullable();
            $table->timestamps();

            $table->unique(['order_id', 'input_key', 'context'], 'order_flow_values_order_key_ctx_unique');
            $table->index(['order_id', 'context'], 'order_flow_values_order_ctx_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_flow_values');
        Schema::dropIfExists('order_status_history');
        Schema::dropIfExists('transactions');
        Schema::dropIfExists('order_products');
        $this->dropPendingGuestOrderUniqueIndex();
        $this->dropPendingOrderUniqueIndex();
        Schema::dropIfExists('orders');
    }

    /**
     * One pending order per user. MySQL has no partial indexes, so the legacy schema emulated the
     * constraint with a generated column that is user_id only while status = 'pending' (2026_08_31_130000,
     * repaired by 2026_09_26_000001); sqlite/pgsql use the partial index directly.
     */
    private function createPendingOrderUniqueIndex(): void
    {
        $driver = DB::connection()->getDriverName();

        if ($driver === 'mysql') {
            DB::statement("
                ALTER TABLE `orders`
                ADD COLUMN `pending_user_id` BIGINT UNSIGNED
                GENERATED ALWAYS AS (CASE WHEN `status` = 'pending' THEN `user_id` ELSE NULL END) STORED
            ");
            DB::statement('CREATE UNIQUE INDEX `idx_orders_user_pending_unique` ON `orders` (`pending_user_id`)');

            return;
        }

        DB::statement(
            "CREATE UNIQUE INDEX idx_orders_user_pending_unique ON orders(user_id) WHERE status = 'pending'"
        );
    }

    /** One pending order per guest (mirrors the user constraint; 2026_11_11_000001). */
    private function createPendingGuestOrderUniqueIndex(): void
    {
        $driver = DB::connection()->getDriverName();

        if ($driver === 'mysql') {
            DB::statement("
                ALTER TABLE `orders`
                ADD COLUMN `pending_guest_id` BIGINT UNSIGNED
                AS (CASE WHEN `status` = 'pending' THEN `guest_id` ELSE NULL END) VIRTUAL
            ");
            DB::statement('CREATE UNIQUE INDEX `idx_orders_guest_pending_unique` ON `orders` (`pending_guest_id`)');

            return;
        }

        DB::statement(
            "CREATE UNIQUE INDEX idx_orders_guest_pending_unique ON orders(guest_id) WHERE status = 'pending'"
        );
    }

    private function dropPendingGuestOrderUniqueIndex(): void
    {
        $driver = DB::connection()->getDriverName();

        if ($driver === 'mysql') {
            DB::statement('DROP INDEX `idx_orders_guest_pending_unique` ON `orders`');
            DB::statement('ALTER TABLE `orders` DROP COLUMN `pending_guest_id`');

            return;
        }

        DB::statement('DROP INDEX IF EXISTS idx_orders_guest_pending_unique');
    }

    private function dropPendingOrderUniqueIndex(): void
    {
        $driver = DB::connection()->getDriverName();

        if ($driver === 'mysql') {
            DB::statement('DROP INDEX `idx_orders_user_pending_unique` ON `orders`');
            DB::statement('ALTER TABLE `orders` DROP COLUMN `pending_user_id`');

            return;
        }

        DB::statement('DROP INDEX IF EXISTS idx_orders_user_pending_unique');
    }
};
