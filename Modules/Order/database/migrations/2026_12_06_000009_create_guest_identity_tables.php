<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * B8h1: the guest identity foundation.
 *
 * Ported from legacy 2026_11_11_000001_create_guest_checkout_schema.php (the guest_identities and
 * guest_idempotency_keys tables plus the carts guest columns) and 2026_11_16_000001 (the mobile Bearer
 * credential). The orders guest columns and the one-pending-order-per-guest index already exist from B8c
 * (2026_12_06_000007), exactly as that ticket recorded.
 *
 * Ownership model:
 *  - guest_identities is the server-managed guest credential (hash only, two transports).
 *  - carts.guest_id owns exactly one active guest cart (UNIQUE, NULLs allowed so authenticated carts are
 *    untouched); carts.guest_expires_at is the guest retention deadline.
 *  - guest_idempotency_keys is the durable anti-double-submit guard scoped to (guest, scope, key).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('guest_identities', function (Blueprint $table): void {
            $table->id();
            // SHA-256 HMAC of the raw browser token. Raw value never stored.
            $table->char('token_hash', 64)->unique('uq_guest_identities_token_hash');
            // Domain-separated HMAC of the mobile Bearer token (2026_11_16_000001).
            $table->char('mobile_token_hash', 64)->nullable()->unique('uq_guest_identities_mobile_token');
            $table->timestamp('expires_at');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->index('expires_at', 'idx_guest_identities_expires_at');
        });

        Schema::create('guest_idempotency_keys', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('guest_id')->constrained('guest_identities')->cascadeOnDelete();
            $table->string('scope', 40);
            $table->string('idempotency_key', 191);
            $table->char('request_hash', 64);
            $table->string('status', 20)->default('processing');
            $table->unsignedBigInteger('order_id')->nullable();
            $table->json('response')->nullable();
            $table->timestamp('claimed_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->unique(['guest_id', 'scope', 'idempotency_key'], 'uq_guest_idempotency_scope_key');
            $table->index('expires_at', 'idx_guest_idempotency_expires_at');
            $table->index('order_id', 'idx_guest_idempotency_order_id');
        });

        Schema::table('carts', function (Blueprint $table): void {
            $table->unsignedBigInteger('guest_id')->nullable()->after('user_id');
            $table->foreign('guest_id')->references('id')->on('guest_identities')->nullOnDelete();
            // One cart per guest. MySQL/PostgreSQL allow many NULLs, so authenticated carts keep UNIQUE(user_id).
            $table->unique('guest_id', 'uq_carts_guest_id');
            $table->index(['guest_id', 'status'], 'idx_carts_guest_status');

            // Retention deadline for guest carts only (7 days of inactivity by default). The legacy
            // expires_at column stays the abandoned-cart activity window for authenticated carts.
            $table->timestamp('guest_expires_at')->nullable()->after('expires_at');
            $table->index('guest_expires_at', 'idx_carts_guest_expires_at');
        });
    }

    public function down(): void
    {
        Schema::table('carts', function (Blueprint $table): void {
            $table->dropIndex('idx_carts_guest_expires_at');
            $table->dropColumn('guest_expires_at');
            $table->dropForeign(['guest_id']);
            $table->dropUnique('uq_carts_guest_id');
            $table->dropIndex('idx_carts_guest_status');
            $table->dropColumn('guest_id');
        });

        Schema::dropIfExists('guest_idempotency_keys');
        Schema::dropIfExists('guest_identities');
    }
};
