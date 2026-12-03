<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Parity port of the legacy `social_login_codes` table
// (legacy database/migrations/2026_08_03_000002_create_social_login_codes_table.php).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('social_login_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('code', 64)->unique();
            $table->timestamp('expires_at');
            $table->boolean('used')->default(false);
            $table->timestamp('used_at')->nullable();
            $table->timestamps();

            $table->index('expires_at');
            $table->index(['code', 'used']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('social_login_codes');
    }
};
