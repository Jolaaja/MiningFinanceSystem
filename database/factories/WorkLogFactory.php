<?php

namespace Database\Factories;

use App\Models\Equipment;
use App\Models\User;
use App\Models\WorkLog;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WorkLog>
 */
class WorkLogFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'equipment_id' => Equipment::factory(),
            'user_id' => User::factory(),
            'work_date' => fake()->date(),
            'start_time' => '07:00',
            'end_time' => '17:00',
            'description' => fake()->sentence(),
            'meter_start' => null,
            'meter_end' => null,
            'status' => WorkLog::STATUS_PENDING,
        ];
    }
}
