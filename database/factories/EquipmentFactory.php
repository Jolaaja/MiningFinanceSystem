<?php

namespace Database\Factories;

use App\Models\Equipment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Equipment>
 */
class EquipmentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => fake()->unique()->bothify('DT-###'),
            'name' => fake()->words(2, true),
            'type' => 'dump_truck',
            'plate_number' => fake()->bothify('?? #### ??'),
            'is_active' => true,
            'uses_hour_meter' => false,
            'current_hour_meter' => null,
            'service_interval_hours' => null,
        ];
    }
}
