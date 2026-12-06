<?php

declare(strict_types=1);

namespace Modules\Invoice\Http\Controllers;

use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Invoice\Http\Resources\AdminInvoiceCollection;
use Modules\Invoice\Http\Resources\AdminInvoiceResource;
use Modules\Invoice\Models\Invoice;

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
}
