<?php

namespace Database\Factories;

use App\Models\CustomerInvoiceLine;
use App\Models\Delivery;
use App\Models\DeliveryOrder;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CustomerInvoiceLine>
 */
class CustomerInvoiceLineFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'customer_invoice_id' => CustomerInvoice::factory(),
            'delivery_id' => Delivery::factory(),
            'delivery_date' => today()->toDateString(),
            'vehicle_plate' => strtoupper(fake()->bothify('??-####')),
            'driver_name' => fake()->name(),
            'billable_quantity' => 10,
            'quantity_unit' => DeliveryOrder::UNIT_TON,
            'unit_price' => 150000,
            'amount' => 1500000,
            'ticket_reference' => null,
        ];
    }
}
