<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('daily_fruit_batch_sources', function (Blueprint $table) {
            $table->id();
            $table->foreignId('daily_fruit_batch_id')->constrained('daily_fruit_batches')->cascadeOnDelete();
            $table->foreignId('stock_batch_id')->constrained('stock_batches');
            $table->foreignId('grn_id')->nullable()->constrained('grns');
            $table->foreignId('supplier_id')->nullable()->constrained('suppliers');
            $table->decimal('allocated_qty', 12, 3);
            $table->decimal('unit_cost', 12, 4);
            $table->decimal('line_cost', 14, 2);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_fruit_batch_sources');
    }
};
