<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // PRD and BAT already exist and are shared with the costing and stock modules.
        foreach (['SO', 'PB', 'EMP', 'DRY', 'SHP'] as $prefix) {
            if (! DB::table('code_counters')->where('prefix', $prefix)->exists()) {
                DB::table('code_counters')->insert([
                    'prefix' => $prefix, 'last_number' => 0, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        DB::table('code_counters')->whereIn('prefix', ['SO', 'PB', 'EMP', 'DRY', 'SHP'])->where('last_number', 0)->delete();
    }
};
