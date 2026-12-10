<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('production_packaging_consumptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('production_order_id')->constrained('production_orders')->cascadeOnDelete();
            $table->foreignId('item_id')->constrained('items');
            $table->foreignId('stock_batch_id')->constrained('stock_batches');
            $table->foreignId('uom_id')->constrained('units_of_measure');
            $table->decimal('qty_used', 12, 3);
            $table->decimal('unit_cost', 12, 4);
            $table->decimal('total_cost', 14, 2);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('production_packaging_consumptions');
    }
};
