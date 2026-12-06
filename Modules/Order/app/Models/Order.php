<?php

declare(strict_types=1);

namespace Modules\Order\Models;

use App\Models\DigitalEntitlement;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use Modules\Geo\Models\Country;
use Modules\Geo\Models\Governorate;
use Modules\Invoice\Models\Invoice;
use Modules\Order\Services\OrderFlowService;
use Modules\Shipping\Models\PickupLocation;
use Modules\Users\Models\User;
use RuntimeException;

/**
 * Order — parity port of the legacy Marvel\Database\Models\Order.
 *
 * @property int $id
 * @property int|null $parent_id
 * @property string $order_number
 * @property int|null $user_id
 * @property int|null $guest_id
 * @property int|null $governorate_id
 * @property int|null $origin_country_id
 * @property int|null $destination_country_id
 * @property string|null $customs_reference
 * @property string|null $name
 * @property string|null $user_phone
 * @property string|null $user_email
 * @property array<string, mixed>|null $address
 * @property string|null $notes
 * @property string $shipping_method
 * @property string $shipping_type
 * @property int $flow_id
 * @property int $current_status_id
 * @property string $fulfillment_type
 * @property string|null $payment_method
 * @property string|null $payment_gateway
 * @property string $status
 * @property string|null $order_status
 * @property string|null $payment_status
 * @property string|null $fulfillment_status
 * @property string|null $shipment_status
 * @property string|null $tracking_number
 * @property string|null $courier_name
 * @property Carbon|null $estimated_delivery_at
 * @property Carbon|null $actual_delivery_at
 * @property string|null $cancellation_reason
 * @property string|null $cancellation_trigger
 * @property bool $coupon_consumed
 * @property bool $promotion_consumed
 * @property Carbon|null $paid_at
 * @property Carbon|null $completed_at
 * @property Carbon|null $cancelled_at
 * @property float $price
 * @property float $total_price
 * @property string|null $currency_code
 * @property string|null $catalog_currency_code
 * @property string|null $base_currency_code
 * @property string|null $currency_rate
 * @property Carbon|null $currency_rate_date
 * @property float|null $converted_total_price
 * @property string|null $legacy_currency_status
 * @property float $shipping_price
 * @property float|null $cod_fee
 * @property array<string, mixed>|null $shipping_breakdown
 * @property float $fast_shipping_fee
 * @property string|null $coupon
 * @property float|null $coupon_discount
 * @property string|null $coupon_discount_type
 * @property float|null $coupon_discount_max_amount
 * @property int|null $promotion_id
 * @property string|null $promotion_code
 * @property string|null $promotion_type
 * @property float $promotion_discount
 * @property float|null $product_taxable_amount
 * @property float $product_tax_amount
 * @property float|null $order_tax_rate
 * @property float|null $order_taxable_amount
 * @property float $order_tax_amount
 * @property Carbon|null $expected_delivery_at
 * @property int|null $pickup_location_id
 * @property string|null $pickup_location_name
 * @property string|null $pickup_location_address
 * @property string|null $pickup_location_phone
 * @property string|null $pickup_location_coordinates
 * @property string $inventory_state
 * @property Carbon|null $inventory_reserved_at
 * @property Carbon|null $reservation_expires_at
 * @property Carbon|null $inventory_state_restored_at
 * @property Carbon|null $inventory_restored_at
 * @property string|null $guest_tracking_token_hash
 * @property Carbon|null $guest_tracking_revoked_at
 * @property string|null $guest_cancellation_token_hash
 * @property Carbon|null $guest_cancellation_token_used_at
 * @property Carbon|null $guest_cancellation_token_expires_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read User|null $user
 * @property-read Governorate|null $governorate
 * @property-read Country|null $originCountry
 * @property-read Country|null $destinationCountry
 * @property-read OrderFlow|null $flow
 * @property-read OrderStatus|null $currentStatus
 * @property-read PickupLocation|null $pickupLocation
 * @property-read Collection<int, OrderProduct> $orderItems
 * @property-read Collection<int, Transaction> $transactions
 * @property-read Collection<int, OrderFlowValue> $flowValues
 * @property-read Collection<int, OrderStatusHistory> $statusHistory
 * @property-read Collection<int, Order> $children
 */
class Order extends Model
{
    use SoftDeletes;

    public const ORDER_STATUS_PENDING = 'pending';

    public const ORDER_STATUS_PROCESSING = 'processing';

