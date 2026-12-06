<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * B8i6b3: the ops reconciliation ledger for provider payments that cannot be applied.
 *
 * Parity port of legacy database/migrations/2026_07_12_000001_create_payment_reconciliation_results_table.php
 * (all 32 lines). One row per held provider payment (D-06 duplicate-hold today; webhook/reconciliation
 * writers join it in B8i6e).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_reconciliation_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transaction_id')->constrained('transactions');
            $table->foreignId('order_id')->constrained('orders');
            $table->string('gateway', 50);
            $table->string('mismatch_type', 50);
            $table->text('expected_value')->nullable();
            $table->text('actual_value')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->index('mismatch_type');
            $table->index('resolved_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_reconciliation_results');
    }
};
