<?php

namespace Database\Factories;

use App\Models\DeliveryOrder;
use App\Models\DeliveryOrderPayment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DeliveryOrderPayment>
 */
class DeliveryOrderPaymentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'delivery_order_id' => DeliveryOrder::factory(),
            'payment_date' => today()->toDateString(),
            'amount' => 500000,
            'payment_method' => DeliveryOrderPayment::METHOD_TRANSFER,
            'payment_reference' => fake()->bothify('PAY-#####'),
            'recorded_by' => User::factory()->state(['role' => 'finance']),
        ];
    }
}
