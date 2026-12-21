<?php

namespace Database\Seeders;

use App\Models\Grade;
use Illuminate\Database\Seeder;

class GradeSeeder extends Seeder
{
    /**
     * Safe to run more than once: a grade that already exists (even if the factory edited it or switched it off) is never changed.
     * Names and descriptions are the factory's wording; how each grade is judged in practice is still to be confirmed.
     */
    public function run(): void
    {
        $grades = [
            ['code' => 'GRD-A', 'name' => 'Grade A', 'description' => 'Perfect', 'sort_order' => 1, 'is_sellable' => true,  'is_reject' => false],
            ['code' => 'GRD-B', 'name' => 'Grade B', 'description' => 'Slightly damaged', 'sort_order' => 2, 'is_sellable' => true,  'is_reject' => false],
            ['code' => 'GRD-C', 'name' => 'Grade C', 'description' => 'Heavy damage', 'sort_order' => 3, 'is_sellable' => true,  'is_reject' => false],
            ['code' => 'GRD-R', 'name' => 'Reject',  'description' => 'Waste. Never enters stock.', 'sort_order' => 9, 'is_sellable' => false, 'is_reject' => true],
        ];

        foreach ($grades as $grade) {
            Grade::withTrashed()->firstOrCreate(['code' => $grade['code']], $grade + ['status' => true]);
        }
    }
}
