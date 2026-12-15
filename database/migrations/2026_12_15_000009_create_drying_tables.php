<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('drying_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('production_batch_id')->constrained('production_batches');
            $table->foreignId('dryer_id')->constrained('dryers');
            $table->decimal('loaded_qty', 14, 3);
            $table->foreignId('loaded_by_employee_id')->constrained('employees');
            $table->dateTime('loaded_at');
            $table->decimal('min_temp_c', 5, 1)->nullable();
            $table->decimal('max_temp_c', 5, 1)->nullable();
            $table->dateTime('unloaded_at')->nullable();
            $table->foreignId('unloaded_by_employee_id')->nullable()->constrained('employees');
            $table->decimal('dried_qty_out', 14, 3)->nullable();
            $table->enum('status', ['running', 'completed', 'aborted'])->default('running');
            $table->text('notes')->nullable();
            $table->foreignId('recorded_by')->constrained('users');
            $table->timestamps();
            $table->index(['dryer_id', 'status']);
            $table->index(['production_batch_id', 'status']);
        });

        // Append-only readings.
        Schema::create('dryer_temperature_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('drying_run_id')->constrained('drying_runs');
            $table->foreignId('dryer_id')->constrained('dryers');
            $table->dateTime('recorded_at');
            $table->decimal('temperature_c', 5, 1);
            $table->foreignId('recorded_by_employee_id')->constrained('employees');
            $table->foreignId('recorded_by')->constrained('users');
            $table->boolean('is_out_of_range')->default(false);
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['dryer_id', 'recorded_at']);
            $table->index(['drying_run_id', 'recorded_at']);
            $table->index('is_out_of_range');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dryer_temperature_logs');
        Schema::dropIfExists('drying_runs');
    }
};
