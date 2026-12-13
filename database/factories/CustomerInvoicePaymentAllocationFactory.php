<?php

namespace Database\Factories;

use App\Models\CustomerInvoice;
use App\Models\CustomerInvoicePaymentAllocation;
use App\Models\DeliveryOrderPayment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CustomerInvoicePaymentAllocation>
 */
class CustomerInvoicePaymentAllocationFactory extends Factory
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
            'delivery_order_payment_id' => DeliveryOrderPayment::factory(),
            'amount' => 100000,
            'allocated_by' => User::factory()->state(['role' => 'finance']),
        ];
    }

    public function forInvoiceAndPayment(CustomerInvoice $invoice, DeliveryOrderPayment $payment): static
    {
        return $this->state([
            'customer_invoice_id' => $invoice->id,
            'delivery_order_payment_id' => $payment->id,
        ]);
    }
}