    public const ORDER_STATUS_COMPLETED = 'completed';

    public const ORDER_STATUS_CANCELLED = 'cancelled';

    public const ORDER_STATUS_DELIVERED = 'delivered';

    /** Order-owned inventory reservation states: none->active, active->committed|released, committed->restored. */
    public const INVENTORY_STATE_NONE = 'none';

    public const INVENTORY_STATE_ACTIVE = 'active';

    public const INVENTORY_STATE_RELEASED = 'released';

    public const INVENTORY_STATE_COMMITTED = 'committed';

    public const INVENTORY_STATE_RESTORED = 'restored';

    public const PAYMENT_STATUS_PENDING = 'payment-pending';

    public const PAYMENT_STATUS_SUCCESS = 'payment-success';

    public const PAYMENT_STATUS_FAILED = 'payment-failed';

    public const PAYMENT_STATUS_REFUNDED = 'payment-refunded';

    public const FULFILLMENT_STATUS_PENDING = 'pending';

    public const FULFILLMENT_STATUS_PROCESSING = 'processing';

    public const FULFILLMENT_STATUS_READY_FOR_PICKUP = 'ready_for_pickup';

    public const FULFILLMENT_STATUS_OUT_FOR_DELIVERY = 'out_for_delivery';

    public const FULFILLMENT_STATUS_DELIVERED = 'delivered';

    public const FULFILLMENT_STATUS_CANCELLED = 'cancelled';

    public const SHIPMENT_STATUS_PENDING = 'pending';

    public const SHIPMENT_STATUS_LABEL_CREATED = 'label_created';

    public const SHIPMENT_STATUS_PICKED_UP = 'picked_up';

    public const SHIPMENT_STATUS_IN_TRANSIT = 'in_transit';

    public const SHIPMENT_STATUS_OUT_FOR_DELIVERY = 'out_for_delivery';

    public const SHIPMENT_STATUS_DELIVERED = 'delivered';

    public const SHIPMENT_STATUS_FAILED_DELIVERY = 'failed_delivery';

    public const SHIPMENT_STATUS_RETURNED = 'returned';

    public const SHIPMENT_STATUS_CANCELLED = 'cancelled';

    public const CANCELLATION_REASON_PAYMENT_FAILED = 'payment_failed';

    public const CANCELLATION_REASON_CUSTOMER_REQUEST = 'customer_request';

    public const CANCELLATION_REASON_OUT_OF_STOCK = 'out_of_stock';

    public const CANCELLATION_REASON_FRAUD_DETECTED = 'fraud_detected';

    public const CANCELLATION_REASON_DUPLICATE_ORDER = 'duplicate_order';

    public const CANCELLATION_REASON_OTHER = 'other';

    protected $table = 'orders';

    /** @var list<string> */
    protected $fillable = [
        'order_number',
        'user_id',
        'guest_id',
        'governorate_id',
        'name',
        'user_phone',
        'user_email',
        'address',
        'notes',
        'origin_country_id',
        'destination_country_id',
        'customs_reference',
        'shipping_method',
        'shipping_type',
        'flow_id',
        'current_status_id',
        'expected_delivery_at',
        'fast_shipping_fee',
        'cod_fee',
        'shipping_breakdown',
        'fulfillment_type',
        'payment_method',
        'payment_gateway',
        'pickup_location_id',
        'parent_id',
        'pickup_location_name',
        'pickup_location_address',
        'pickup_location_phone',
        'pickup_location_coordinates',
        'price',
        'shipping_price',
        'total_price',
        'currency_code',
        'base_currency_code',
        'catalog_currency_code',
        'currency_rate',
        'currency_rate_date',
        'converted_total_price',
        'legacy_currency_status',
        'coupon',
        'coupon_discount',
        'coupon_discount_type',
        'coupon_discount_max_amount',
        'promotion_id',
        'promotion_code',
        'promotion_type',
        'promotion_discount',
        'product_taxable_amount',
        'product_tax_amount',
        'order_tax_rate',
        'order_taxable_amount',
        'order_tax_amount',
        'status',
        'payment_status',
        'fulfillment_status',
        'inventory_state',
        'inventory_reserved_at',
        'reservation_expires_at',
        'inventory_state_restored_at',
        'coupon_consumed',
        'promotion_consumed',
        'paid_at',
        'completed_at',
        'cancelled_at',
        'cancellation_reason',
        'cancellation_trigger',
        'shipment_status',
        'tracking_number',
        'courier_name',
        'estimated_delivery_at',
        'actual_delivery_at',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'address' => 'array',
        'expected_delivery_at' => 'datetime',
        'price' => 'float',
        'shipping_price' => 'float',
        'total_price' => 'float',
        'converted_total_price' => 'float',
        'currency_rate' => 'string',
        'currency_rate_date' => 'date',
        'fast_shipping_fee' => 'float',
        'cod_fee' => 'float',
        'shipping_breakdown' => 'array',
        'coupon_consumed' => 'boolean',
        'promotion_consumed' => 'boolean',
        'paid_at' => 'datetime',
        'completed_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'inventory_reserved_at' => 'datetime',
        'reservation_expires_at' => 'datetime',
        'inventory_state_restored_at' => 'datetime',
        'guest_tracking_revoked_at' => 'datetime',
        'guest_cancellation_token_used_at' => 'datetime',
        'guest_cancellation_token_expires_at' => 'datetime',
        'product_taxable_amount' => 'float',
        'product_tax_amount' => 'float',
        'order_tax_rate' => 'float',
        'order_taxable_amount' => 'float',
        'order_tax_amount' => 'float',
        'estimated_delivery_at' => 'datetime',
        'actual_delivery_at' => 'datetime',
    ];

