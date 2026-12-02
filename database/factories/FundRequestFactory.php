<?php

namespace Database\Factories;

use App\Models\ExpenseCategory;
use App\Models\FundRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FundRequest>
 */
class FundRequestFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'expense_category_id' => ExpenseCategory::factory(),
            'equipment_id' => null,
            'needed_by' => today()->addDays(2)->toDateString(),
            'requested_amount' => fake()->numberBetween(10000, 5000000),
            'purpose' => fake()->sentence(),
            'status' => FundRequest::STATUS_PENDING,
        ];
    }
}
