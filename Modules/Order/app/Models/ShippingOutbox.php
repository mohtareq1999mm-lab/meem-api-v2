<?php

declare(strict_types=1);

namespace Modules\Order\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Modules\Order\Enums\Shipping\ShippingOutboxStatus;

/**
 * Parity port of legacy app/Models/Shipping/ShippingOutbox.php.
 *
 * The durable shipping outbox: payloads are identifier references only, and the row is the single
 * authority for retry state (attempts, lease timestamps, unknown-result escalation).
 *
 * @property int $id
 * @property string $operation
 * @property string $aggregate_type
 * @property string $aggregate_id
 * @property string $idempotency_key
 * @property string|null $authorized_request_id
 * @property string|null $provider_code
 * @property string|null $provider_mode
 * @property array<string,mixed>|null $payload
 * @property array<string,mixed>|null $result
 * @property ShippingOutboxStatus $status
 * @property int $attempts
 * @property Carbon|null $available_at
 * @property Carbon|null $processing_started_at
 * @property Carbon|null $dispatch_started_at
 * @property Carbon|null $processed_at
 * @property string|null $last_error
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class ShippingOutbox extends Model
{
    protected $table = 'shipping_outbox';

    protected $fillable = [
        'operation',
        'aggregate_type',
        'aggregate_id',
        'idempotency_key',
        'authorized_request_id',
        'provider_code',
        'provider_mode',
        'payload',
        'result',
        'status',
        'attempts',
        'available_at',
        'processing_started_at',
        'dispatch_started_at',
        'processed_at',
        'last_error',
    ];

    protected $casts = [
        'payload' => 'array',
        'result' => 'array',
        'status' => ShippingOutboxStatus::class,
        'attempts' => 'integer',
        'available_at' => 'datetime',
        'processing_started_at' => 'datetime',
        'dispatch_started_at' => 'datetime',
        'processed_at' => 'datetime',
    ];
}
