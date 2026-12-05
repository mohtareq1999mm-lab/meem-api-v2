<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Parity port of legacy 2026_08_18_000002_create_static_sections_table plus the later
// 2026_09_14_000001 migration that added type, config and is_active (squashed: v2 starts
// fresh, so the backfill of old rows is not needed).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('static_sections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('static_page_id')->constrained('static_pages')->cascadeOnDelete();
            $table->string('type')->default('text');
            $table->json('title');
            $table->json('content')->nullable();
            $table->json('config')->nullable();
            $table->boolean('is_active')->default(true);
            $table->integer('order')->default(1);
            $table->timestamps();
            $table->index('static_page_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('static_sections');
    }
};
