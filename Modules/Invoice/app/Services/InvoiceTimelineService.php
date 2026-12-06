<?php

declare(strict_types=1);

namespace Modules\Invoice\Services;

use Modules\Invoice\Models\Invoice;
use Modules\Invoice\Models\InvoiceTimeline;

/**
 * Append-only invoice event trail — parity port of legacy app/Services/Invoice/InvoiceTimelineService.php
 * (all lines).
 *
 * Actor identity comes from the ambient request (null for jobs, commands and webhooks), which is exactly what
 * the legacy service recorded.
 */
class InvoiceTimelineService
{
    /**
     * @param  array<string, mixed>|null  $metadata
     */
    public function record(
        Invoice $invoice,
        string $event,
        ?string $oldStatus = null,
        ?string $newStatus = null,
        ?array $metadata = null,
    ): InvoiceTimeline {
        $request = request();
        $user = $request->user();

        return InvoiceTimeline::create([
            'invoice_id' => $invoice->id,
            'event' => $event,
            'old_status' => $oldStatus,
            'new_status' => $newStatus,
            'actor_type' => $user?->getMorphClass(),
            'actor_id' => $user?->getAuthIdentifier(),
            'metadata' => $metadata,
            'ip_address' => $request->ip(),
        ]);
    }

    public function recordGenerated(Invoice $invoice): void
    {
        $this->record($invoice, 'generated', null, 'generated', [
            'invoice_number' => $invoice->invoice_number,
            'total' => $invoice->total,
            'currency' => $invoice->currency,
        ]);
    }

    public function recordVerified(Invoice $invoice): void
    {
        $this->record($invoice, 'verified', $invoice->status, 'verified');
    }

    public function recordDownloaded(Invoice $invoice): void
    {
        $this->record($invoice, 'downloaded', $invoice->status, 'downloaded');
    }

    public function recordPrinted(Invoice $invoice): void
    {
        $this->record($invoice, 'printed', $invoice->status, 'printed');
    }

    public function recordPdfRegenerated(Invoice $invoice): void
    {
        $this->record($invoice, 'pdf_regenerated', null, null);
    }

    public function recordCorrected(Invoice $invoice, string $reason): void
    {
        $this->record($invoice, 'corrected', $invoice->status, 'corrected', [
            'reason' => $reason,
        ]);
    }

    public function recordCancelled(Invoice $invoice, string $reason): void
    {
        $this->record($invoice, 'cancelled', $invoice->status, 'cancelled', [
            'reason' => $reason,
        ]);
    }

    public function recordArchived(Invoice $invoice): void
    {
        $this->record($invoice, 'archived', $invoice->status, 'archived');
    }
}
