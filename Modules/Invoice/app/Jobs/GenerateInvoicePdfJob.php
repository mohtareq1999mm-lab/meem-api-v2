<?php

declare(strict_types=1);

namespace Modules\Invoice\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Modules\Invoice\Models\Invoice;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;
use Throwable;

/**
 * Renders the invoice PDF — parity port of legacy app/Jobs/GenerateInvoicePdfJob.php (all lines).
 *
 * Same queue contract (3 tries, 30/120/300 backoff, 120s timeout, the high queue), same file location
 * (`invoices/<number>.pdf` on the public disk), same bookkeeping (status, path, md5 checksum, generated_at,
 * attempt counter, truncated error) and the same failure path (status `failed`, error kept, rethrow so the
 * queue retries, plus a `failed()` log line).
 *
 * Font: legacy rendered with Segoe UI, which is not redistributable and was never in the repo. Noto Naskh
 * Arabic was the intended replacement, but mPDF 8.3 cannot load it (GPOS lookup type 5, format 3), so the port
 * uses the DejaVu Sans build mPDF ships, which shapes Arabic correctly and covers Latin in the same face.
 * See docs/adr/0047-invoice-pdf-font-substitution.md.
 */
class GenerateInvoicePdfJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** @var int */
    public $tries = 3;

    /** @var array<int, int> */
    public $backoff = [30, 120, 300];

    /** @var int */
    public $timeout = 120;

    public function __construct(
        public Invoice $invoice,
    ) {
        $this->onQueue((string) config('queue.queues.high'));
    }

    public function handle(): void
    {
        try {
            $filename = str_replace('/', '-', $this->invoice->invoice_number).'.pdf';

            $disk = Storage::disk('public');

            if (! $disk->exists('invoices')) {
                $disk->makeDirectory('invoices');
            }

            $pdfContent = $this->render();
            $disk->put('invoices/'.$filename, $pdfContent);

            $this->invoice->update([
                'status' => 'ready',
                'pdf_path' => $filename,
                'pdf_checksum' => md5($pdfContent),
                'pdf_generated_at' => now(),
                'generation_attempts' => $this->invoice->generation_attempts + 1,
                'last_generation_error' => null,
            ]);
        } catch (Throwable $e) {
            $this->invoice->update([
                'status' => 'failed',
                'last_generation_error' => substr($e->getMessage(), 0, 1000),
                'generation_attempts' => $this->invoice->generation_attempts + 1,
            ]);

            throw $e;
        }
    }

    public function failed(Throwable $e): void
    {
        Log::error('PDF generation failed for invoice '.$this->invoice->invoice_number, [
            'invoice_id' => $this->invoice->id,
            'invoice_number' => $this->invoice->invoice_number,
            'order_id' => $this->invoice->order_id,
            'error' => $e->getMessage(),
            'attempts' => $this->attempts(),
        ]);
    }

    /**
     * Render the blade through mPDF and return the PDF bytes.
     */
    private function render(): string
    {
        $mpdf = new Mpdf($this->mpdfConfig());

        $mpdf->WriteHTML(
            view('pdf.invoice', ['invoice' => $this->invoice])->render()
        );

        return $mpdf->Output('', Destination::STRING_RETURN);
    }

    /**
     * @return array<string, mixed>
     */
    private function mpdfConfig(): array
    {
        return [
            'mode' => 'utf-8',
            'format' => 'A4',
            'orientation' => 'P',
            // DejaVu Sans ships with mPDF: Arabic shaping (GSUB) and Latin in one face, no vendored font files.
            'default_font' => 'dejavusans',
            'tempDir' => storage_path('app/mpdf-temp'),
        ];
    }
}
