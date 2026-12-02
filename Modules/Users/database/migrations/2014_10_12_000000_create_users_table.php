<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Final legacy `users` schema in one migration.
 * Sources: create_users_table (2014_10_12_000000), make_users_email_nullable (2026_09_06_114430),
 * add_warehouse_to_users (2026_09_23_000007), add_candidate_selection_indexes (2026_09_22_100006, users part).
 * Deviation: `warehouse_id` has no foreign key yet (the warehouses table belongs to a later module).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->nullable()->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->rememberToken();
            $table->string('type')->default('user');
            $table->boolean('is_active')->default(true);
            $table->string('phone_number')->nullable()->unique();
            $table->timestamps();
            $table->softDeletes();
            $table->unsignedBigInteger('warehouse_id')->nullable();
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('users');
    }
};
