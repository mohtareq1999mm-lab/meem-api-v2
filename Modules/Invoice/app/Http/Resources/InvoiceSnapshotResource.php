<?php

declare(strict_types=1);

namespace Modules\Invoice\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Invoice\Models\Invoice;

/**
 * Parity port of legacy app/Http/Resources/Invoice/InvoiceSnapshotResource.php (all lines).
 *
 * Renders the immutable snapshot stored on the invoice, defensively: a snapshot written by an older schema
 * version still renders, with nulls where a key is missing.
 *
 * @mixin Invoice
 */
class InvoiceSnapshotResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $data = $this->data ?? [];

        return [
            'snapshot_version' => $data['snapshot_version'] ?? null,
            'snapshot_schema' => $data['snapshot_schema'] ?? null,
            'order' => $this->formatOrder((array) ($data['order'] ?? [])),
            'customer' => $this->formatCustomer((array) ($data['customer'] ?? [])),
            'billing_address' => $data['billing_address'] ?? null,
            'shipping_address' => $data['shipping_address'] ?? null,
            'fulfillment' => $this->formatFulfillment((array) ($data['fulfillment'] ?? [])),
            'pickup_location' => $data['pickup_location'] ?? null,
            'items' => $this->formatItems((array) ($data['items'] ?? [])),
            'pricing_breakdown' => $this->formatPricing((array) ($data['pricing_breakdown'] ?? [])),
            'payment' => $this->formatPayment((array) ($data['payment'] ?? [])),
            'metadata' => $data['metadata'] ?? null,
            'audit' => $this->formatAudit((array) ($data['audit'] ?? [])),
        ];
    }

    /**
     * @param  array<string, mixed>  $order
     * @return array<string, mixed>
     */
    private function formatOrder(array $order): array
    {
        return [
            'id' => $order['id'] ?? null,
            'order_number' => $order['order_number'] ?? null,
            'status' => $order['status'] ?? null,
            'payment_status' => $order['payment_status'] ?? null,
            'fulfillment_status' => $order['fulfillment_status'] ?? null,
        ];
    }

    /**
     * @param  array<string, mixed>  $customer
     * @return array<string, mixed>
     */
    private function formatCustomer(array $customer): array
    {
        return [
            'name' => $customer['name'] ?? null,
        ];
    }

    /**
     * @param  array<string, mixed>  $fulfillment
     * @return array<string, mixed>
     */
    private function formatFulfillment(array $fulfillment): array
    {
        return [
            'type' => $fulfillment['type'] ?? null,
            'shipping_method' => $fulfillment['shipping_method'] ?? null,
            'shipping_price' => round((float) ($fulfillment['shipping_price'] ?? 0), 2),
            'fast_shipping_fee' => round((float) ($fulfillment['fast_shipping_fee'] ?? 0), 2),
            'expected_delivery_at' => $fulfillment['expected_delivery_at'] ?? null,
        ];
    }

    /**
     * @param  array<int|string, mixed>  $items
     * @return array<int, array<string, mixed>>
     */
    private function formatItems(array $items): array
    {
        return array_map(fn ($item): array => [
            'product_name' => $item['product_name'] ?? null,
            'product_sku' => $item['product_sku'] ?? null,
            'attributes' => $item['attributes'] ?? null,
            'quantity' => (int) ($item['quantity'] ?? 0),
            'unit_price' => round((float) ($item['unit_price'] ?? 0), 2),
            'total_price' => round((float) ($item['total_price'] ?? 0), 2),
            'is_gift' => (bool) ($item['is_gift'] ?? false),
        ], array_values($items));
    }

    /**
     * @param  array<string, mixed>  $pricing
     * @return array<string, mixed>
     */
    private function formatPricing(array $pricing): array
    {
        return [
            'subtotal' => round((float) ($pricing['subtotal'] ?? 0), 2),
            'promotion_discount' => round((float) ($pricing['promotion_discount'] ?? 0), 2),
            'coupon_discount' => round((float) ($pricing['coupon_discount'] ?? 0), 2),
            'shipping_price' => round((float) ($pricing['shipping_price'] ?? 0), 2),
            'fast_shipping_fee' => round((float) ($pricing['fast_shipping_fee'] ?? 0), 2),
            'total' => round((float) ($pricing['total'] ?? 0), 2),
            'currency' => $pricing['currency'] ?? null,
        ];
    }

    /**
     * @param  array<string, mixed>  $payment
     * @return array<string, mixed>
     */
    private function formatPayment(array $payment): array
    {
        return [
            'method' => $payment['method'] ?? null,
            'gateway' => $payment['gateway'] ?? null,
            'paid_at' => $payment['paid_at'] ?? null,
        ];
    }

    /**
     * @param  array<string, mixed>  $audit
     * @return array<string, mixed>
     */
    private function formatAudit(array $audit): array
    {
        return [
            'generated_by' => $audit['generated_by'] ?? null,
            'generated_at' => $this->generated_at?->toIso8601String(),
        ];
    }
}
