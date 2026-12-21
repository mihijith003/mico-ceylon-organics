<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const TYPES = [
        'GRN_IN', 'PRODUCTION_IN', 'PRODUCTION_OUT', 'SALE_OUT',
        'ADJUSTMENT_IN', 'ADJUSTMENT_OUT', 'TRANSFER_IN', 'TRANSFER_OUT',
        'GRADE_OUT', 'GRADE_IN',
    ];

    public function up(): void
    {
        // Re-grading moves stock between grades with GRADE_OUT / GRADE_IN rows. Existing rows are not touched.
        $list = "'" . implode("','", self::TYPES) . "'";
        DB::statement("ALTER TABLE stock_transactions MODIFY transaction_type ENUM({$list}) NOT NULL");
    }

    public function down(): void
    {
        // Deliberately empty: shrinking the enum could destroy ledger rows.
    }
};
