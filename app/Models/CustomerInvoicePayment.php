<?php

namespace App\Models;

use Database\Factories\CustomerInvoicePaymentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'customer_invoice_id',
    'payment_date',
    'amount',
    'payment_method',
    'payment_reference',
    'payment_evidence_path',
    'recorded_by',
])]
class CustomerInvoicePayment extends Model
{
    /** @use HasFactory<CustomerInvoicePaymentFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'payment_date' => 'date',
            'amount' => 'integer',
        ];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(CustomerInvoice::class, 'customer_invoice_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function paymentMethodLabel(): string
    {
        return match ($this->payment_method) {
            DeliveryOrderPayment::METHOD_TRANSFER => 'Transfer',
            DeliveryOrderPayment::METHOD_CASH => 'Tunai',
            default => 'Belum dicatat',
        };
    }
}
