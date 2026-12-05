<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Parity port of legacy database/migrations/2026_06_01_135945_create_sections_table.php.
// Legacy follow-up migrations 2026_06_17_000008/000011 (the dropped unique index on
// sections.type and the removed section_settings table) are squashed away: v2 starts
// fresh, so the final legacy schema is created directly.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sections', function (Blueprint $table) {
            $table->id();
            $table->string('type');
            $table->string('title');
            $table->integer('order');
            $table->string('endpoint');
            $table->foreignId('content_page_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->boolean('title_visible')->default(true);
            $table->json('setting')->nullable();
            $table->index('content_page_id');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sections');
    }
};
