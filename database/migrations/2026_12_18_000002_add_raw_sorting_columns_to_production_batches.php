<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // raw_qty_issued keeps its name and now means RIPE ACCEPTED qty.
        Schema::table('production_batches', function (Blueprint $table) {
            $table->decimal('raw_qty_picked', 14, 3)->default(0)->after('raw_qty_issued');
            $table->decimal('raw_qty_rejected', 14, 3)->default(0)->after('raw_qty_picked');
            $table->decimal('raw_qty_returned', 14, 3)->default(0)->after('raw_qty_rejected');
            $table->text('raw_override_reason')->nullable()->after('override_reason');
            $table->text('raw_short_reason')->nullable()->after('raw_override_reason');
        });

        // Batches issued before sorting existed: picked = ripe = issued.
        DB::table('production_batches')->where('raw_qty_picked', 0)->where('raw_qty_issued', '>', 0)
            ->update(['raw_qty_picked' => DB::raw('raw_qty_issued')]);

        DB::statement("ALTER TABLE production_batches MODIFY status
            ENUM('planned','raw_issuing','raw_issued','cutting','drying','completed','cancelled') NOT NULL DEFAULT 'planned'");
    }

    public function down(): void
    {
        // Deliberately keeps the status enum: batches may already be raw_issuing.
        Schema::table('production_batches', function (Blueprint $table) {
            $table->dropColumn(['raw_qty_picked', 'raw_qty_rejected', 'raw_qty_returned', 'raw_override_reason', 'raw_short_reason']);
        });
    }
};
