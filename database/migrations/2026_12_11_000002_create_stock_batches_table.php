<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_batches', function (Blueprint $table) {
            $table->id();
            $table->string('batch_no', 20)->unique();
            $table->foreignId('item_id')->constrained('items');
            $table->foreignId('storage_location_id')->constrained('storage_locations');
            $table->foreignId('uom_id')->constrained('units_of_measure');
            $table->foreignId('grn_id')->nullable()->constrained('grns');
            // FK to grn_items is added after grn_items exists (circular reference).
            $table->unsignedBigInteger('grn_item_id')->nullable();
            $table->date('expiry_date')->nullable();
            $table->decimal('unit_cost', 12, 4)->default(0);
            $table->decimal('qty_on_hand', 12, 3)->default(0);
            $table->enum('status', ['active', 'exhausted'])->default('active');
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_batches');
    }
};