    /** @var list<string> */
    protected $hidden = [
        'deleted_at',
        'guest_tracking_token_hash',
        'guest_cancellation_token_hash',
    ];

    protected static function boot(): void
    {
        parent::boot();

        static::addGlobalScope('order', function (Builder $builder): void {
            $builder->orderBy('created_at', 'desc');
        });

        // Creation backstop: every order carries its assigned flow, whichever path wrote it.
        // The authority stays OrderFlowService — this hook only delegates to its resolution.
        static::creating(function (self $order): void {
            if ($order->flow_id) {
                return;
            }

            $flow = app(OrderFlowService::class)->resolveFlowForShippingType($order->shipping_type);

            $statusId = OrderStatus::query()->where('code', $order->status ?: 'pending')->value('id');

            if ($statusId === null) {
                throw new RuntimeException(__('checkout.flow_statuses_unknown'));
            }

            $order->forceFill([
                'shipping_type' => $flow->shipping_type,
                'flow_id' => $flow->id,
                'current_status_id' => $statusId,
            ]);
        });

        static::saving(function (self $order): void {
            if ($order->cod_fee !== null) {
                throw new InvalidArgumentException('orders.cod_fee is disabled.');
            }

            $raw = $order->getAttributes()['shipping_breakdown'] ?? null;

            if ($raw === null) {
                return;
            }

            if (is_string($raw)) {
                $raw = json_decode($raw, true);
            }

            if (! is_array($raw)) {
                throw new InvalidArgumentException('shipping_breakdown must be an object.');
            }
        });

        // Order-number backstop: derive ORD-%08d for rows created without one. Reads the RAW
        // attribute, because the accessor derives a value for a NULL column.
        static::created(function (self $order): void {
            $rawNumber = $order->getAttributes()['order_number'] ?? null;

            if (! empty($rawNumber)) {
                return;
            }

            $order->setAttribute('order_number', self::formatOrderNumber((int) $order->id));
            self::query()->whereKey($order->id)->update(['order_number' => $order->order_number]);
        });
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Governorate, $this> */
    public function governorate(): BelongsTo
    {
        return $this->belongsTo(Governorate::class);
    }

    /** @return BelongsTo<Country, $this> */
    public function originCountry(): BelongsTo
    {
        return $this->belongsTo(Country::class, 'origin_country_id');
    }

    /** @return BelongsTo<Country, $this> */
    public function destinationCountry(): BelongsTo
    {
        return $this->belongsTo(Country::class, 'destination_country_id');
    }

    /** @return HasMany<OrderFlowValue, $this> */
    public function flowValues(): HasMany
    {
        return $this->hasMany(OrderFlowValue::class, 'order_id');
    }

    /** @return HasMany<OrderProduct, $this> */
    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderProduct::class);
    }

    /** @return HasMany<Transaction, $this> */
    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    /** @return BelongsTo<PickupLocation, $this> */
    /**
     * @return HasMany<DigitalEntitlement, $this>
     */
    public function digitalEntitlements(): HasMany
    {
        return $this->hasMany(DigitalEntitlement::class, 'order_id');
    }

    /**
     * @return HasMany<Invoice, $this>
     */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class, 'order_id');
    }

    /**
     * @return HasOne<Invoice, $this>
     */
    public function latestInvoice(): HasOne
    {
        return $this->hasOne(Invoice::class, 'order_id')->latestOfMany();
    }

    public function pickupLocation(): BelongsTo
    {
        return $this->belongsTo(PickupLocation::class, 'pickup_location_id');
    }

    /** @return HasMany<Order, $this> */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /** @return HasMany<OrderStatusHistory, $this> */
    public function statusHistory(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class, 'order_id')->orderBy('changed_at', 'desc');
    }

    /** Configurable flow assignment; orders.status stays the backward-compatible mirror of currentStatus. */
    /** @return BelongsTo<OrderFlow, $this> */
    public function flow(): BelongsTo
    {
        return $this->belongsTo(OrderFlow::class, 'flow_id');
    }

    /** @return BelongsTo<OrderStatus, $this> */
    public function currentStatus(): BelongsTo
    {
        return $this->belongsTo(OrderStatus::class, 'current_status_id');
    }

    /**
     * Record a status change in the immutable order_status_history table.
     *
     * @param  array<string, mixed>|null  $metadata
     */
    public function recordStatusChange(
        ?string $oldStatus,
        string $newStatus,
        ?int $changedBy = null,
        string $changedByType = 'user',
        ?string $notes = null,
        ?array $metadata = null,
        ?string $oldPaymentStatus = null,
        ?string $newPaymentStatus = null,
        ?string $oldFulfillmentStatus = null,
        ?string $newFulfillmentStatus = null
    ): OrderStatusHistory {
        return OrderStatusHistory::create([
            'order_id' => $this->getKey(),
            'old_status' => $oldStatus,
            'new_status' => $newStatus,
            'old_payment_status' => $oldPaymentStatus ?? $this->getOriginal('payment_status'),
            'new_payment_status' => $newPaymentStatus ?? $this->payment_status,
            'old_fulfillment_status' => $oldFulfillmentStatus ?? $this->getOriginal('fulfillment_status'),
            'new_fulfillment_status' => $newFulfillmentStatus ?? $this->fulfillment_status,
            'changed_by' => $changedBy ?? (auth()->check() ? auth()->id() : null),
            'changed_by_type' => $changedByType,
            'notes' => $notes,
            'metadata' => $metadata,
            'changed_at' => now(),
        ]);
    }

    public function scopeForUser(Builder $query, int $userId): Builder
    {
        return $query->where('user_id', $userId);
    }

    public function scopeScheduled(Builder $query): Builder
    {
        return $query->where('shipping_method', 'SCHEDULED');
    }

    public function scopeFast(Builder $query): Builder
    {
        return $query->where('shipping_method', 'FAST');
    }

    public function scopeDelivery(Builder $query): Builder
    {
        return $query->where('fulfillment_type', 'delivery');
    }

    public function scopePickup(Builder $query): Builder
    {
        return $query->where('fulfillment_type', 'pickup');
    }

    public function getOrderNumberAttribute(): string
    {
        if (array_key_exists('order_number', $this->attributes) && $this->attributes['order_number'] !== null) {
            return (string) $this->attributes['order_number'];
        }

        return self::formatOrderNumber((int) $this->id);
    }

    /** The ONE order-number format: ORD- plus the zero-padded row id. */
    public static function formatOrderNumber(int $id): string
    {
        return 'ORD-'.str_pad((string) $id, 8, '0', STR_PAD_LEFT);
    }

    public function getPaymentStatusAttribute(): ?string
    {
        if (array_key_exists('payment_status', $this->attributes) && $this->attributes['payment_status'] !== null) {
            return (string) $this->attributes['payment_status'];
        }

        $latestTransaction = $this->transactions()->latest()->first();

        if ($latestTransaction) {
            return match ($latestTransaction->status) {
                'paid' => self::PAYMENT_STATUS_SUCCESS,
                'failed' => self::PAYMENT_STATUS_FAILED,
                default => self::PAYMENT_STATUS_PENDING,
            };
        }

        return match ($this->status) {
            'completed', 'delivered' => self::PAYMENT_STATUS_SUCCESS,
            'cancelled' => self::PAYMENT_STATUS_FAILED,
            default => self::PAYMENT_STATUS_PENDING,
        };
    }
}
