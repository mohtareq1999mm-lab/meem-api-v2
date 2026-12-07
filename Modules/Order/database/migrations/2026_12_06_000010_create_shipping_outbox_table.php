<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\Order\Enums\Shipping\ShippingOutboxStatus;

/**
 * B9c13: durable shipping outbox — consolidated shape of the three legacy migrations
 * (2026_11_24_000001 create, 000014 dispatch_started_at, 2026_11_25_000002 authorized_request).
 *
 * processing_started_at records when a worker claimed the row; dispatch_started_at is written
 * immediately before the provider call. On lease recovery a NULL dispatch_started_at is evidence the
 * call never started, so the row may return to pending; a non-NULL one becomes unknown for
 * reconciliation instead of being blindly retried.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shipping_outbox', function (Blueprint $table) {
            $table->id();
            $table->string('operation', 120);
            $table->string('aggregate_type', 60);
            $table->string('aggregate_id', 64);
            $table->string('idempotency_key', 191);
            $table->string('authorized_request_id', 64)->nullable();
            $table->string('provider_code', 32)->nullable();
            $table->string('provider_mode', 16)->nullable();
            $table->json('payload')->nullable();
            $table->json('result')->nullable();
            $table->string('status', 16)->default(ShippingOutboxStatus::PENDING->value);
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('available_at')->useCurrent();
            $table->timestamp('processing_started_at')->nullable();
            $table->timestamp('dispatch_started_at')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->string('last_error', 500)->nullable();
            $table->timestamps();

            $table->unique(['operation', 'aggregate_type', 'aggregate_id', 'idempotency_key'], 'uq_shipping_outbox_operation_identity');
            $table->unique(['operation', 'aggregate_type', 'aggregate_id', 'authorized_request_id'], 'uq_shipping_outbox_authorized_request');
            $table->index(['status', 'available_at'], 'idx_shipping_outbox_recovery');
            $table->index(['aggregate_type', 'aggregate_id'], 'idx_shipping_outbox_aggregate');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shipping_outbox');
    }
};
