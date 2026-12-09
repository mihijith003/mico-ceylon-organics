<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('grns', function (Blueprint $table) {
            $table->id();
            $table->string('grn_number', 20)->unique();
            $table->foreignId('purchase_order_id')->constrained('purchase_orders');
            $table->date('received_date');
            $table->foreignId('received_by')->constrained('users');
            $table->foreignId('storage_location_id')->constrained('storage_locations');
            $table->text('notes')->nullable();
            $table->enum('status', ['draft', 'completed'])->default('draft');
            $table->timestamps();
            $table->softDeletes();
        });

        // Make sure the GRN and BAT counters exist without resetting existing ones.
        foreach (['GRN', 'BAT'] as $prefix) {
            if (! DB::table('code_counters')->where('prefix', $prefix)->exists()) {
                DB::table('code_counters')->insert([
                    'prefix' => $prefix, 'last_number' => 0, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('grns');
    }
};