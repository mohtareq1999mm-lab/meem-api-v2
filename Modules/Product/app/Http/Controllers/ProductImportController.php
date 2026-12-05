<?php

namespace Modules\Product\Http\Controllers;

use App\Enums\FileOperationType;
use App\Enums\ImportStatus;
use App\Enums\Role;
use App\Events\FileOperationEvent;
use App\Http\Controllers\CoreController;
use App\Models\Import;
use App\Support\OperationHeartbeat;
use App\Traits\ApiResponse;
use App\Traits\BroadcastsFileOperationProgress;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Product\Http\Requests\ProductImportRequest;
use Modules\Product\Jobs\ImportProductsJob;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

// Parity port of Marvel\Http\Controllers\ProductImportController
// (legacy packages/marvel/src/Http/Controllers/ProductImportController.php lines 1-479).
//
// Deviation S35: the permission gate lives on the routes
// (`permission:import-product`), the v2 convention the K1/K6a/K6c admin routes
// use, instead of constructor middleware. Every route ends up gated the same
// way, including the sample download, because the legacy constructor applied the
// permission to all six methods.
// Deviation S34: the sample path comes from config('import.samples.product')
// because v2 has no config/marvel.php.
// Deviation S36: the error-file download resolves through the local disk (v2 roots it at
// storage/app/private) instead of the legacy hardcoded storage_path('app/...').
class ProductImportController extends CoreController
{
    use ApiResponse, AuthorizesRequests, BroadcastsFileOperationProgress;

    protected function heartbeat(int $operationId): OperationHeartbeat
    {
        return OperationHeartbeat::for($operationId);
    }

    public function import(ProductImportRequest $request): JsonResponse
    {
        $idempotencyKey = $request->header('Idempotency-Key') ?: $request->header('X-Idempotency-Key');
        $idempotencyCacheKey = null;
        $idempotencyLock = null;

        if ($idempotencyKey) {
            $idempotencyCacheKey = 'idempotency:product-import:'.$request->user()->id.':'.$idempotencyKey;
            $lockKey = 'lock:'.$idempotencyCacheKey;
            try {
                $idempotencyLock = Cache::lock($lockKey, 10);
                $idempotencyLock->block(5);
            } catch (Throwable $e) {
                $idempotencyLock = null;
            }
            if (Cache::store('file')->has($idempotencyCacheKey)) {
                $cachedId = Cache::store('file')->get($idempotencyCacheKey);
                $existing = Import::whereOperationType(FileOperationType::PRODUCT_IMPORT)->where('id', $cachedId)->first();
                if ($existing) {
                    if ($idempotencyLock) {
                        try {
                            $idempotencyLock->release();
                        } catch (Throwable $e) {
                        }
                    }

                    return $this->apiResponse(__('message.MESSAGE.IMPORT_STARTED_SUCCESSFULLY'), 202, true, [
                        'import_id' => $existing->id,
                        'status' => $existing->status,
                    ]);
                }
            }
        }

        $file = $request->file('file');

        $fileHash = null;
        try {
            $fileHash = hash_file('sha256', $file->getRealPath());
            $recentDuplicate = Import::whereOperationType(FileOperationType::PRODUCT_IMPORT)
                ->where('created_by', $request->user()->id)
                ->whereIn('status', ['pending', 'processing'])
                ->where('created_at', '>', now()->subMinutes(10))
                ->latest('id')
                ->first();
            if ($recentDuplicate) {
                $hashCacheKey = 'product-import:hash:'.$request->user()->id.':'.$fileHash;
                if (Cache::store('file')->has($hashCacheKey)) {
                    $cachedId = Cache::store('file')->get($hashCacheKey);
                    if ((int) $cachedId === (int) $recentDuplicate->id) {
                        if ($idempotencyKey) {
                            Cache::store('file')->put('idempotency:product-import:'.$request->user()->id.':'.$idempotencyKey, $recentDuplicate->id, now()->addHours(24));
                        }
                        if ($idempotencyLock) {
                            try {
                                $idempotencyLock->release();
                            } catch (Throwable $e) {
                            }
                        }

                        return $this->apiResponse(__('message.MESSAGE.IMPORT_STARTED_SUCCESSFULLY'), 202, true, [
                            'import_id' => $recentDuplicate->id,
                            'status' => $recentDuplicate->status,
                        ]);
                    }
                }
            }
        } catch (Throwable $e) {
        }

        $filePath = $file->store('imports', 'imports');

        $import = Import::create([
            'type' => FileOperationType::PRODUCT_IMPORT,
            'file_path' => $filePath,
            'file_name' => $file->getClientOriginalName(),
            'status' => 'pending',
            'total_rows' => 0,
            'created_by' => $request->user()->id,
        ]);

        $this->heartbeat($import->id)->write('progress', [
            'processed_rows' => 0,
            'success_rows' => 0,
            'failed_rows' => 0,
        ]);

        if ($idempotencyCacheKey !== null) {
            Cache::store('file')->put($idempotencyCacheKey, $import->id, now()->addHours(24));
        }
        if ($idempotencyLock) {
            try {
                $idempotencyLock->release();
            } catch (Throwable $e) {
            }
        }

        if ($fileHash !== null) {
            Cache::store('file')->put('product-import:hash:'.$request->user()->id.':'.$fileHash, $import->id, now()->addMinutes(10));
        }

        // Pusher lifecycle: queued must precede dispatch to guarantee ordering
        $this->broadcastFileOperationQueued(
            FileOperationEvent::PRODUCT_IMPORT_QUEUED,
            'product-import',
            $import->id,
            $import->total_rows ?: null,
            'Product import queued.'
        );

        ImportProductsJob::dispatch($import->id);

        return $this->apiResponse(__('message.MESSAGE.IMPORT_STARTED_SUCCESSFULLY'), 202, true, [
            'import_id' => $import->id,
            'status' => $import->status,
        ]);
    }

