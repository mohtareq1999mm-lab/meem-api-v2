<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Parity port of the legacy categories schema: the table block in
// packages/marvel/database/migrations/2020_06_02_051901_create_marvel_tables.php,
// plus the later add_level (2026_05_18_000001) and add_active_nav
// (database/migrations/2026_11_09_000001) migrations folded in.
// Deviation S5: the category_product pivot is not created until K6.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('slug');
            $table->text('details')->nullable();
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->foreign('parent_id')->references('id')->on('categories')->restrictOnDelete();
            $table->boolean('status')->default(true);
            $table->boolean('is_featured')->default(false);
            $table->boolean('active_nav')->default(false)->index();
            $table->unsignedSmallInteger('level')->default(1)->index();
            $table->timestamps();
            $table->softDeletes();

            $table->index('name');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('categories');
    }
};
