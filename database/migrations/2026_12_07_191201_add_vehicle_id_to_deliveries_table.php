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
        Schema::table('deliveries', function (Blueprint $table) {
            $table->foreignId('vehicle_id')->nullable()->constrained()->nullOnDelete();
        });

        DB::table('deliveries')
            ->select(['id', 'vehicle_type', 'vehicle_plate'])
            ->whereNotNull('vehicle_type')
            ->whereNotNull('vehicle_plate')
            ->orderBy('id')
            ->chunkById(200, function ($deliveries): void {
                foreach ($deliveries as $delivery) {
                    $plateNumber = mb_strtoupper(trim($delivery->vehicle_plate));

                    if (
                        $plateNumber === ''
                        || ! in_array($delivery->vehicle_type, ['dump_truck', 'colt_diesel'], true)
                    ) {
                        continue;
                    }

                    $vehicleId = DB::table('vehicles')
                        ->where('plate_number', $plateNumber)
                        ->value('id');

                    if ($vehicleId === null) {
                        $now = now();
                        $vehicleId = DB::table('vehicles')->insertGetId([
                            'vehicle_type' => $delivery->vehicle_type,
                            'plate_number' => $plateNumber,
                            'is_active' => true,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                    }

                    DB::table('deliveries')
                        ->where('id', $delivery->id)
                        ->update(['vehicle_id' => $vehicleId]);
                }
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('deliveries', function (Blueprint $table) {
            $table->dropForeign(['vehicle_id']);
            $table->dropColumn('vehicle_id');
        });
    }
};
