<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// K6c2: the import jobs stamp one run_uuid per attempt so a stale deferred
// finalizer cannot terminalize a newer run (legacy imports table column).

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('imports', function (Blueprint $table) {
            $table->string('run_uuid')->nullable()->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('imports', function (Blueprint $table) {
            $table->dropColumn('run_uuid');
        });
    }
};
