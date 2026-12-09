<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('grn_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('grn_id')->constrained('grns')->cascadeOnDelete();
            $table->foreignId('purchase_order_item_id')->constrained('purchase_order_items');
            $table->foreignId('item_id')->constrained('items');
            $table->foreignId('uom_id')->constrained('units_of_measure');
            $table->foreignId('storage_location_id')->nullable()->constrained('storage_locations');
            $table->foreignId('stock_batch_id')->nullable()->constrained('stock_batches');
            $table->decimal('qty_received', 12, 3);
            $table->decimal('qty_rejected', 12, 3)->default(0);
            $table->decimal('qty_accepted', 12, 3);
            $table->decimal('unit_cost', 12, 4)->default(0);
            $table->date('expiry_date')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::table('stock_batches', function (Blueprint $table) {
            $table->foreign('grn_item_id')->references('id')->on('grn_items');
        });
    }

    public function down(): void
    {
        Schema::table('stock_batches', function (Blueprint $table) {
            $table->dropForeign(['grn_item_id']);
        });
        Schema::dropIfExists('grn_items');
    }
};