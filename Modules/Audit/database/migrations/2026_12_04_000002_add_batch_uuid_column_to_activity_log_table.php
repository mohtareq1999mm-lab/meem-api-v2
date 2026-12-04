<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Parity port of legacy database/migrations/2026_07_05_080104_add_batch_uuid_column_to_activity_log_table.php.
// ActivityAuditService::recordBatch writes batch_uuid; the v2 audit table was created without it,
// so K6a (the first batch-audit caller) adds it here.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activity_log', function (Blueprint $table) {
            $table->uuid('batch_uuid')->nullable()->after('properties');
        });
    }

    public function down(): void
    {
        Schema::table('activity_log', function (Blueprint $table) {
            $table->dropColumn('batch_uuid');
        });
    }
};
