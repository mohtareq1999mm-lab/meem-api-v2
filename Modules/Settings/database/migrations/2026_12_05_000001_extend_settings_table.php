<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Extends the minimal settings table of the Currency module (deviation S9) with the full legacy
// schema: packages/marvel/database/migrations/2020_06_02_051901_create_marvel_tables.php lines 381-404
// plus the tax columns of legacy 2026_09_09_000001_simplify_tax_to_direct_rates.php lines 39-47.
// Deviation: `site_name` is nullable (legacy NOT NULL) because the Currency module already creates
// settings rows with only `options`; see docs/specs/cms/tickets/ST1-settings.md.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('settings', function (Blueprint $table) {
            $table->string('site_name')->nullable();
            $table->text('site_desc')->nullable();
            $table->text('meta_desc')->nullable();
            $table->string('site_copy_right')->nullable();
            $table->string('logo')->nullable();
            $table->string('footer_logo')->nullable();
            $table->string('favicon')->nullable();
            $table->string('site_email')->nullable();
            $table->string('email_support')->nullable();
            $table->string('facebook')->nullable();
            $table->string('instagram')->nullable();
            $table->string('linkedin')->nullable();
            $table->string('promotion_video_url')->nullable();
            $table->string('youtube')->nullable();
            $table->string('tiktok')->nullable();
            $table->string('snapchat')->nullable();
            $table->string('phone')->nullable();
            $table->decimal('minimum_order_amount', 10, 2)->default(50);
            $table->boolean('fast_shipping_page_publish')->default(true);
            $table->boolean('order_tax_enabled')->default(false);
            $table->decimal('order_tax_rate', 6, 3)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('settings', function (Blueprint $table) {
            $table->dropColumn([
                'site_name', 'site_desc', 'meta_desc', 'site_copy_right', 'logo', 'footer_logo', 'favicon',
                'site_email', 'email_support', 'facebook', 'instagram', 'linkedin', 'promotion_video_url',
                'youtube', 'tiktok', 'snapchat', 'phone', 'minimum_order_amount', 'fast_shipping_page_publish',
                'order_tax_enabled', 'order_tax_rate',
            ]);
        });
    }
};
