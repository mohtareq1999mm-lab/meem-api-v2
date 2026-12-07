<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * B10 finance: COD settlement evidence.
 *
 * Consolidated parity port of the legacy incremental migrations:
 * 2026_11_22_000001_create_cod_settlement_statements_table,
 * 2026_11_22_000002_create_cod_settlement_lines_table,
 * 2026_11_23_000007_create_shipment_cod_adjustments_table,
 * 2026_11_23_234310_add_identity_uniqueness_to_cod_settlement_statements_table,
 * 2026_11_24_000002_add_matching_and_close_to_cod_settlements,
 * 2026_11_24_000003_make_cod_settlement_line_order_nullable,
 * 2026_11_24_000004_harden_cod_settlement_matching,
 * 2026_11_24_085355_add_file_hash_to_cod_settlement_statements_table,
 * 2026_11_25_000001_add_lineage_to_cod_settlement_statements,
 * 2026_11_25_000001_create_settlement_import_files_table.
 *
 * Financial/shipping bookkeeping only. These rows are never a payment, order,
 * shipment, fulfillment, or inventory authority. Money is stored as signed
 * integer minor units plus the currency code and its resolved decimal places;
 * no conversion rate or fee/tax rule is stored or inferred.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cod_settlement_statements', function (Blueprint $table) {
            $table->id();
            $table->string('statement_key', 191)->unique('uq_cod_settlement_statement_key');
            $table->char('file_hash', 64)->nullable();
            $table->string('statement_type', 32)->default('original');
            $table->foreignId('supersedes_statement_id')->nullable()->constrained('cod_settlement_statements')->nullOnDelete();
            $table->string('provider_code', 32);
            $table->string('mode', 16);
            $table->string('account_code', 64);
            $table->date('period_start');
            $table->date('period_end');
            $table->char('currency_code', 3);
            $table->unsignedTinyInteger('decimal_places');
            $table->bigInteger('expected_minor');
            $table->bigInteger('received_minor');
            $table->bigInteger('variance_minor');
            $table->json('metadata')->nullable();
            $table->string('status', 32)->default('open');
            $table->string('acceptance_status', 32)->default('pending');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_reason')->nullable();
            $table->timestamp('superseded_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->text('close_reason')->nullable();
            $table->timestamps();

            $table->index(['provider_code', 'mode', 'account_code'], 'idx_cod_settlement_identity');
            $table->index(['period_start', 'period_end'], 'idx_cod_settlement_period');
            $table->index('currency_code', 'idx_cod_settlement_currency');
            $table->index('status', 'idx_cod_settlement_status');
            $table->index(['statement_type', 'acceptance_status'], 'idx_cod_settlement_lineage');
            $table->index('supersedes_statement_id', 'idx_cod_settlement_supersedes');
            // #162/#156: imported statements are one statement per source file
            // within the provider/mode/account/period/currency scope. Manual
            // rows keep file_hash NULL; MySQL permits multiple NULL rows and
            // the service lock/pre-check guards their duplicate scope.
            $table->unique(
                ['provider_code', 'mode', 'account_code', 'period_start', 'period_end', 'currency_code', 'file_hash'],
                'uq_cod_settlement_statement_identity'
            );
            $table->unique(['provider_code', 'mode', 'file_hash'], 'uq_cod_settlement_import_file_hash');
        });

        Schema::create('cod_settlement_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('statement_id')->constrained('cod_settlement_statements')->cascadeOnDelete();
            $table->string('line_key', 191);
            // Nullable: unmatched evidence rows legitimately keep order_id NULL
            // (legacy 2026_11_24_000003). The order id is identity only, no FK
            // cascade, so evidence survives later lifecycle cleanup.
            $table->unsignedBigInteger('order_id')->nullable();
            $table->string('provider_code', 32);
            $table->string('mode', 16);
            $table->string('account_code', 64);
            $table->date('period_start');
            $table->date('period_end');
            $table->char('currency_code', 3);
            $table->unsignedTinyInteger('decimal_places');
            $table->bigInteger('expected_minor');
            $table->bigInteger('received_minor');
            $table->bigInteger('variance_minor');
            $table->string('match_status', 32)->default('matched');
            $table->string('match_method', 32)->nullable();
            $table->string('awb', 191)->nullable();
            $table->string('provider_shipment_id', 191)->nullable();
            $table->string('order_number', 191)->nullable();
            $table->foreignId('matched_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('matched_at')->nullable();
            $table->text('match_reason')->nullable();
            $table->timestamps();

            $table->unique(['statement_id', 'line_key'], 'uq_cod_settlement_line_key');
            $table->index('order_id', 'idx_cod_settlement_line_order');
            $table->index('match_status', 'idx_cod_settlement_line_match_status');
            $table->index('awb', 'idx_cod_settlement_line_awb');
            $table->index('provider_shipment_id', 'idx_cod_settlement_line_provider_shipment');
        });

        Schema::create('cod_settlement_match_audits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('statement_id')->constrained('cod_settlement_statements')->restrictOnDelete();
            $table->foreignId('line_id')->constrained('cod_settlement_lines')->restrictOnDelete();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('actor_name', 191)->nullable();
            $table->string('statement_key', 191)->nullable();
            $table->string('line_key', 191)->nullable();
            $table->unsignedBigInteger('order_id')->nullable();
            $table->string('awb', 191)->nullable();
            $table->string('provider_shipment_id', 191)->nullable();
            $table->string('order_number', 191)->nullable();
            $table->string('previous_match_status', 32)->nullable();
            $table->unsignedBigInteger('previous_order_id')->nullable();
            $table->string('previous_match_method', 32)->nullable();
            $table->string('provider_code', 32)->nullable();
            $table->string('mode', 16)->nullable();
            $table->string('account_code', 64)->nullable();
            $table->date('period_start')->nullable();
            $table->date('period_end')->nullable();
            $table->string('new_match_status', 32);
            $table->string('match_method', 32);
            $table->text('reason');
            $table->json('metadata')->nullable();
            $table->timestamps();

            // Actor deletion must keep the evidence row and rely on the name
            // snapshot (legacy 2026_11_24_000004).
            $table->foreign('actor_id', 'fk_cod_audit_actor_nullable')->references('id')->on('users')->nullOnDelete();
            $table->index(['statement_id', 'created_at'], 'idx_cod_settlement_match_audit_stmt');
        });

        Schema::create('settlement_import_files', function (Blueprint $table) {
            $table->id();
            $table->string('statement_key', 191);
            $table->string('provider_code', 32);
            $table->string('mode', 16);
            $table->string('account_code', 64);
            $table->string('original_name', 191);
            $table->string('disk', 32);
            $table->string('path', 255);
            $table->char('file_hash', 64);
            $table->string('mime_type', 64);
            $table->unsignedBigInteger('size_bytes');
            $table->string('parser_class', 191);
            $table->string('parser_version', 32);
            $table->unsignedInteger('parsed_line_count')->default(0);
            $table->json('malformed_rows');
            $table->timestamps();

            $table->unique(
                ['provider_code', 'mode', 'account_code', 'statement_key', 'file_hash'],
                'uq_settlement_import_file_identity'
            );
            $table->unique(['disk', 'path'], 'uq_settlement_import_file_path');
            $table->index(['provider_code', 'mode', 'account_code'], 'idx_settlement_import_file_scope');
        });

        Schema::create('shipment_cod_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('statement_id')->nullable()->constrained('cod_settlement_statements')->nullOnDelete();
            $table->unsignedBigInteger('order_id');
            $table->char('currency_code', 3);
            $table->unsignedTinyInteger('decimal_places');
            $table->bigInteger('original_collectible_minor');
            $table->bigInteger('old_collectible_minor');
            $table->bigInteger('new_collectible_minor');
            $table->string('reason', 255);
            $table->foreignId('actor_id')->constrained('users');
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->string('status', 32)->default('pending_approval');
            $table->string('idempotency_key', 191);
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique('idempotency_key', 'uq_shipment_cod_adjustment_idempotency');
            $table->index(['order_id', 'status'], 'idx_shipment_cod_adjustment_order_status');
            $table->index(['statement_id', 'status'], 'idx_shipment_cod_adjustment_statement');
        });

        // Non-unique: order_number is not a database-unique business key.
        // Ambiguity is detected in the service; this index only bounds scans.
        Schema::table('orders', function (Blueprint $table) {
            $table->index('order_number', 'idx_orders_order_number');
        });

        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement(
                'ALTER TABLE cod_settlement_lines ADD CONSTRAINT chk_cod_line_match_order '
                ."CHECK (order_id IS NOT NULL OR match_status = 'unmatched')"
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('shipment_cod_adjustments');
        Schema::dropIfExists('settlement_import_files');
        Schema::dropIfExists('cod_settlement_match_audits');
        Schema::dropIfExists('cod_settlement_lines');
        Schema::dropIfExists('cod_settlement_statements');
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex('idx_orders_order_number');
        });
    }
};
