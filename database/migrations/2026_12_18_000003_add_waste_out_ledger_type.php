<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Appends WASTE_OUT to whatever the enum holds now, so it never removes GRADE_OUT / GRADE_IN or anything else.
        $column = DB::selectOne("SHOW COLUMNS FROM stock_transactions WHERE Field = 'transaction_type'");
        preg_match_all("/'([^']+)'/", $column->Type, $found);
        $types = $found[1];

        if (in_array('WASTE_OUT', $types, true)) {
            return;
        }

        $types[] = 'WASTE_OUT';
        $list = "'" . implode("','", $types) . "'";
        DB::statement("ALTER TABLE stock_transactions MODIFY transaction_type ENUM({$list}) NOT NULL");
    }

    public function down(): void
    {
        // Deliberately empty: shrinking the enum could destroy ledger rows.
    }
};
