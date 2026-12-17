<?php

namespace Database\Seeders;

use App\Models\CodeCounter;
use App\Models\CutShape;
use App\Models\Dryer;
use Illuminate\Database\Seeder;

class ProductionModuleSeeder extends Seeder
{
    /** Safe to run more than once. */
    public function run(): void
    {
        foreach (range(1, 10) as $n) {
            $code = 'DRY-' . str_pad($n, 2, '0', STR_PAD_LEFT);
            Dryer::withTrashed()->firstOrCreate(['dryer_code' => $code], ['name' => "Dryer {$n}"]);
        }
        $this->raiseCounter('DRY', 10);

        foreach (['Chunk', 'Cube', 'Slice', 'Strip'] as $i => $name) {
            CutShape::withTrashed()->firstOrCreate(
                ['code' => 'SHP-' . str_pad($i + 1, 4, '0', STR_PAD_LEFT)],
                ['name' => $name]
            );
        }
        $this->raiseCounter('SHP', 4);

        $this->call(GradeSeeder::class);
    }

    private function raiseCounter(string $prefix, int $atLeast): void
    {
        $counter = CodeCounter::firstOrCreate(['prefix' => $prefix], ['last_number' => 0]);

        if ($counter->last_number < $atLeast) {
            $counter->update(['last_number' => $atLeast]);
        }
    }
}
