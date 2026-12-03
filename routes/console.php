<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Parity port of legacy app/Console/Kernel.php lines 93-98.
Schedule::command('currency:sync-rates')
    ->everySixHours()
    ->timezone('UTC')
    ->withoutOverlapping(60)
    ->onOneServer()
    ->when(fn () => (bool) config('currency.exchange_api.enabled', false));
