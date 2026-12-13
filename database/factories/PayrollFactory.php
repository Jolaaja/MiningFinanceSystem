<?php

namespace Database\Factories;

use App\Models\Employee;
use App\Models\Payroll;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Payroll>
 */
class PayrollFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'employee_id' => Employee::factory(),
            'employee_name' => fake()->name(),
            'payroll_month' => now()->startOfMonth()->toDateString(),
            'base_salary_amount' => 5000000,
            'status' => Payroll::STATUS_UNPAID,
            'paid_date' => null,
            'payment_method' => null,
            'payment_evidence_path' => null,
            'paid_by' => null,
            'created_by' => null,
        ];
    }
}
