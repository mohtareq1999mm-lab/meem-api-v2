<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * B8i6b3: the payment idempotency token on transactions.
 *
 * Parity port of legacy database/migrations/2026_09_25_000001_add_idempotency_key_to_transactions.php
 * (all 47 lines), which the v2 order tables never carried.
 *
 * Business rule (GAP-C001): once a transaction has been processed (idempotency_key set), no further
 * processing occurs for that row regardless of status. PaymentCompletionService stamps the token before
 * any business logic and returns IdempotentReplay on the re-check, so concurrent callback/webhook holders
 * of the same row serialize on it. The unique index is the database-level enforcement.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('transactions', 'idempotency_key')) {
            return;
        }

        Schema::table('transactions', function (Blueprint $table) {
            $table->string('idempotency_key', 64)
                ->nullable()
                ->unique()
                ->after('gateway_transaction_id')
                ->comment('UUID token for idempotent payment processing. Set once on first callback/webhook.');

            $table->index('idempotency_key', 'txn_idempotency_key_idx');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('transactions', 'idempotency_key')) {
            return;
        }

        Schema::table('transactions', function (Blueprint $table) {
            $table->dropIndex('txn_idempotency_key_idx');
            $table->dropColumn('idempotency_key');
        });
    }
};
