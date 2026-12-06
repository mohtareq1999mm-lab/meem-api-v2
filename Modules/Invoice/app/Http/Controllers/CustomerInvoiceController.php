<?php

declare(strict_types=1);

namespace Modules\Invoice\Http\Controllers;

use App\Enums\Permission;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Storage;
use Modules\Invoice\Http\Resources\CustomerInvoiceCollection;
use Modules\Invoice\Http\Resources\InvoiceResource;
use Modules\Invoice\Models\Invoice;
use Modules\Invoice\Services\InvoiceService;
use Modules\Invoice\Services\InvoiceTimelineService;

/**
 * Customer invoice surface — parity port of legacy app/Http/Controllers/Api/InvoiceController.php lines
 * 99-306 (myInvoices, verify, download, view, the two signed streaming endpoints and their private helpers).
 *
 * Ownership rules are unchanged: the customer sees only their own invoices, and the PDF stream falls back to
 * the view-invoice-download permission for staff. Signed URLs are the only unauthenticated route to a PDF.
 */
class CustomerInvoiceController extends Controller
{
    use ApiResponse;

    public function __construct(
        private InvoiceService $invoiceService,
        private InvoiceTimelineService $timelineService,
    ) {}

    public function myInvoices(Request $request): JsonResponse
    {
        $perPage = min((int) $request->get('limit', 15), 100);

        $invoices = Invoice::query()
            ->where('user_id', (int) $request->user()?->getAuthIdentifier())
            ->with(['order'])
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);

        return $this->apiResponse(
            FETCH_DATA_SUCCESSFULLY,
            200,
            true,
            new CustomerInvoiceCollection($invoices)
        );
    }

    public function verify(string $uuid): JsonResponse
    {
        $result = $this->invoiceService->verifyInvoice($uuid);

        if ($result === null) {
            return $this->apiResponse(NOT_FOUND, 404, false);
        }

        if ($result['tampered']) {
            return $this->apiResponse(
                __('message.ERROR.INVOICE_VERIFICATION_FAILED'),
                409,
                false,
                ['authentic' => false, 'tampered' => true]
            );
        }

        $invoice = $result['invoice'];

        $verificationUrl = url('/api/v1/general/invoices/verify/'.$uuid);

        $invoice->increment('verify_count');
        $invoice->update([
            'last_verified_at' => now(),
            'verified_at' => $invoice->verified_at ?? now(),
        ]);

        $this->timelineService->recordVerified($invoice);

        return $this->apiResponse(
            FETCH_DATA_SUCCESSFULLY,
            200,
            true,
            [
                'authentic' => true,
                'invoice' => InvoiceResource::make($invoice),
                'order' => [
                    'id' => data_get($invoice, 'order.id'),
                    'order_number' => data_get($invoice, 'order.order_number'),
                    'status' => data_get($invoice, 'order.status'),
                    'payment_status' => data_get($invoice, 'order.payment_status'),
                    'fulfillment_status' => data_get($invoice, 'order.fulfillment_status'),
                ],
                'qr_content' => $verificationUrl,
            ]
        );
    }

    public function download(Request $request, string $uuid): mixed
    {
        return $this->pdfFileResponse($request, $uuid, 'attachment', true);
    }

    public function view(Request $request, string $uuid): mixed
    {
        return $this->pdfFileResponse($request, $uuid, 'inline');
    }

    /**
     * Customer PDF VIEW via a temporary signed URL — streams the PDF inline. Authorization is the signature.
     */
    public function viewByUuidSigned(string $uuid): mixed
    {
        return $this->streamCustomerInvoicePdf($uuid, 'inline');
    }

    /**
     * Customer PDF DOWNLOAD via a temporary signed URL — streams the PDF as an attachment and records the
     * download in the timeline.
     */
    public function downloadByUuidSigned(string $uuid): mixed
    {
        return $this->streamCustomerInvoicePdf($uuid, 'attachment', true);
    }

    /**
     * Shared lookup, disk check and streaming for both signed customer flows.
     */
    private function streamCustomerInvoicePdf(string $uuid, string $disposition, bool $recordDownload = false): mixed
    {
        $invoice = Invoice::query()->where('uuid', $uuid)->first();

        if (! $invoice) {
            return $this->apiResponse(NOT_FOUND, 404, false);
        }

        if (! $this->hasSafePdfPath($invoice)) {
            return $this->apiResponse(NOT_FOUND, 404, false);
        }

        $pdfPath = (string) $invoice->pdf_path;
        $relativePath = 'invoices/'.$pdfPath;

        if (! Storage::disk('public')->exists($relativePath)) {
            return $this->apiResponse(NOT_FOUND, 404, false);
        }

        if ($recordDownload) {
            $invoice->update(['downloaded_at' => $invoice->downloaded_at ?? now()]);
            $this->timelineService->recordDownloaded($invoice);
        }

        return $this->streamPdf($relativePath, str_replace('/', '-', $pdfPath), $disposition);
    }

    /**
     * Authenticated PDF stream: the owner always passes, staff needs the download permission.
     */
    private function pdfFileResponse(Request $request, string $uuid, string $disposition, bool $recordDownload = false): mixed
    {
        $invoice = Invoice::with('order')
            ->where('uuid', $uuid)
            ->firstOrFail();

        $user = $request->user();
        $userId = $user !== null ? (int) $user->getAuthIdentifier() : 0;
        $canDownload = $user !== null && $user->can(Permission::VIEW_INVOICE_DOWNLOAD);

        if ((int) $invoice->user_id !== $userId && ! $canDownload) {
            return $this->apiResponse(NOT_FOUND, 404, false);
        }

        if (! $this->hasSafePdfPath($invoice)) {
            return $this->apiResponse(
                INVOICE_PDF_NOT_GENERATED,
                404,
                false,
                [
                    'status' => $invoice->status,
                    'pdf_generated_at' => $invoice->pdf_generated_at?->toIso8601String(),
                ]
            );
        }

        if ($recordDownload) {
            $invoice->update(['downloaded_at' => $invoice->downloaded_at ?? now()]);
            $this->timelineService->recordDownloaded($invoice);
        }

        $pdfPath = (string) $invoice->pdf_path;

        return $this->streamPdf('invoices/'.$pdfPath, str_replace('/', '-', $pdfPath), $disposition);
    }

    /**
     * A stored path is only usable when it is a relative .pdf path with no traversal segments.
     */
    private function hasSafePdfPath(Invoice $invoice): bool
    {
        $pdfPath = $invoice->pdf_path;

        if ($pdfPath === null || $pdfPath === '') {
            return false;
        }

        if (! preg_match('#^[A-Za-z0-9_-]+(?:/[A-Za-z0-9_-]+)*\.pdf$#', $pdfPath)) {
            return false;
        }

        return ! str_contains($pdfPath, '..');
    }

    private function streamPdf(string $relativePath, string $filename, string $disposition): mixed
    {
        return Storage::disk('public')->response(
            $relativePath,
            $filename,
            [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => $disposition.'; filename="'.$filename.'"',
            ]
        );
    }
}
