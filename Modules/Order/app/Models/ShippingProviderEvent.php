<?php

declare(strict_types=1);

namespace Modules\Order\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * #151: processed provider-event evidence with no timeline-write authority.
 *
 * #175: identity and payload snapshots are restored on Eloquent updates. The
 * legacy MySQL BEFORE UPDATE trigger is replaced by this model guard, which
 * works on every driver the app runs on.
 *
 * @property int $id
 * @property int $webhook_event_id
 * @property int|null $shipment_id
 * @property string $provider_code
 * @property string $mode
 * @property string $account_code
 * @property string $provider_event_key
 * @property string|null $raw_status
 * @property Carbon|null $occurred_at
 * @property Carbon|null $received_at
 * @property string|null $ordering_key
 * @property string|null $mapping_version
 * @property string|null $mapped_status
 * @property string|null $exception_classification
 * @property string $payload_reference
 * @property string $payload_hash
 * @property Carbon|null $applied_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class ShippingProviderEvent extends Model
{
    protected $table = 'shipping_provider_events';

    protected $fillable = [
        'webhook_event_id',
        'shipment_id',
        'provider_code',
        'mode',
        'account_code',
        'provider_event_key',
        'raw_status',
        'occurred_at',
        'received_at',
        'ordering_key',
        'mapping_version',
        'mapped_status',
        'exception_classification',
        'payload_reference',
        'payload_hash',
        'applied_at',
    ];

    /** @var list<string> */
    private const SNAPSHOT_FIELDS = [
        'provider_code',
        'mode',
        'account_code',
        'provider_event_key',
        'raw_status',
        'occurred_at',
        'received_at',
        'ordering_key',
        'mapping_version',
        'payload_reference',
        'payload_hash',
    ];

    /** @var array<string,string> */
    protected $casts = [
        'occurred_at' => 'datetime',
        'received_at' => 'datetime',
        'applied_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(static function (self $event): void {
            foreach (self::SNAPSHOT_FIELDS as $field) {
                if ($event->isDirty($field)) {
                    $event->{$field} = $event->getOriginal($field);
                }
            }
        });
    }

    public function webhookEvent(): BelongsTo
    {
        return $this->belongsTo(ShippingWebhookEvent::class, 'webhook_event_id');
    }

    public function shipment(): BelongsTo
    {
        return $this->belongsTo(Shipment::class);
    }
}
