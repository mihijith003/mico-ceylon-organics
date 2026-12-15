<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('production_batches', function (Blueprint $table) {
            $table->id();
            $table->string('batch_no', 20)->unique();
            $table->foreignId('sales_production_order_id')->constrained('sales_production_orders');
            $table->date('batch_date');
            $table->decimal('planned_qty', 14, 3);
            $table->decimal('yield_ratio', 8, 3);
            $table->decimal('raw_qty_planned', 14, 3);
            $table->decimal('raw_qty_issued', 14, 3)->default(0);
            $table->decimal('actual_finished_qty', 14, 3)->nullable();
            $table->decimal('actual_yield_ratio', 8, 3)->nullable();
            $table->enum('status', ['planned', 'raw_issued', 'cutting', 'drying', 'completed', 'cancelled'])->default('planned');
            $table->foreignId('finished_stock_batch_id')->nullable()->constrained('stock_batches');
            $table->text('override_reason')->nullable();
            $table->text('cancel_reason')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->foreignId('completed_by')->nullable()->constrained('users');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
            $table->index(['sales_production_order_id', 'status']);
            $table->index('batch_date');
            $table->index(['status', 'completed_at']);
        });

        Schema::create('production_batch_raw_issues', function (Blueprint $table) {
            $table->id();
            $table->foreignId('production_batch_id')->constrained('production_batches');
            $table->foreignId('stock_batch_id')->constrained('stock_batches');
            $table->decimal('qty', 14, 3);
            $table->decimal('unit_cost', 12, 4);
            $table->foreignId('issued_by')->constrained('users');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('production_batch_raw_issues');
        Schema::dropIfExists('production_batches');
    }
};
