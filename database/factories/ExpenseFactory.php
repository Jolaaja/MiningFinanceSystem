<?php

namespace Database\Factories;

use App\Models\Equipment;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Expense>
 */
class ExpenseFactory extends Factory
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
            'equipment_id' => Equipment::factory(),
            'user_id' => User::factory(),
            'amount' => fake()->numberBetween(10000, 5000000),
            'planned_payment_method' => Expense::PAYMENT_METHOD_TRANSFER,
            'expense_date' => fake()->date(),
            'description' => fake()->sentence(),
            'status' => Expense::STATUS_PENDING,
        ];
    }
}
