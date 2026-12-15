<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_orders', function (Blueprint $table) {
            $table->id();
            $table->string('so_number', 20)->unique();
            $table->foreignId('customer_id')->constrained('customers');
            $table->date('order_date');
            $table->date('required_date')->nullable();
            $table->enum('source', ['admin', 'customer_portal']);
            $table->enum('status', ['draft', 'submitted', 'approved', 'rejected', 'in_production', 'completed', 'cancelled'])->default('draft');
            $table->dateTime('submitted_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users');
            $table->dateTime('approved_at')->nullable();
            $table->text('rejected_reason')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
            $table->softDeletes();
            $table->index(['customer_id', 'status']);
            $table->index(['status', 'required_date']);
            $table->index('order_date');
        });

        Schema::create('sales_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sales_order_id')->constrained('sales_orders')->cascadeOnDelete();
            $table->foreignId('item_id')->constrained('items');
            $table->foreignId('uom_id')->constrained('units_of_measure');
            $table->decimal('qty_ordered', 14, 3);
            $table->decimal('unit_price', 12, 4)->nullable();
            $table->decimal('qty_produced', 14, 3)->default(0);
            $table->text('remarks')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_order_items');
        Schema::dropIfExists('sales_orders');
    }
};
