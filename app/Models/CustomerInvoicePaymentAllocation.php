<?php

namespace App\Models;

use Database\Factories\CustomerInvoicePaymentAllocationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'customer_invoice_id',
    'delivery_order_payment_id',
    'amount',
    'allocated_by',
])]
class CustomerInvoicePaymentAllocation extends Model
{
    /** @use HasFactory<CustomerInvoicePaymentAllocationFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
        ];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(CustomerInvoice::class, 'customer_invoice_id');
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(DeliveryOrderPayment::class, 'delivery_order_payment_id');
    }

    public function allocator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'allocated_by');
    }
}
