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
        if (Schema::hasTable('audit_logs')) {
            DB::table('audit_logs')->where('event', 'maintenance.created')->delete();
        }

        Schema::dropIfExists('maintenance_records');

        if (Schema::hasColumn('equipment', 'service_interval_hours')) {
            Schema::table('equipment', function (Blueprint $table): void {
                $table->dropColumn('service_interval_hours');
            });
        }
    }

    /**
     * Reverse the migrations.
     * Restores the schema only; deleted service history cannot be recovered.
     */
    public function down(): void
    {
        if (! Schema::hasColumn('equipment', 'service_interval_hours')) {
            Schema::table('equipment', function (Blueprint $table): void {
                $table->decimal('service_interval_hours', total: 10, places: 1)->nullable();
            });
        }

        if (! Schema::hasTable('maintenance_records')) {
            Schema::create('maintenance_records', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('equipment_id')->constrained()->restrictOnDelete();
                $table->date('serviced_at')->index();
                $table->decimal('meter_reading', total: 10, places: 1);
                $table->text('description');
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['equipment_id', 'id']);
            });
        }
    }
};
