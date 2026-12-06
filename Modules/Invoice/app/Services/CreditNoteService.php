<?php

declare(strict_types=1);

namespace Modules\Invoice\Services;

use Illuminate\Support\Facades\DB;
use Modules\Invoice\Models\CreditNote;
use Modules\Invoice\Models\Invoice;

/**
 * Parity port of legacy app/Services/Invoice/CreditNoteService.php (all lines).
 *
 * Two entry points, one row shape: a refund against a transaction, and a cancellation of the whole invoice.
 * Both draw a `CN` number from the shared sequence inside the caller's transaction boundary.
 */
class CreditNoteService
{
    public function __construct(
        private InvoiceNumberService $numberService,
    ) {}

    public function generateForRefund(
        Invoice $invoice,
        float $amount,
        string $reason,
        ?int $refundTransactionId = null,
        ?int $createdBy = null,
    ): CreditNote {
        return DB::transaction(function () use ($invoice, $amount, $reason, $refundTransactionId, $createdBy): CreditNote {
            $numberData = $this->numberService->generateNext('CN');

            return CreditNote::create([
                'invoice_id' => $invoice->id,
                'credit_note_number' => $numberData['number'],
                'credit_note_series' => $numberData['series'],
                'sequence_number' => $numberData['sequence'],
                'sequence_year' => $numberData['year'],
                'reason' => $reason,
                'type' => 'refund',
                'amount' => $amount,
                'currency' => $invoice->currency,
                'refund_transaction_id' => $refundTransactionId,
                'created_by' => $createdBy,
                'line_items' => $invoice->data['items'] ?? [],
                'notes' => "Credit note for {$invoice->invoice_number}",
                'issued_at' => now(),
            ]);
        });
    }

    public function generateForCancellation(
        Invoice $invoice,
        float $amount,
        string $reason,
        ?int $createdBy = null,
    ): CreditNote {
        return DB::transaction(function () use ($invoice, $amount, $reason, $createdBy): CreditNote {
            $numberData = $this->numberService->generateNext('CN');

            return CreditNote::create([
                'invoice_id' => $invoice->id,
                'credit_note_number' => $numberData['number'],
                'credit_note_series' => $numberData['series'],
                'sequence_number' => $numberData['sequence'],
                'sequence_year' => $numberData['year'],
                'reason' => $reason,
                'type' => 'cancellation',
                'amount' => $amount,
                'currency' => $invoice->currency,
                'created_by' => $createdBy,
                'line_items' => $invoice->data['items'] ?? [],
                'notes' => "Cancellation credit note for {$invoice->invoice_number}",
                'issued_at' => now(),
            ]);
        });
    }
}
