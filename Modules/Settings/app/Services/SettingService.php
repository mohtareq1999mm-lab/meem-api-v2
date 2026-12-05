<?php

namespace Modules\Settings\Services;

use App\Models\Settings;

// Parity port of App\Services\General\SettingService
// (legacy app/Services/General/SettingService.php, all lines).
class SettingService
{
    public function getSetting(): ?Settings
    {
        return Settings::first();
    }
}
