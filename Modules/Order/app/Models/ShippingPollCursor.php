<?php

declare(strict_types=1);

namespace Modules\Order\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Parity port of legacy app/Models/Shipping/ShippingPollCursor.php (all lines).
 *
 * @property int $id
 * @property string $provider_code
 * @property string $mode
 * @property string $account_code
 * @property string|null $cursor
 * @property Carbon|null $last_polled_at
 * @property Carbon|null $last_success_at
 * @property string|null $last_error
 */
class ShippingPollCursor extends Model
{
    protected $table = 'shipping_poll_cursors';

    protected $fillable = [
        'provider_code',
        'mode',
        'account_code',
        'cursor',
        'last_polled_at',
        'last_success_at',
        'last_error',
    ];

    protected $casts = [
        'last_polled_at' => 'datetime',
        'last_success_at' => 'datetime',
    ];
}
