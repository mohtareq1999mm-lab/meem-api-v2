<?php

namespace Modules\Cms\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Cms\Enums\StaticPageIdentifier;
use Modules\Cms\Models\StaticPage;

// Parity port of legacy database/seeders/StaticPageSeeder.php. firstOrCreate, so a re-run
// never overwrites admin edits; sections are intentionally not seeded.
class StaticPageSeeder extends Seeder
{
    public function run(): void
    {
        $pages = [
            StaticPageIdentifier::ABOUT_US => ['en' => 'About Us', 'ar' => 'من نحن'],
            StaticPageIdentifier::TERMS_AND_CONDITIONS => ['en' => 'Terms and Conditions', 'ar' => 'الشروط والأحكام'],
            StaticPageIdentifier::PRIVACY_POLICY => ['en' => 'Privacy Policy', 'ar' => 'سياسة الخصوصية'],
        ];

        foreach ($pages as $slug => $titles) {
            StaticPage::firstOrCreate(['slug' => $slug], [
                'title' => ['en' => $titles['en'], 'ar' => $titles['ar']],
                'is_active' => true,
            ]);
        }
    }
}
