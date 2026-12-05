<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Modules\Access\Database\Seeders\PermissionSeeder;
use Modules\Cms\Database\Seeders\StaticPageSeeder;
use Modules\Users\Models\User;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // Parity port of legacy database/seeders/DatabaseSeeder.php lines 22-28: the
        // permission and role baseline runs first. The other legacy baseline seeders
        // (settings, payment gateways, currencies) belong to modules that do not exist yet.
        $this->call([
            PermissionSeeder::class,
            StaticPageSeeder::class,
        ]);

        // User::factory(10)->create();

        User::factory()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);
    }
}
