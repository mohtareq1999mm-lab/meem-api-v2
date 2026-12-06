<?php

declare(strict_types=1);

namespace Modules\Invoice\Services;

use Illuminate\Support\Facades\DB;
use Modules\Invoice\Models\DebitNote;
use Modules\Invoice\Models\Invoice;

/**
 * Parity port of legacy app/Services/Invoice/DebitNoteService.php (all lines).
 *
 * An upward adjustment on an already-issued invoice: a `DN` number from the shared sequence, the invoice's
 * currency, and the invoice's line items copied onto the note.
 */
class DebitNoteService
{
    public function __construct(
        private InvoiceNumberService $numberService,
    ) {}

    public function generate(
        Invoice $invoice,
        float $amount,
        string $reason,
        ?int $createdBy = null,
    ): DebitNote {
        return DB::transaction(function () use ($invoice, $amount, $reason, $createdBy): DebitNote {
            $numberData = $this->numberService->generateNext('DN');

            return DebitNote::create([
                'invoice_id' => $invoice->id,
                'debit_note_number' => $numberData['number'],
                'debit_note_series' => $numberData['series'],
                'sequence_number' => $numberData['sequence'],
                'sequence_year' => $numberData['year'],
                'reason' => $reason,
                'type' => 'correction',
                'amount' => $amount,
                'currency' => $invoice->currency,
                'created_by' => $createdBy,
                'line_items' => $invoice->data['items'] ?? [],
                'notes' => "Debit note for {$invoice->invoice_number}",
                'issued_at' => now(),
            ]);
        });
    }
}
