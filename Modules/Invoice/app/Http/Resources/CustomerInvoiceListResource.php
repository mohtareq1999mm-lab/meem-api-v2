<?php

declare(strict_types=1);

namespace Modules\Invoice\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\URL;
use Modules\Invoice\Models\Invoice;

/**
 * Parity port of legacy app/Http/Resources/Invoice/CustomerInvoiceListResource.php (all lines).
 *
 * Lightweight summary for the list endpoint: never emits the snapshot. view_url / download_url are temporary
 * signed URLs (10 minutes) so the storefront can open the PDF without a Sanctum header.
 *
 * @mixin Invoice
 */
class CustomerInvoiceListResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'invoice_number' => $this->invoice_number,
            'status' => $this->status,
            'subtotal' => $this->roundMoney($this->subtotal),
            'shipping_price' => $this->roundMoney($this->shipping_price),
            'total_discount' => $this->roundMoney($this->total_discount),
            'total' => $this->roundMoney($this->total),
            'currency' => $this->currency,
            'payment_method' => $this->payment_method,
            'payment_gateway' => $this->payment_gateway,
            'generated_at' => $this->generated_at?->toIso8601String(),
            'pdf_generated_at' => $this->pdf_generated_at?->toIso8601String(),
            'verification_url' => $this->when((bool) $this->uuid, fn () => url('/api/v1/general/invoices/verify/'.$this->uuid)),
            'view_url' => $this->when((bool) $this->uuid, fn () => URL::temporarySignedRoute('general.invoices.view', now()->addMinutes(10), ['uuid' => $this->uuid])),
            'download_url' => $this->when((bool) $this->uuid, fn () => URL::temporarySignedRoute('general.invoices.download', now()->addMinutes(10), ['uuid' => $this->uuid])),
        ];
    }

    private function roundMoney(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        return round((float) $value, 2);
    }
}
