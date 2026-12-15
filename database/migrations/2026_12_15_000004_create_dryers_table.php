<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dryers', function (Blueprint $table) {
            $table->id();
            $table->string('dryer_code', 20)->unique();
            $table->string('name', 100);
            $table->decimal('capacity_kg', 14, 3)->nullable();
            $table->decimal('min_temp_c', 5, 1)->nullable();
            $table->decimal('max_temp_c', 5, 1)->nullable();
            $table->enum('status', ['available', 'in_use', 'maintenance'])->default('available');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
            $table->index(['is_active', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dryers');
    }
};
