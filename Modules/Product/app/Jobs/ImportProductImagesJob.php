<?php

namespace Modules\Product\Jobs;

use App\Enums\FrontendResource;
use App\Models\Import;
use App\Services\General\ProductEngine\ProductStrategyResolver;
use App\Services\Import\ImageImporter;
use App\Services\Import\ImportReport;
use BadMethodCallException;
use Illuminate\Bus\Batchable;
use Illuminate\Bus\Queueable;
use Illuminate\Cache\TaggableStore;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Throwable;

// Parity port of Marvel\Jobs\ImportProductImagesJob
// (legacy packages/marvel/src/Jobs/ImportProductImagesJob.php lines 1-97).
//
// S33 (docs/specs/catalog/tickets/K6c2-products-import.md): the HomeService::clearCache() call is
// dropped. The owner removed HomeService by decision (ADR 0039, "لا امسحو"); the rest of the legacy
// cache flush (product/category/brand tags plus api_cache_version) is kept as-is (legacy line 93).

class ImportProductImagesJob implements ShouldQueue
{
    use Batchable, Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 600;

    public array $backoff = [30, 60, 120];

    protected int $importId;

    /**
     * Each entry: ['product_sku' => ..., 'image' => ..., 'row' => ...].
     *
     * @var array<int, array<string, mixed>>
     */
    protected array $imageRows;

    /**
     * @param  array<int, array<string, mixed>>  $imageRows
     */
    public function __construct(int $importId, array $imageRows)
    {
        $this->importId = $importId;
        $this->imageRows = $imageRows;
        $this->onQueue(config('queue.queues.medium'));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function imageRows(): array
    {
        return $this->imageRows;
    }

    public function handle(): void
    {
        $import = Import::find($this->importId);
        if (! $import || $import->isTerminal()) {
            return;
        }

        // One importer per chunk: handler and report state stay with the seam.
        $importer = new ImageImporter(new ImportReport);
        $importer->ingest($this->imageRows);

        // Merge image errors into import errors (append, keep product counters
        // intact). The merge rule lives on the report, not the job. The terminal
        // write is deferred to FinalizeProductImportJob, which runs after every
        // chunk has finished, so it sees this error set. A failed merge fails the
        // chunk, so the retry re-merges instead of the terminal write silently
        // claiming a complete report.
        $import->refresh();
        $newErrors = $importer->report()->imageErrors();
        if (! empty($newErrors)) {
            $import->update(['errors' => ImportReport::mergePersisted($import->errors ?? [], $newErrors)]);
        }

        // Media change affects product detail/listing caches
        $this->invalidateFrontendCaches();
    }

    protected function invalidateFrontendCaches(): void
    {
        try {
            $needsFlush = false;
            $tags = [FrontendResource::PRODUCTS->value];
            try {
                $resolver = app(ProductStrategyResolver::class);
                foreach ($resolver->supportedTypes() as $type) {
                    $tags[] = FrontendResource::PRODUCTS->value.'_'.$type;
                }
            } catch (Throwable $e) {
            }
            $tags = array_merge($tags, [FrontendResource::CATEGORIES->value, FrontendResource::BRANDS->value, FrontendResource::BRANDS_PRODUCTS->value]);
            foreach ($tags as $tag) {
                try {
                    Cache::tags([$tag])->flush();
                    if (! Cache::getStore() instanceof TaggableStore) {
                        $needsFlush = true;
                    }
                } catch (BadMethodCallException) {
                    $needsFlush = true;
                }
            }
            if ($needsFlush) {
                Cache::flush();
            }
            // S33: HomeService::clearCache() is not ported (ADR 0039).
            Cache::increment('api_cache_version');
        } catch (Throwable $e) {
            report($e);
        }
    }
}
