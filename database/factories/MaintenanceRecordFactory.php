<?php

namespace Database\Factories;

use App\Models\Equipment;
use App\Models\MaintenanceRecord;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MaintenanceRecord>
 */
class MaintenanceRecordFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'equipment_id' => Equipment::factory()->state(['uses_hour_meter' => true]),
            'serviced_at' => fake()->date(),
            'meter_reading' => fake()->randomFloat(1, 0, 100000),
            'description' => fake()->sentence(),
            'created_by' => User::factory(),
        ];
    }
}
