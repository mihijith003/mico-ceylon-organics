<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('production_fruit_consumptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('production_order_id')->constrained('production_orders')->cascadeOnDelete();
            $table->foreignId('daily_fruit_batch_id')->constrained('daily_fruit_batches');
            $table->foreignId('stock_batch_id')->nullable()->constrained('stock_batches');
            $table->decimal('gross_picked_qty', 12, 3);
            $table->decimal('rotten_qty', 12, 3)->default(0);
            $table->decimal('ripe_qty', 12, 3);
            $table->decimal('peel_qty', 12, 3)->default(0);
            $table->decimal('flesh_qty', 12, 3);
            $table->decimal('seed_waste_qty', 12, 3)->default(0);
            $table->decimal('batch_unit_cost', 12, 4);
            $table->decimal('consumed_raw_cost', 14, 2);
            $table->decimal('effective_flesh_cost_per_kg', 12, 4);
            $table->text('remarks')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('production_fruit_consumptions');
    }
};
