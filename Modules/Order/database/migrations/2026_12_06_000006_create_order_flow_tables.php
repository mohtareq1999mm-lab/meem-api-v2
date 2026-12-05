<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Order\Services\OrderFlowService;

/**
 * B8b: order status catalog + configurable order flows + flow inputs.
 *
 * Consolidated from legacy
 *  - database/migrations/2026_09_28_000001_create_order_status_flow_tables.php
 *  - database/migrations/2026_09_30_000001_create_flow_inputs_table.php
 *  - database/migrations/2026_10_01_000001_make_flow_status_names_translatable.php (name columns are JSON from the start)
 *  - database/migrations/2026_10_12_000001_allow_multiple_flows_per_shipping_type.php (no unique on shipping_type)
 *
 * The seeds come from OrderFlowService::catalogSeed()/flowsSeed(), the single source of truth.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_statuses', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique();
            $table->json('name');
            $table->string('description', 500)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index('is_active', 'order_statuses_is_active_idx');
        });

        Schema::create('order_flows', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique();
            $table->json('name');
            // Business shipping-type dimension (local/international), deliberately
            // NOT Marvel\Enums\ShippingType (pricing) nor ShippingMethod.
            $table->string('shipping_type', 30);
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['shipping_type', 'is_active'], 'order_flows_shipping_active_idx');
        });

        Schema::create('order_flow_statuses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('flow_id')->constrained('order_flows')->cascadeOnDelete();
            $table->foreignId('status_id')->constrained('order_statuses')->restrictOnDelete();
            $table->unsignedInteger('sort_order');
            $table->timestamps();

            $table->unique(['flow_id', 'status_id'], 'order_flow_statuses_flow_status_unique');
            $table->unique(['flow_id', 'sort_order'], 'order_flow_statuses_flow_order_unique');
            $table->index(['flow_id', 'sort_order'], 'order_flow_statuses_flow_order_idx');
        });

        Schema::create('flow_inputs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('flow_id')->constrained('order_flows')->cascadeOnDelete();
            $table->string('key', 50);
            $table->json('label');
            $table->json('placeholder')->nullable();
            $table->json('help_text')->nullable();
            $table->string('type', 20);
            $table->string('source', 30)->nullable();
            $table->boolean('required')->default(false);
            $table->string('required_at', 60)->default('checkout');
            $table->unsignedInteger('sort_order');
            $table->json('validation')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['flow_id', 'key'], 'flow_inputs_flow_key_unique');
            $table->unique(['flow_id', 'sort_order'], 'flow_inputs_flow_order_unique');
            $table->index(['flow_id', 'sort_order'], 'flow_inputs_flow_order_idx');
            $table->index('is_active', 'flow_inputs_is_active_idx');
        });

        $this->seedCatalog();
    }

    public function down(): void
    {
        Schema::dropIfExists('flow_inputs');
        Schema::dropIfExists('order_flow_statuses');
        Schema::dropIfExists('order_flows');
        Schema::dropIfExists('order_statuses');
    }

    private function seedCatalog(): void
    {
        $now = now();

        foreach (OrderFlowService::catalogSeed() as $status) {
            $exists = DB::table('order_statuses')->where('code', $status['code'])->exists();
            if ($exists) {
                DB::table('order_statuses')->where('code', $status['code'])->update([
                    'name' => json_encode(['en' => $status['name']]),
                    'description' => $status['description'],
                    'is_active' => $status['is_active'],
                    'updated_at' => $now,
                ]);
            } else {
                DB::table('order_statuses')->insert([
                    'code' => $status['code'],
                    'name' => json_encode(['en' => $status['name']]),
                    'description' => $status['description'],
                    'is_active' => $status['is_active'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        $statusIds = DB::table('order_statuses')->pluck('id', 'code');

        foreach (OrderFlowService::flowsSeed() as $flow) {
            $flowRow = DB::table('order_flows')->where('code', $flow['code'])->first();
            if ($flowRow) {
                DB::table('order_flows')->where('id', $flowRow->id)->update([
                    'name' => json_encode(['en' => $flow['name']]),
                    'shipping_type' => $flow['shipping_type'],
                    'is_default' => $flow['is_default'],
                    'is_active' => $flow['is_active'],
                    'updated_at' => $now,
                ]);
                $flowId = $flowRow->id;
            } else {
                $flowId = DB::table('order_flows')->insertGetId([
                    'code' => $flow['code'],
                    'name' => json_encode(['en' => $flow['name']]),
                    'shipping_type' => $flow['shipping_type'],
                    'is_default' => $flow['is_default'],
                    'is_active' => $flow['is_active'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            $sort = 1;
            foreach ($flow['statuses'] as $code) {
                $pivot = DB::table('order_flow_statuses')
                    ->where('flow_id', $flowId)
                    ->where('status_id', $statusIds[$code])
                    ->first();
                if ($pivot) {
                    DB::table('order_flow_statuses')->where('id', $pivot->id)->update([
                        'sort_order' => $sort,
                        'updated_at' => $now,
                    ]);
                } else {
                    DB::table('order_flow_statuses')->insert([
                        'flow_id' => $flowId,
                        'status_id' => $statusIds[$code],
                        'sort_order' => $sort,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
                $sort++;
            }
        }
    }
};
