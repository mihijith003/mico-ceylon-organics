<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->string('employee_code', 20)->unique();
            $table->string('name', 150);
            $table->enum('designation', ['peeler', 'cutter', 'machine_operator', 'supervisor', 'other']);
            $table->string('phone', 30)->nullable();
            $table->boolean('status')->default(true);
            $table->foreignId('user_id')->nullable()->unique()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['status', 'designation']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employees');
    }
};
