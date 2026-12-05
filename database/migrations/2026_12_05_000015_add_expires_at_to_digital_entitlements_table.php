<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Parity port of legacy database/migrations/2026_08_24_120300_add_expires_at_to_digital_entitlements_table.php.

return new class extends Migration
{
    /**
     * Entitlement-level access expiration. Enforcement at access time belongs to
     * the storefront download path; NULL keeps today's behavior unchanged.
     */
    public function up(): void
    {
        Schema::table('digital_entitlements', function (Blueprint $table) {
            $table->timestamp('expires_at')->nullable()->after('revoked_at');
        });
    }

    public function down(): void
    {
        Schema::table('digital_entitlements', function (Blueprint $table) {
            $table->dropColumn('expires_at');
        });
    }
};
