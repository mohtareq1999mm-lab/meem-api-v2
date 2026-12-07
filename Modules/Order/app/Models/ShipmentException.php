<?php

declare(strict_types=1);

namespace Modules\Order\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * #151: internal operational exception. Resolution is a separate workflow and
 * never rewrites shipment or timeline history.
 *
 * @property int $id
 * @property int|null $shipment_id
 * @property int|null $provider_event_id
 * @property string $type
 * @property string $severity
 * @property string $status
 * @property string|null $notes
 * @property int|null $owner_id
 * @property string|null $owner_team
 * @property Carbon|null $sla_due_at
 * @property Carbon $opened_at
 * @property Carbon|null $resolved_at
 * @property int|null $resolved_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Shipment|null $shipment
 * @property-read ShippingProviderEvent|null $providerEvent
 */
class ShipmentException extends Model
{
    protected $table = 'shipment_exceptions';

    protected $fillable = [
        'shipment_id',
        'provider_event_id',
        'type',
        'severity',
        'status',
        'notes',
        'owner_id',
        'owner_team',
        'sla_due_at',
        'opened_at',
        'resolved_at',
        'resolved_by',
    ];

    /** @var array<string,string> */
    protected $casts = [
        'sla_due_at' => 'datetime',
        'opened_at' => 'datetime',
        'resolved_at' => 'datetime',
    ];

    public function shipment(): BelongsTo
    {
        return $this->belongsTo(Shipment::class);
    }

    public function providerEvent(): BelongsTo
    {
        return $this->belongsTo(ShippingProviderEvent::class, 'provider_event_id');
    }
}
