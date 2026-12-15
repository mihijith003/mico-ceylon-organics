<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('items', function (Blueprint $table) {
            // Raw fruit a finished product is made from, and kg raw per 1 kg finished.
            $table->foreignId('source_item_id')->nullable()->after('fruit_variety')->constrained('items');
            $table->decimal('yield_ratio', 8, 3)->nullable()->default(15)->after('source_item_id');
        });

        // The default must not give a yield to raw fruit or packaging rows.
        DB::table('items')->where('item_type', '!=', 'finished_product')->update(['yield_ratio' => null]);
    }

    public function down(): void
    {
        Schema::table('items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('source_item_id');
            $table->dropColumn('yield_ratio');
        });
    }
};
