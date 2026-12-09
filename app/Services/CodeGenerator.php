<?php

namespace App\Services;

use App\Models\CodeCounter;
use Illuminate\Support\Facades\DB;

class CodeGenerator
{
    /**
     * Generate the next sequential code for the given prefix.
     * Uses a database counter with lockForUpdate so concurrent requests
     * never produce the same code.  Soft-deleted rows are never re-used
     * because the counter only increments; it never reads live row counts.
     *
     * Example: CodeGenerator::next('SUP', 4) → "SUP-0001"
     */
    public static function next(string $prefix, int $pad = 4): string
    {
        return DB::transaction(function () use ($prefix, $pad) {
            $counter = CodeCounter::where('prefix', $prefix)
                ->lockForUpdate()
                ->first();

            if ($counter) {
                $counter->increment('last_number');
            } else {
                $counter = CodeCounter::create(['prefix' => $prefix, 'last_number' => 1]);
            }

            return $prefix . '-' . str_pad($counter->last_number, $pad, '0', STR_PAD_LEFT);
        });
    }
}
