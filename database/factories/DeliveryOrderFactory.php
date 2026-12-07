<?php

namespace Database\Factories;

use App\Models\DeliveryOrder;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DeliveryOrder>
 */
class DeliveryOrderFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'customer_name' => fake()->company(),
            'material_name' => 'Pasir',
            'destination' => fake()->city(),
            'order_date' => today()->toDateString(),
            'ordered_quantity' => 100,
            'quantity_unit' => DeliveryOrder::UNIT_TON,
            'unit_price' => 150000,
            'deposit_percentage' => 0,
            'revenue_trigger' => DeliveryOrder::BILLING_ACCEPTED_UNLOAD,
            'created_by' => User::factory()->state(['role' => 'finance']),
        ];
    }
}
