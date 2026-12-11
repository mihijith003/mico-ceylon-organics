<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('daily_fruit_batches', function (Blueprint $table) {
            $table->id();
            $table->string('batch_code', 20)->unique();
            $table->string('batch_label', 100);
            $table->date('intake_date');
            $table->foreignId('item_id')->constrained('items');
            $table->foreignId('uom_id')->constrained('units_of_measure');
            $table->decimal('total_received_qty', 12, 3)->default(0);
            $table->decimal('qty_remaining', 12, 3)->default(0);
            $table->decimal('total_raw_cost', 14, 2)->default(0);
            $table->decimal('weighted_unit_cost', 12, 4)->default(0);
            $table->enum('status', ['open', 'in_processing', 'exhausted'])->default('open');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
            $table->softDeletes();
            $table->index(['item_id', 'intake_date']);
        });

        foreach (['FB', 'PRD'] as $prefix) {
            if (! DB::table('code_counters')->where('prefix', $prefix)->exists()) {
                DB::table('code_counters')->insert([
                    'prefix' => $prefix, 'last_number' => 0, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_fruit_batches');
    }
};
