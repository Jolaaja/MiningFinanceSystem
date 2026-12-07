<?php

namespace Database\Factories;

use App\Models\Delivery;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Vehicle>
 */
class VehicleFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'vehicle_type' => fake()->randomElement([
                Delivery::VEHICLE_DUMP_TRUCK,
                Delivery::VEHICLE_COLT_DIESEL,
            ]),
            'plate_number' => fake()->unique()->bothify('?? #### ??'),
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['is_active' => false]);
    }
}
