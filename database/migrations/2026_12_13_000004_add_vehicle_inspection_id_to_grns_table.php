<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('grns', function (Blueprint $table) {
            $table->foreignId('vehicle_inspection_id')
                ->nullable()
                ->after('storage_location_id')
                ->constrained('vehicle_inspections')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('grns', function (Blueprint $table) {
            $table->dropConstrainedForeignId('vehicle_inspection_id');
        });
    }
};
