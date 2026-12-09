<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('items', function (Blueprint $table) {
            $table->id();
            $table->string('item_code', 20)->unique();
            $table->string('name', 200);
            $table->text('description')->nullable();
            $table->enum('item_type', ['raw_fruit', 'finished_product', 'packaging']);
            $table->foreignId('item_category_id')->nullable()->constrained('item_categories')->nullOnDelete();
            $table->foreignId('uom_id')->constrained('units_of_measure');
            $table->string('fruit_variety', 150)->nullable();
            $table->decimal('reorder_level', 12, 3)->default(0);
            $table->unsignedInteger('shelf_life_days')->nullable();
            $table->decimal('standard_cost', 12, 4)->default(0);
            $table->decimal('selling_price', 12, 4)->default(0);
            $table->boolean('status')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('items');
    }
};
