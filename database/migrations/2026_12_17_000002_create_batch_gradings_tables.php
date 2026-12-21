<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One grading row per production batch, ever: draft -> finalized (Admin can reopen it to draft).
        Schema::create('batch_gradings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('production_batch_id')->unique()->constrained('production_batches');
            $table->dateTime('graded_at');
            $table->foreignId('graded_by_employee_id')->nullable()->constrained('employees');
            $table->decimal('total_dried_qty', 14, 3);
            $table->text('unaccounted_reason')->nullable();
            $table->decimal('tolerance_percent', 5, 2)->nullable();
            $table->text('notes')->nullable();
            $table->enum('status', ['draft', 'finalized'])->default('draft');
            $table->foreignId('finalized_by')->nullable()->constrained('users');
            $table->dateTime('finalized_at')->nullable();
            $table->foreignId('reopened_by')->nullable()->constrained('users');
            $table->dateTime('reopened_at')->nullable();
            $table->text('reopen_reason')->nullable();
            $table->foreignId('recorded_by')->constrained('users');
            $table->timestamps();

            $table->index(['status', 'graded_at']);
        });

        Schema::create('batch_grading_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('batch_grading_id')->constrained('batch_gradings')->cascadeOnDelete();
            $table->foreignId('grade_id')->constrained('grades');
            $table->decimal('qty', 14, 3);
            $table->text('remarks')->nullable();
            // Filled when the batch is completed (sellable grades only): the stock batch made for this grade.
            $table->foreignId('stock_batch_id')->nullable()->constrained('stock_batches');
            $table->timestamps();

            $table->unique(['batch_grading_id', 'grade_id']);
            $table->index('grade_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('batch_grading_lines');
        Schema::dropIfExists('batch_gradings');
    }
};
