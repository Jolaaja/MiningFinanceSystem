<?php

namespace Database\Factories;

use App\Models\OtherIncome;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OtherIncome>
 */
class OtherIncomeFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'income_type' => OtherIncome::TYPE_OTHER,
            'source' => fake()->sentence(3),
            'received_from' => fake()->company(),
            'income_date' => today()->toDateString(),
            'amount' => fake()->numberBetween(10000, 1000000),
            'description' => fake()->sentence(),
            'evidence_path' => 'other-incomes/evidence.jpg',
            'submitted_by' => User::factory()->state(['role' => 'operator']),
            'status' => OtherIncome::STATUS_PENDING,
        ];
    }
}
