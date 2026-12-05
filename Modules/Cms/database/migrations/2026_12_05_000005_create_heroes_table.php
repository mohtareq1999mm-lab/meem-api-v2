<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Parity port of legacy database/migrations/2026_11_08_000001_create_heroes_table.php (lines 8-67),
// including the guarded registration of the 'hero' section type. On a fresh v2 database
// section_types does not exist yet at this point, so the guard skips it; the M6 sections
// ticket owns registering the hero section type (deviation S3 in M3-heroes.md).
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('heroes')) {
            Schema::create('heroes', function (Blueprint $table) {
                $table->id();
                $table->string('type', 20)->default('image');
                $table->json('description')->nullable();
                $table->boolean('is_active')->default(true)->index();
                $table->timestamps();
            });
        }

        if (Schema::hasTable('section_types')) {
            $now = now();
            DB::table('section_types')->updateOrInsert(
                ['type' => 'hero'],
                ['updated_at' => $now, 'created_at' => $now]
            );

            if (Schema::hasTable('section_type_settings')) {
                $sectionTypeId = DB::table('section_types')->where('type', 'hero')->value('id');
                if ($sectionTypeId) {
                    DB::table('section_type_settings')->updateOrInsert(
                        ['section_type_id' => $sectionTypeId, 'setting_key' => 'front'],
                        [
                            'value' => json_encode(['autoplay' => true, 'loop' => true, 'muted' => true]),
                            'updated_at' => $now,
                            'created_at' => $now,
                        ]
                    );

                    DB::table('section_type_settings')->updateOrInsert(
                        ['section_type_id' => $sectionTypeId, 'setting_key' => 'back'],
                        [
                            'value' => json_encode([]),
                            'updated_at' => $now,
                            'created_at' => $now,
                        ]
                    );
                }
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('section_types')) {
            $sectionTypeId = DB::table('section_types')->where('type', 'hero')->value('id');
            if ($sectionTypeId && Schema::hasTable('section_type_settings')) {
                DB::table('section_type_settings')->where('section_type_id', $sectionTypeId)->delete();
            }
            DB::table('section_types')->where('type', 'hero')->delete();
        }

        Schema::dropIfExists('heroes');
    }
};
