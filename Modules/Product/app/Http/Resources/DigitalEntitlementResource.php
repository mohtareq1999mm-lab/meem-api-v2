<?php

namespace Modules\Product\Http\Resources;

use App\Http\Resources\Resource;

// Parity port of Marvel\Http\Resources\DigitalEntitlementResource
// (legacy packages/marvel/src/Http/Resources/DigitalEntitlementResource.php lines 1-34).
// Deviation S40 (docs/specs/catalog/tickets/K6e-digital-entitlements.md): the `product` block is
// dropped with the orderItem relation, which the orders module owns. The order ids stay.
class DigitalEntitlementResource extends Resource
{
    public function toArray($request): array
    {
        return [
            'uuid' => $this->uuid,
            'status' => $this->status,
            'download_limit' => (int) $this->download_limit,
            'unlimited' => (int) $this->download_limit === 0,
            'download_count' => (int) $this->download_count,
            'delivered_at' => $this->delivered_at?->toIso8601String(),
            'revoked_at' => $this->revoked_at?->toIso8601String(),
            'expires_at' => $this->expires_at?->toIso8601String(),
            'order_id' => $this->order_id,
            'order_product_id' => $this->order_product_id,
            'user' => $this->whenLoaded('user', fn () => [
                'id' => $this->user?->id,
                'name' => $this->user?->name,
                'email' => $this->user?->email,
            ]),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
