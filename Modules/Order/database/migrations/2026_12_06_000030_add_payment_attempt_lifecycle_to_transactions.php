<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * B8i6b2: payment attempt lifecycle columns on transactions.
 *
 * Parity port of legacy database/migrations/2026_11_10_000001_add_payment_attempt_lifecycle_to_transactions.php
 * (all 81 lines), which the v2 order tables never carried.
 *
 * attempt_state      - 'claimed' (committed before provider dispatch, provider id still unknown) or
 *                      'session_created' (authoritative provider id persisted). NULL = legacy rows.
 * dispatch_reference - pre-generated immutable unique attempt identity carried into provider payloads
 *                      and echoed by authenticated webhooks (PM-6).
 * capture_state      - PayPal explicit-capture coordination: requested / processing (lease in
 *                      capture_attempted_at) / succeeded / failed / unknown.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('transactions', 'attempt_state')) {
            Schema::table('transactions', function (Blueprint $table) {
                $table->string('attempt_state', 20)->nullable()->after('status');
                $table->string('dispatch_reference', 64)->nullable()->unique()->after('attempt_state');
                $table->string('capture_state', 20)->nullable()->after('dispatch_reference');
                $table->timestamp('capture_attempted_at')->nullable()->after('capture_state');

                // Resolver/worker query pattern: unresolved attempts per order.
                $table->index(['order_id', 'status'], 'txn_order_status_idx');
            });
        }

        // Legacy parity (2026_09_02_000001): invoice_id carries the PROVIDER reference for online
        // payments and is NULL for COD/cashier, so it is a string, not an invoice FK. The v2 order
        // tables created it as an integer; adoption writes provider ids into it.
        if (Schema::hasColumn('transactions', 'invoice_id')) {
            Schema::table('transactions', function (Blueprint $table) {
                $table->string('invoice_id', 255)->nullable()->change();
            });
        }

        // user_id is already nullable in the v2 transactions table (guest attempts), so legacy's
        // nullable-change is a no-op here and is not repeated.
    }

    public function down(): void
    {
        if (Schema::hasColumn('transactions', 'capture_attempted_at')) {
            Schema::table('transactions', function (Blueprint $table) {
                $table->dropIndex('txn_order_status_idx');
                $table->dropColumn(['attempt_state', 'dispatch_reference', 'capture_state', 'capture_attempted_at']);
            });
        }
    }
};
