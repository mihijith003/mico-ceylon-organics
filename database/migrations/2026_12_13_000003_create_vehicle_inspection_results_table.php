<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vehicle_inspection_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_inspection_id')->constrained('vehicle_inspections')->cascadeOnDelete();
            $table->foreignId('checklist_item_id')->constrained('vehicle_inspection_checklist_items');
            $table->boolean('is_compliant');
            $table->string('comments', 500)->nullable();
            $table->timestamps();
            $table->unique(['vehicle_inspection_id', 'checklist_item_id'], 'vi_results_inspection_item_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicle_inspection_results');
    }
};
