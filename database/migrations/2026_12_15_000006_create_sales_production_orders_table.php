<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Separate from the costing module's `production_orders` table.
        Schema::create('sales_production_orders', function (Blueprint $table) {
            $table->id();
            $table->string('prd_number', 20)->unique();
            $table->foreignId('sales_order_id')->constrained('sales_orders');
            $table->foreignId('sales_order_item_id')->constrained('sales_order_items');
            $table->foreignId('item_id')->constrained('items');
            $table->foreignId('raw_item_id')->constrained('items');
            $table->decimal('qty_target', 14, 3);
            $table->decimal('yield_ratio', 8, 3);
            $table->decimal('raw_qty_required', 14, 3);
            $table->decimal('qty_completed', 14, 3)->default(0);
            $table->enum('status', ['planned', 'in_progress', 'completed', 'cancelled'])->default('planned');
            $table->date('target_date')->nullable();
            $table->text('notes')->nullable();
            $table->text('close_reason')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users');
            $table->dateTime('closed_at')->nullable();
            $table->text('cancel_reason')->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
            $table->index(['status', 'target_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_production_orders');
    }
};
