<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per lot (stock batch) per round. `qty` stays and always equals `qty_ripe`.
        Schema::table('production_batch_raw_issues', function (Blueprint $table) {
            $table->decimal('qty_picked', 14, 3)->default(0)->after('qty');
            $table->decimal('qty_ripe', 14, 3)->default(0)->after('qty_picked');
            $table->decimal('qty_unripe_returned', 14, 3)->default(0)->after('qty_ripe');
            $table->decimal('qty_rotten', 14, 3)->default(0)->after('qty_unripe_returned');
            $table->decimal('qty_damaged', 14, 3)->default(0)->after('qty_rotten');
            $table->foreignId('sorted_by_employee_id')->nullable()->after('issued_by')->constrained('employees');
            $table->dateTime('sorted_at')->nullable()->after('sorted_by_employee_id');
            $table->unsignedSmallInteger('issue_round')->default(1)->after('sorted_at');
            $table->string('waste_reason', 100)->nullable()->after('issue_round');
            $table->text('notes')->nullable()->after('waste_reason');
            $table->dateTime('reversed_at')->nullable()->after('notes');
            $table->foreignId('reversed_by')->nullable()->after('reversed_at')->constrained('users');
            $table->text('reversal_reason')->nullable()->after('reversed_by');

            $table->index(['production_batch_id', 'issue_round'], 'idx_raw_issues_batch_round');
        });

        // Existing issues: everything issued counts as ripe, nothing sorted out. The sorter stays empty = "no sorting recorded".
        DB::table('production_batch_raw_issues')
            ->where('qty_picked', 0)->where('qty', '>', 0)
            ->update([
                'qty_picked' => DB::raw('qty'),
                'qty_ripe'   => DB::raw('qty'),
                'sorted_at'  => DB::raw('created_at'),
            ]);

        // After the backfill, so existing rows satisfy it.
        DB::statement('ALTER TABLE production_batch_raw_issues ADD CONSTRAINT chk_raw_issue_sorting_sum
            CHECK (qty_picked = qty_ripe + qty_unripe_returned + qty_rotten + qty_damaged)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE production_batch_raw_issues DROP CHECK chk_raw_issue_sorting_sum');

        Schema::table('production_batch_raw_issues', function (Blueprint $table) {
            // The foreign key on production_batch_id relies on this index: give it a plain one before dropping.
            $table->index('production_batch_id', 'idx_raw_issues_batch');
            $table->dropIndex('idx_raw_issues_batch_round');
            $table->dropConstrainedForeignId('reversed_by');
            $table->dropConstrainedForeignId('sorted_by_employee_id');
            $table->dropColumn([
                'qty_picked', 'qty_ripe', 'qty_unripe_returned', 'qty_rotten', 'qty_damaged',
                'sorted_at', 'issue_round', 'waste_reason', 'notes', 'reversed_at', 'reversal_reason',
            ]);
        });
    }
};
