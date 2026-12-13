<?php

namespace Database\Factories;

use App\Models\Payroll;
use App\Models\PayrollItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PayrollItem>
 */
class PayrollItemFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'payroll_id' => Payroll::factory(),
            'item_type' => PayrollItem::TYPE_EARNING,
            'description' => fake()->words(2, true),
            'amount' => 250000,
        ];
    }
}
