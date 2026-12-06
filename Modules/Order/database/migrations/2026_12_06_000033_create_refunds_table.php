<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * B8i6b3: the refunds table (canonical refund ledger).
 *
 * Port of the legacy refunds table as it stands after
 * packages/marvel/database/migrations/2023_08_28_114418_create_refund_policies_table.php (lines 25-37) and
 * database/migrations/2026_10_06_100000_unify_refund_ledger.php (all 49 lines).
 *
 * This ticket needs the table because OrderPaidAmountService reads approved refunds as COD evidence
 * (order_id, status, amount, currency). The refund domain itself (RefundService request/approve/reject,
 * refund policies, refund reasons, shop ownership) lands on its own ticket; the columns those tables add
 * are carried here as plain nullable ids so the final row shape is already legacy-identical.
 *
 * Deviations:
 * D1: refunds.shop_id does not exist - shops are excluded from v2 by the owner.
 * D2: refund_policy_id / refund_reason_id are nullable unsigned ids without foreign keys; their tables
 *     (refund_policies, refund_reasons) land with the refunds ticket.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('refunds', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('refund_policy_id')->nullable();
            $table->decimal('amount', 10, 2);
            $table->char('currency', 3)->nullable()
                ->comment('ISO currency of amount; falls back to the order currency when null (legacy rows)');
            $table->string('title');
            $table->text('description')->nullable();
            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending');
            $table->unsignedBigInteger('decided_by')->nullable()
                ->comment('Admin user id that approved/rejected; null while pending');
            $table->timestamp('decided_at')->nullable();
            $table->text('decision_note')->nullable();
            $table->foreignId('order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('refund_reason_id')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['order_id', 'status'], 'refunds_order_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('refunds');
    }
};