    protected function estimateRowCount(string $filePath): int
    {
        try {
            $fullPath = Storage::disk('imports')->exists($filePath)
                ? Storage::disk('imports')->path($filePath)
                : Storage::disk('public')->path($filePath);
            if (! file_exists($fullPath)) {
                return 0;
            }

            $reader = IOFactory::createReaderForFile($fullPath);
            $reader->setReadDataOnly(true);
            $spreadsheet = $reader->load($fullPath);

            $total = 0;
            foreach ($spreadsheet->getSheetNames() as $name) {
                $sheet = $spreadsheet->getSheetByName($name);
                if ($sheet) {
                    $total += $sheet->getHighestDataRow();
                }
            }

            $spreadsheet->disconnectWorksheets();
            unset($spreadsheet, $reader);

            return $total;
        } catch (Throwable $e) {
            report($e);

            return 0;
        }
    }

    public function status(int $id): JsonResponse
    {
        $user = auth()->user();
        $baseQuery = Import::whereOperationType(FileOperationType::PRODUCT_IMPORT);
        if ($user && ! $user->hasRole(Role::SUPER_ADMIN)) {
            $baseQuery->where('created_by', $user->id);
        }
        $import = $baseQuery
            ->select(['id', 'status', 'total_rows', 'processed_rows', 'success_rows', 'failed_rows', 'errors', 'created_by'])
            ->findOrFail($id);

        $this->authorize('view', $import);

        $cancelPending = $this->heartbeat($id)->cancelRequested();
        $progressData = $this->heartbeat($id)->read('progress');

        $effectiveStatus = $cancelPending ? 'cancelling' : $import->status;

        if (in_array($import->status, ['completed', 'completed_with_errors'], true)) {
            $progress = 100.0;
        } elseif ($import->status === 'failed' || $import->status === 'cancelled') {
            $progress = $progressData['progress'] ?? 0.0;
        } elseif ($progressData && $import->status === 'processing' && ! $cancelPending) {
            $progress = $progressData['progress'] ?? 99.0;
        } else {
            $progress = 0.0;
        }

        $processedRows = $progressData['processed_rows'] ?? $import->processed_rows;
        $successRows = $progressData['success_rows'] ?? $import->success_rows;
        $failedRows = $progressData['failed_rows'] ?? $import->failed_rows;

        // Invariant enforcement (4104->4913 forensic): counters must not exceed total_rows
        $totalRows = (int) $import->total_rows;
        if ($totalRows > 0) {
            $processedRows = min((int) $processedRows, $totalRows);
            $successRows = min((int) $successRows, $totalRows);
            $failedRows = min((int) $failedRows, $totalRows);
            // Ensure processed = success + failed when possible
            if ($processedRows !== ($successRows + $failedRows) && $import->status !== 'processing') {
                $processedRows = $successRows + $failedRows;
            }
            // Derive honest progress from counters when total is known
            if (in_array($import->status, ['processing'], true)) {
                $derived = ($processedRows / $totalRows) * 99.0;
                // Use derived if it is more honest than the signal (prevents 99
                // forever with inflated processed)
                if ($derived < $progress || $processedRows > $totalRows) {
                    $progress = round(min(max($derived, 0.0), 99.0), 2);
                }
            }
        }

        return response()
            ->json([
                'status' => 200,
                'message' => __('message.MESSAGE.IMPORT_STATUS_FETCHED'),
                'success' => true,
                'data' => [
                    'id' => $import->id,
                    'status' => $effectiveStatus,
                    'total_rows' => $import->total_rows,
                    'processed_rows' => $processedRows,
                    'successful_rows' => $successRows,
                    'success_rows' => $successRows,
                    'failed_rows' => $failedRows,
                    'progress' => $progress,
                    'errors' => $import->errors,
                    'error_count' => is_array($import->errors) ? count($import->errors) : 0,
                ],
            ])
            ->header('Cache-Control', 'no-cache, no-store, must-revalidate')
            ->header('Pragma', 'no-cache')
            ->header('Expires', '0');
    }

