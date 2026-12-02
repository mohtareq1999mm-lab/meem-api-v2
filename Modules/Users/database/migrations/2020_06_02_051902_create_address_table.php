<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Final legacy `address` schema.
 * Sources: create_marvel_tables lines 371-379, add_governorate_id_to_address_table (2026_09_28_000001).
 * Deviation: `governorate_id` has no foreign key yet (the governorates table belongs to a later module).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('address', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->json('address');
            $table->json('location')->nullable();
            $table->unsignedBigInteger('customer_id');
            $table->foreign('customer_id')->references('id')->on('users');
            $table->unsignedBigInteger('governorate_id')->nullable();
            $table->timestamps();
            $table->index(['customer_id', 'governorate_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('address');
    }
};
