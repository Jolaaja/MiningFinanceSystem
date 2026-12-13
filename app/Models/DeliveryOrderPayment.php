<?php

namespace App\Models;

use Database\Factories\DeliveryOrderPaymentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

#[Fillable([
    'delivery_order_id',
    'payment_date',
    'amount',
    'payment_method',
    'payment_reference',
    'payment_evidence_path',
    'recorded_by',
])]
class DeliveryOrderPayment extends Model
{
    public const METHOD_TRANSFER = 'transfer';

    public const METHOD_CASH = 'cash';

    /** @use HasFactory<DeliveryOrderPaymentFactory> */
    use HasFactory;

    public function paymentMethodLabel(): string
    {
        return match ($this->payment_method) {
            self::METHOD_TRANSFER => 'Transfer',
            self::METHOD_CASH => 'Tunai',
            default => 'Belum dicatat',
        };
    }

    protected function casts(): array
    {
        return [
            'payment_date' => 'date',
            'amount' => 'integer',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(DeliveryOrder::class, 'delivery_order_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function invoiceAllocations(): HasMany
    {
        return $this->hasMany(CustomerInvoicePaymentAllocation::class, 'delivery_order_payment_id');
    }

    public function photoEvidences(): MorphMany
    {
        return $this->morphMany(PhotoEvidence::class, 'evidenceable');
    }
}