    public function downloadErrors(int $id): BinaryFileResponse|JsonResponse
    {
        $user = auth()->user();
        $baseQuery = Import::whereOperationType(FileOperationType::PRODUCT_IMPORT);
        if ($user && ! $user->hasRole(Role::SUPER_ADMIN)) {
            $baseQuery->where('created_by', $user->id);
        }
        $import = $baseQuery
            ->select(['id', 'errors', 'created_by'])
            ->findOrFail($id);

        $this->authorize('view', $import);

        if (empty($import->errors)) {
            return $this->apiResponse(__('message.MESSAGE.IMPORT_NO_ERRORS'), 404, false);
        }

        $filename = "failed_import_rows_{$id}.xlsx";

        $errors = collect($import->errors);

        // maatwebsite/excel v4 requires the Concerns\Export marker on the export
        // object (ADR 0046); the legacy anonymous class carried only the source
        // and heading concerns.
        $export = new class($errors) implements Export, FromCollection, WithHeadings
        {
            public function __construct(protected Collection $errors) {}

            /**
             * @return Collection<int|string, mixed>
             */
            public function collection(): Collection
            {
                return $this->errors->map(fn ($e) => [
                    'sheet' => $e['sheet'] ?? '',
                    'row' => $e['row'] ?? '',
                    'sku' => $e['sku'] ?? '',
                    'error_message' => $e['error_message'] ?? '',
                ]);
            }

            /**
             * @return array<int, string>
             */
            public function headings(): array
            {
                return ['Sheet', 'Row', 'SKU', 'Error Message'];
            }
        };

        Excel::store($export, $filename, 'local');

        // S36: the v2 local disk roots at storage/app/private, so the download
        // path comes from the disk instead of the legacy hardcoded
        // storage_path('app/...') (legacy line 303), which would miss the file.
        return response()->download(
            Storage::disk('local')->path($filename),
            $filename,
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']
        )->deleteFileAfterSend(true);
    }

