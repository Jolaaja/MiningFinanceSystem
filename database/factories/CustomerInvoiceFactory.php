<?php

namespace Database\Factories;

use App\Models\CustomerInvoice;
use App\Models\DeliveryOrder;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CustomerInvoice>
 */
class CustomerInvoiceFactory extends Factory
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
            'invoice_date' => today()->toDateString(),
            'created_by' => User::factory()->state(['role' => 'finance']),
        ];
    }
}
