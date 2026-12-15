<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cutting_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('production_batch_id')->constrained('production_batches');
            $table->foreignId('cut_shape_id')->constrained('cut_shapes');
            $table->foreignId('cutter_employee_id')->constrained('employees');
            $table->foreignId('peeler_employee_id')->nullable()->constrained('employees');
            $table->dateTime('started_at');
            $table->dateTime('ended_at')->nullable();
            $table->decimal('qty_in', 14, 3);
            $table->decimal('qty_out', 14, 3)->nullable();
            $table->decimal('waste_qty', 14, 3)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('recorded_by')->constrained('users');
            $table->text('time_correction_reason')->nullable();
            $table->foreignId('corrected_by')->nullable()->constrained('users');
            $table->dateTime('corrected_at')->nullable();
            $table->timestamps();
            $table->index(['cutter_employee_id', 'started_at']);
            $table->index(['cut_shape_id', 'started_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cutting_logs');
    }
};
