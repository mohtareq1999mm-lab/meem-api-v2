<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Parity port of legacy 2026_09_22_190340_create_fulfillment_batches_table plus
// 2026_10_13_000001_add_idempotency_to_fulfillment_batches (nullable unique idempotency_key).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fulfillment_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('warehouse_id')->constrained()->onDelete('restrict');
            $table->string('batch_number', 50)->unique();
            $table->string('idempotency_key', 64)->nullable()->unique();
            $table->string('status', 30)->default('pending');
            $table->string('type', 30)->default('wave');
            $table->foreignId('assigned_to')->nullable()->constrained('users')->onDelete('set null');
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->integer('total_items')->default(0);
            $table->integer('picked_items')->default(0);
            $table->text('notes')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['warehouse_id', 'status']);
            $table->index(['assigned_to', 'status']);
            $table->index('batch_number');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fulfillment_batches');
    }
};
