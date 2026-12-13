<?php

namespace Database\Factories;

use App\Models\CustomerInvoice;
use App\Models\CustomerInvoicePayment;
use App\Models\DeliveryOrderPayment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CustomerInvoicePayment>
 */
class CustomerInvoicePaymentFactory extends Factory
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
            'payment_date' => today()->toDateString(),
            'amount' => 100000,
            'payment_method' => DeliveryOrderPayment::METHOD_TRANSFER,
            'payment_reference' => null,
            'payment_evidence_path' => 'customer-invoice-payments/example/payment.jpg',
            'recorded_by' => User::factory()->state(['role' => 'finance']),
        ];
    }
}
