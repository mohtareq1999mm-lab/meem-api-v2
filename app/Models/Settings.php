<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// Parity port of Marvel\Database\Models\Settings, reduced to what the currency
// services read (the `options` bag, which carries base_currency_code).
// Deviation S9: media, translations and the site fields arrive with the settings
// module, which owns the full table; this model exists so the currency port does
// not invent a settings dependency it cannot satisfy.
class Settings extends Model
{
    protected $table = 'settings';

    public $fillable = [
        'options',
    ];

    protected $casts = [
        'options' => 'array',
    ];
}