    public function cancel(int $id): JsonResponse
    {
        $user = auth()->user();
        $baseQuery = Import::whereOperationType(FileOperationType::PRODUCT_IMPORT);
        if ($user && ! $user->hasRole(Role::SUPER_ADMIN)) {
            $baseQuery->where('created_by', $user->id);
        }
        $import = $baseQuery
            ->select(['id', 'status', 'created_by'])
            ->findOrFail($id);

        $this->authorize('cancel', $import);

        if ($import->status === ImportStatus::CANCELLED) {
            // Already cancelled (a previous request, or the deferred finalizer
            // observed the signal first). Idempotent success.
            $this->heartbeat($import->id)->remove('cancel');

            return $this->apiResponse(__('message.MESSAGE.IMPORT_CANCELLED_SUCCESSFULLY'), 200, true, [
                'import_id' => $import->id,
                'status' => ImportStatus::CANCELLED,
            ]);
        }

        if (in_array($import->status, ['completed', 'completed_with_errors', 'failed'], true)) {
            return $this->apiResponse(__('message.MESSAGE.IMPORT_CANNOT_CANCEL'), 409, false);
        }

        $this->heartbeat($import->id)->write('cancel', ['cancelled_at' => now()->toIso8601String()]);

        // Emit cancelling lifecycle event before terminal
        $this->broadcastFileOperationCancelling(
            FileOperationEvent::PRODUCT_IMPORT_CANCELLING,
            'product-import',
            $import->id,
            'Product import cancelling.'
        );

        try {
            $affected = Import::where('id', $import->id)
                ->whereIn('status', ['pending', 'processing'])
                ->update([
                    'status' => ImportStatus::CANCELLED,
                ]);

            if ($affected === 0) {
                $import->refresh();

                // The deferred finalizer may have observed the cancel signal
                // first and already written the same terminal state.
                if ($import->status === ImportStatus::CANCELLED) {
                    return $this->apiResponse(__('message.MESSAGE.IMPORT_CANCELLED_SUCCESSFULLY'), 200, true, [
                        'import_id' => $import->id,
                        'status' => ImportStatus::CANCELLED,
                    ]);
                }

                if ($import->isTerminal()) {
                    // Another terminal won after the signal was written; the
                    // request did not cancel anything, so drop the signal.
                    $this->heartbeat($import->id)->remove('cancel');

                    return $this->apiResponse(__('message.MESSAGE.IMPORT_CANNOT_CANCEL'), 409, false);
                }
            } else {
                $import->refresh();
            }
        } catch (QueryException $e) {
            report($e);
        }

        $this->broadcastFileOperationTerminal(
            FileOperationEvent::PRODUCT_IMPORT_CANCELLED,
            'product-import',
            $import->id,
            'cancelled',
            false,
            ['progress' => 100.0, 'download_available' => false]
        );

        return $this->apiResponse(__('message.MESSAGE.IMPORT_CANCELLED_SUCCESSFULLY'), 200, true, [
            'import_id' => $import->id,
            'status' => 'cancelled',
        ]);
    }

    /**
     * Retry a failed import whose workbook was kept (schema preflight failure).
     *
     * The file is deleted on success by the import job, so the retention of a
     * kept workbook is bounded by the next successful run.
     */
    public function retry(int $id): JsonResponse
    {
        $user = auth()->user();
        $baseQuery = Import::whereOperationType(FileOperationType::PRODUCT_IMPORT);
        if ($user && ! $user->hasRole(Role::SUPER_ADMIN)) {
            $baseQuery->where('created_by', $user->id);
        }

        $import = $baseQuery->where('id', $id)->firstOrFail();

        $this->authorize('retry', $import);

        if (! in_array($import->status, ['failed'], true)) {
            return $this->apiResponse(__('message.MESSAGE.IMPORT_RETRY_NOT_ALLOWED'), 409, false);
        }

        if (! $this->importFileExists($import)) {
            return $this->apiResponse(__('message.MESSAGE.IMPORT_RETRY_FILE_MISSING'), 409, false);
        }

        Import::where('id', $import->id)->where('status', 'failed')->update([
            'status' => 'pending',
            'run_uuid' => null,
            'total_rows' => 0,
            'processed_rows' => 0,
            'success_rows' => 0,
            'failed_rows' => 0,
            'errors' => null,
        ]);

        $this->broadcastFileOperationQueued(
            FileOperationEvent::PRODUCT_IMPORT_QUEUED,
            'product-import',
            $import->id,
            null,
            __('message.MESSAGE.IMPORT_RETRY_STARTED')
        );

        ImportProductsJob::dispatch($import->id);

        return $this->apiResponse(__('message.MESSAGE.IMPORT_RETRY_STARTED'), 202, true, [
            'import_id' => $import->id,
            'status' => 'pending',
        ]);
    }

    protected function importFileExists(Import $import): bool
    {
        foreach (['imports', 'public', 'local'] as $disk) {
            try {
                if (Storage::disk($disk)->exists($import->file_path)) {
                    return true;
                }
            } catch (Throwable $e) {
                report($e);
            }
        }

        return false;
    }

    public function downloadSample(): BinaryFileResponse|JsonResponse
    {
        $samplePath = config('import.samples.product');

        if (! is_file($samplePath)) {
            return $this->apiResponse(
                __('message.IMPORT.SAMPLE_NOT_FOUND'),
                404,
                false
            );
        }

        return response()->download(
            $samplePath,
            'product-import-sample.xlsx',
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']
        );
    }
}
