<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('equipment', function (Blueprint $table): void {
            $table->boolean('uses_hour_meter')->default(false);
            $table->decimal('current_hour_meter', total: 10, places: 1)->nullable();
            $table->decimal('service_interval_hours', total: 10, places: 1)->nullable();
        });

        Schema::table('work_logs', function (Blueprint $table): void {
            $table->decimal('meter_start', total: 10, places: 1)->nullable();
            $table->decimal('meter_end', total: 10, places: 1)->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('work_logs', function (Blueprint $table): void {
            $table->dropColumn(['meter_start', 'meter_end']);
        });

        Schema::table('equipment', function (Blueprint $table): void {
            $table->dropColumn(['uses_hour_meter', 'current_hour_meter', 'service_interval_hours']);
        });
    }
};
