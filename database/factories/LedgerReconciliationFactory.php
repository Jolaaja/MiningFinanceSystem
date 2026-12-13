<?php

namespace Database\Factories;

use App\Models\LedgerReconciliation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LedgerReconciliation>
 */
class LedgerReconciliationFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'transaction_type' => 'customer_payment',
            'transaction_id' => 1,
            'reconciled_by' => User::factory()->state(['role' => 'finance']),
            'reconciled_at' => now(),
            'note' => null,
        ];
    }
}
