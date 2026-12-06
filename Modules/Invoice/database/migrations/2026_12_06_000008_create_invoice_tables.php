<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * B8f: invoices, numbering series and the invoice timeline.
 *
 * Consolidated from the legacy final state:
 *  - 2026_07_16_000001_create_invoice_sequences_table
 *  - 2026_07_16_000002_create_invoices_table
 *  - 2026_07_27_082000_add_uuid_and_verification_to_invoices_table (uuid + verification_hash)
 *  - 2026_07_28_000001_create_invoice_timeline_table
 *  - 2026_07_28_000005_add_invoice_lifecycle_columns (verified/downloaded/printed/archived/verify_count)
 *  - 2026_07_28_000006_remove_unique_order_id_from_invoices (corrections create a second row per order)
 *  - 2026_11_11_000002_make_invoices_user_id_nullable (guest orders, no fabricated accounts)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoice_sequences', function (Blueprint $table) {
            $table->string('series', 10);
            $table->year('sequence_year');
            $table->bigInteger('last_sequence')->unsigned()->default(0);
            $table->timestamps();

            $table->primary(['series', 'sequence_year']);
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();

            // Foreign keys. order_id is indexed but NOT unique: a correction creates a second invoice row.
            $table->foreignId('order_id')->constrained('orders')->restrictOnDelete();
            $table->foreignId('transaction_id')->nullable()->constrained('transactions')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('correction_to_id')->nullable()->constrained('invoices')->nullOnDelete();

            // Numbering.
            $table->string('invoice_number', 50)->unique();
            $table->string('invoice_series', 10)->default('INV');
            $table->bigInteger('sequence_number')->unsigned();
            $table->year('sequence_year');

            // Financial summary.
            $table->decimal('subtotal', 10, 3)->default(0);
            $table->decimal('shipping_price', 10, 3)->default(0);
            $table->decimal('coupon_discount', 10, 3)->default(0);
            $table->decimal('promotion_discount', 10, 3)->default(0);
            $table->decimal('total_discount', 10, 3)->default(0);
            $table->decimal('total', 10, 3)->default(0);
            $table->decimal('amount_paid', 10, 3)->default(0);
            $table->string('currency', 3)->default('EGP');
            $table->string('payment_method', 30)->nullable();
            $table->string('payment_gateway', 50)->nullable();

            // Lifecycle.
            $table->string('status', 20)->default('generated');

            // Immutable snapshot.
            $table->json('data');
            $table->string('snapshot_hash', 64)->nullable();
            $table->string('verification_hash', 64)->nullable();

            // PDF tracking.
            $table->timestamp('pdf_generated_at')->nullable();
            $table->timestamp('pdf_regenerated_at')->nullable();
            $table->string('pdf_path', 500)->nullable();
            $table->string('pdf_checksum', 64)->nullable();
            $table->unsignedTinyInteger('generation_attempts')->default(0);
            $table->text('last_generation_error')->nullable();

            // Corrections and cancellation.
            $table->boolean('is_correction')->default(false);
            $table->string('correction_reason', 500)->nullable();
            $table->timestamp('corrected_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancellation_reason', 500)->nullable();

            // Audit metadata.
            $table->timestamp('generated_at')->useCurrent();
            $table->string('generated_by', 50)->nullable()->default('system');
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('downloaded_at')->nullable();
            $table->timestamp('printed_at')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->timestamp('last_verified_at')->nullable();
            $table->unsignedInteger('verify_count')->default(0);
            $table->timestamps();

            $table->index('order_id', 'idx_invoices_order_id');
            $table->index('user_id', 'idx_invoices_user_id');
            $table->index('status', 'idx_invoices_status');
            $table->index('currency', 'idx_invoices_currency');
            $table->index('payment_method', 'idx_invoices_payment_method');
            $table->index('payment_gateway', 'idx_invoices_payment_gateway');
            $table->index('generated_at', 'idx_invoices_generated_at');
            $table->index('total', 'idx_invoices_total');
            $table->index('sequence_year', 'idx_invoices_sequence_year');
            $table->index('transaction_id', 'idx_invoices_transaction_id');
            $table->index('verification_hash', 'idx_invoices_verification_hash');
        });

        Schema::create('invoice_timeline', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained('invoices')->cascadeOnDelete();
            $table->string('event', 50);
            $table->string('old_status', 30)->nullable();
            $table->string('new_status', 30)->nullable();
            $table->nullableMorphs('actor');
            $table->json('metadata')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();

            $table->index('invoice_id', 'idx_timeline_invoice_id');
            $table->index('event', 'idx_timeline_event');
            $table->index('created_at', 'idx_timeline_created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_timeline');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('invoice_sequences');
    }
};
