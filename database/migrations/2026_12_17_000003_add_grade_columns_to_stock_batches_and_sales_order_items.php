<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Null = stock created before grading existed (or raw stock, which has no grade).
        Schema::table('stock_batches', function (Blueprint $table) {
            $table->foreignId('grade_id')->nullable()->after('storage_location_id')->constrained('grades');
            $table->index(['item_id', 'grade_id']);
        });

        // Null = any sellable grade.
        Schema::table('sales_order_items', function (Blueprint $table) {
            $table->foreignId('required_grade_id')->nullable()->after('uom_id')->constrained('grades');
        });
    }

    public function down(): void
    {
        Schema::table('sales_order_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('required_grade_id');
        });
        Schema::table('stock_batches', function (Blueprint $table) {
            $table->dropIndex(['item_id', 'grade_id']);
            $table->dropConstrainedForeignId('grade_id');
        });
    }
};
