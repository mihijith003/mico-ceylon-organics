<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('production_orders', function (Blueprint $table) {
            $table->id();
            $table->string('production_number', 20)->unique();
            $table->string('order_reference', 100)->nullable();
            $table->foreignId('customer_id')->nullable()->constrained('customers');
            $table->enum('process_type', ['dehydrated', 'bottled']);
            $table->date('production_date');
            $table->foreignId('finished_item_id')->constrained('items');
            $table->foreignId('finished_uom_id')->constrained('units_of_measure');
            $table->foreignId('target_storage_location_id')->constrained('storage_locations');
            $table->decimal('finished_qty_produced', 12, 3)->default(0);
            $table->foreignId('finished_stock_batch_id')->nullable()->constrained('stock_batches');
            $table->decimal('total_gross_fruit_qty', 12, 3)->default(0);
            $table->decimal('total_rotten_qty', 12, 3)->default(0);
            $table->decimal('total_ripe_qty', 12, 3)->default(0);
            $table->decimal('total_peel_qty', 12, 3)->default(0);
            $table->decimal('total_flesh_qty', 12, 3)->default(0);
            $table->decimal('total_seed_waste_qty', 12, 3)->default(0);
            $table->decimal('raw_fruit_cost', 14, 2)->default(0);
            $table->decimal('packaging_cost', 14, 2)->default(0);
            $table->decimal('labor_cost', 14, 2)->default(0);
            $table->decimal('utility_energy_cost', 14, 2)->default(0);
            $table->decimal('other_overhead_cost', 14, 2)->default(0);
            $table->decimal('total_production_cost', 14, 2)->default(0);
            $table->decimal('effective_flesh_unit_cost', 12, 4)->default(0);
            $table->decimal('finished_unit_cost', 12, 4)->default(0);
            $table->enum('status', ['draft', 'completed', 'cancelled'])->default('draft');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('production_orders');
    }
};
