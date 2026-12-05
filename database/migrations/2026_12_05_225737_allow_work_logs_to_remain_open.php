<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('work_logs', function (Blueprint $table): void {
            $table->time('end_time')->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::table('work_logs')->where('status', 'in_progress')->exists()) {
            throw new RuntimeException('Complete active work logs before rolling back this migration.');
        }

        Schema::table('work_logs', function (Blueprint $table): void {
            $table->time('end_time')->nullable(false)->change();
        });
    }
};
