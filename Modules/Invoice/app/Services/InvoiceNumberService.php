<?php

declare(strict_types=1);

namespace Modules\Invoice\Services;

use Illuminate\Support\Facades\DB;
use Modules\Invoice\Models\InvoiceSequence;

/**
 * Sequential, gap-free invoice numbering per series and year — parity port of legacy
 * app/Services/Invoice/InvoiceNumberService.php (all lines).
 *
 * The counter row is locked for the duration of the caller's transaction, so concurrent generations cannot
 * mint the same number. Format: `{SERIES}-{YEAR}-{000000}`.
 */
class InvoiceNumberService
{
    /**
     * @return array{number: string, series: string, sequence: int, year: int}
     */
    public function generateNext(string $series = 'INV'): array
    {
        $year = (int) now()->year;

        return DB::transaction(function () use ($series, $year): array {
            $seq = InvoiceSequence::query()
                ->lockForUpdate()
                ->where('series', $series)
                ->where('sequence_year', $year)
                ->first();

            if (! $seq) {
                $seq = InvoiceSequence::create([
                    'series' => $series,
                    'sequence_year' => $year,
                    'last_sequence' => 0,
                ]);
            }

            $seq->increment('last_sequence');

            return [
                'number' => sprintf('%s-%d-%06d', $series, $year, (int) $seq->last_sequence),
                'series' => $series,
                'sequence' => (int) $seq->last_sequence,
                'year' => $year,
            ];
        });
    }
}
