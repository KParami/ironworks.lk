<?php

namespace App\Domain\Billing\Services;

use Illuminate\Support\Facades\DB;

/** Gap-free document numbers per series and year (BOP-08). Must run inside the caller's transaction. */
class DocumentNumbers
{
    public function next(string $series, string $prefix): string
    {
        $year = (int) now('Asia/Colombo')->format('Y');
        DB::statement('INSERT INTO document_counters (series, year, last_number) VALUES (?, ?, 0) ON CONFLICT DO NOTHING', [$series, $year]);
        $row = DB::table('document_counters')->where('series', $series)->where('year', $year)->lockForUpdate()->first();
        $n = (int) $row->last_number + 1;
        DB::table('document_counters')->where('series', $series)->where('year', $year)->update(['last_number' => $n]);

        return sprintf('%s-%d-%06d', $prefix, $year, $n);
    }
}
