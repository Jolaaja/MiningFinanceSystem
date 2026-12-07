<?php

namespace Database\Seeders;

use App\Models\Delivery;
use App\Models\Vehicle;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class VehicleSeeder extends Seeder
{
    public function run(): void
    {
        Delivery::query()
            ->whereNull('vehicle_id')
            ->whereNotNull('vehicle_type')
            ->whereNotNull('vehicle_plate')
            ->orderBy('id')
            ->chunkById(200, function ($deliveries): void {
                foreach ($deliveries as $delivery) {
                    $plateNumber = mb_strtoupper(trim($delivery->vehicle_plate));

                    if (
                        $plateNumber === ''
                        || ! array_key_exists($delivery->vehicle_type, Delivery::vehicleTypes())
                    ) {
                        continue;
                    }

                    $vehicle = Vehicle::query()->firstOrCreate(
                        ['plate_number' => $plateNumber],
                        [
                            'vehicle_type' => $delivery->vehicle_type,
                            'is_active' => true,
                        ],
                    );

                    DB::table('deliveries')
                        ->where('id', $delivery->id)
                        ->update(['vehicle_id' => $vehicle->id]);
                }
            });
    }
}
