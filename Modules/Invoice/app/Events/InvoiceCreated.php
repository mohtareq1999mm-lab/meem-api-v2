<?php

declare(strict_types=1);

namespace Modules\Invoice\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Modules\Invoice\Models\Invoice;

/**
 * Parity port of legacy app/Events/InvoiceCreated.php (all lines): fired after commit for every generated
 * invoice, original or correction, so notification and bookkeeping listeners can hang off one event.
 */
class InvoiceCreated
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public Invoice $invoice,
    ) {}
}
