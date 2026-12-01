<?php

namespace Database\Factories;

use App\Models\ExpenseCategory;
use App\Models\MonthlyBudget;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MonthlyBudget>
 */
class MonthlyBudgetFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'expense_category_id' => ExpenseCategory::factory(),
            'budget_month' => now()->startOfMonth()->toDateString(),
            'amount' => fake()->numberBetween(100000, 10000000),
            'created_by' => User::factory(),
        ];
    }
}
