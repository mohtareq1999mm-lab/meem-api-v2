<?php

declare(strict_types=1);

namespace Modules\Invoice\Http\Controllers;

use App\Traits\ApiResponse;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Invoice\Http\Requests\CorrectInvoiceRequest;
use Modules\Invoice\Http\Requests\DebitNoteRequest;
use Modules\Invoice\Http\Resources\AdminInvoiceCollection;
use Modules\Invoice\Http\Resources\AdminInvoiceResource;
use Modules\Invoice\Jobs\GenerateInvoicePdfJob;
use Modules\Invoice\Models\Invoice;
use Modules\Invoice\Services\DebitNoteService;
use Modules\Invoice\Services\InvoiceService;
use Modules\Invoice\Services\InvoiceTimelineService;
use RuntimeException;

/**
 * Admin invoice reads — parity port of legacy app/Http/Controllers/Api/InvoiceController.php lines 43-97
 * (index, show, showByUuid).
 *
 * Legacy declared the permission gates in the constructor with ->middleware(); the port declares them on the
 * routes (v2 convention). URLs, filters, clamping, sort whitelist and resource shapes are unchanged.
 */
class AdminInvoiceController extends Controller
{
    use ApiResponse;

    public function __construct(
        private InvoiceService $invoiceService,
        private InvoiceTimelineService $timelineService,
        private DebitNoteService $debitNoteService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $perPage = min((int) $request->get('limit', 15), 100);

        $invoices = Invoice::query()
            ->with(['order', 'user'])
            ->when($request->has('search'), function ($query) use ($request) {
                $search = $request->get('search');
                $query->where(function ($q) use ($search) {
                    $q->where('invoice_number', 'like', "%{$search}%")
                        ->orWhereHas('order', fn ($oq) => $oq->where('order_number', 'like', "%{$search}%"));
                });
            })
            ->when($request->has('status'), fn ($q) => $q->where('status', $request->get('status')))
            ->when($request->has('order_id'), fn ($q) => $q->where('order_id', (int) $request->get('order_id')))
            ->when($request->has('user_id'), fn ($q) => $q->where('user_id', (int) $request->get('user_id')))
            ->when($request->has('invoice_series'), fn ($q) => $q->where('invoice_series', $request->get('invoice_series')))
            ->when($request->has('currency'), fn ($q) => $q->where('currency', $request->get('currency')))
            ->when($request->has('from'), fn ($q) => $q->whereDate('created_at', '>=', $request->get('from')))
            ->when($request->has('to'), fn ($q) => $q->whereDate('created_at', '<=', $request->get('to')))
            ->when($request->has('sort_by'), function ($q) use ($request) {
                $direction = $request->get('sort_direction', 'desc');
                $allowed = ['created_at', 'total', 'status', 'invoice_number'];
                $field = in_array($request->get('sort_by'), $allowed, true) ? $request->get('sort_by') : 'created_at';
                $q->orderBy($field, $direction === 'asc' ? 'asc' : 'desc');
            }, fn ($q) => $q->orderBy('created_at', 'desc'))
            ->paginate($perPage);

        return $this->apiResponse(
            FETCH_DATA_SUCCESSFULLY,
            200,
            true,
            new AdminInvoiceCollection($invoices)
        );
    }

    public function show(int $id): JsonResponse
    {
        $invoice = Invoice::with(['order.orderItems', 'transaction', 'user'])->findOrFail($id);

        return $this->apiResponse(
            FETCH_DATA_SUCCESSFULLY,
            200,
            true,
            AdminInvoiceResource::make($invoice)
        );
    }

    public function showByUuid(string $uuid): JsonResponse
    {
        $invoice = Invoice::with(['order.orderItems', 'transaction', 'user'])
            ->where('uuid', $uuid)
            ->firstOrFail();

        return $this->apiResponse(
            FETCH_DATA_SUCCESSFULLY,
            200,
            true,
            AdminInvoiceResource::make($invoice)
        );
    }

    public function correct(CorrectInvoiceRequest $request, int $id): JsonResponse
    {
        try {
            $correction = $this->invoiceService->correctInvoice(
                $id,
                (array) $request->validated('overrides', []),
                (string) $request->validated('reason'),
                (int) $request->user()?->getAuthIdentifier(),
            );

            return $this->apiResponse(
                __('message.MESSAGE.INVOICE_CORRECTED'),
                200,
                true,
                AdminInvoiceResource::make($correction)
            );
        } catch (ModelNotFoundException $e) {
            throw $e;
        } catch (RuntimeException $e) {
            return $this->apiResponse($e->getMessage(), 422, false);
        }
    }

    public function cancel(Request $request, int $id): JsonResponse
    {
        $request->validate(['reason' => 'required|string|max:500']);

        try {
            $invoice = $this->invoiceService->cancelInvoice(
                $id,
                (string) $request->input('reason'),
                (int) $request->user()?->getAuthIdentifier(),
            );

            return $this->apiResponse(
                __('message.MESSAGE.INVOICE_CANCELLED'),
                200,
                true,
                AdminInvoiceResource::make($invoice)
            );
        } catch (ModelNotFoundException $e) {
            throw $e;
        } catch (RuntimeException $e) {
            return $this->apiResponse($e->getMessage(), 422, false);
        }
    }

    public function issueDebitNote(DebitNoteRequest $request, int $id): JsonResponse
    {
        $invoice = Invoice::query()->findOrFail($id);

        if (! in_array($invoice->status, ['generated', 'ready', 'verified', 'downloaded', 'printed'], true)) {
            return $this->apiResponse(__('message.'.INVOICE_DEBIT_NOTE_NOT_ALLOWED, ['status' => $invoice->status]), 422, false);
        }

        $debitNote = $this->debitNoteService->generate(
            $invoice,
            (float) $request->validated('amount'),
            (string) $request->validated('reason'),
            (int) $request->user()?->getAuthIdentifier(),
        );

        return $this->apiResponse(DEBIT_NOTE_ISSUED_SUCCESSFULLY, 201, true, $debitNote);
    }

    public function regenerate(int $id): JsonResponse
    {
        $invoice = Invoice::query()->findOrFail($id);

        if (! in_array($invoice->status, ['failed', 'ready', 'generated'], true)) {
            return $this->apiResponse(ERROR_ADDING_ITEMS_TO_ORDER, 422, false);
        }

        $invoice->update([
            'status' => 'pdf_generating',
            'generation_attempts' => $invoice->generation_attempts + 1,
            'last_generation_error' => null,
        ]);

        $this->timelineService->recordPdfRegenerated($invoice);

        GenerateInvoicePdfJob::dispatch($invoice);

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, [
            'invoice_id' => $invoice->id,
            'status' => 'pdf_generating',
        ]);
    }
}
