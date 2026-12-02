<?php

namespace Database\Factories;

use App\Models\Delivery;
use App\Models\DeliveryOrder;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Delivery>
 */
class DeliveryFactory extends Factory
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
            'submitted_by' => User::factory(),
            'delivery_date' => today()->toDateString(),
            'vehicle_plate' => strtoupper(fake()->bothify('??-####')),
            'driver_name' => fake()->name(),
            'loaded_quantity' => 10,
            'unloaded_quantity' => 10,
            'quantity_unit' => DeliveryOrder::UNIT_TON,
            'revenue_trigger' => DeliveryOrder::BILLING_ACCEPTED_UNLOAD,
            'unit_price' => 150000,
            'billable_quantity' => null,
            'revenue_amount' => 0,
            'ticket_reference' => null,
            'status' => Delivery::STATUS_PENDING,
            'reviewed_by' => null,
            'reviewed_at' => null,
            'review_note' => null,
        ];
    }
}
