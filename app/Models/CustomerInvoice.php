<?php

namespace App\Models;

use Database\Factories\CustomerInvoiceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['delivery_order_id', 'invoice_date', 'created_by'])]
class CustomerInvoice extends Model
{
    /** @use HasFactory<CustomerInvoiceFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'invoice_date' => 'date',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(DeliveryOrder::class, 'delivery_order_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(CustomerInvoiceLine::class);
    }

    public function paymentAllocations(): HasMany
    {
        return $this->hasMany(CustomerInvoicePaymentAllocation::class);
    }

    public function totalAmount(): int
    {
        if ($this->relationLoaded('lines')) {
            return (int) $this->lines->sum('amount');
        }

        return (int) ($this->getAttribute('lines_sum_amount') ?? $this->lines()->sum('amount'));
    }

    public function amountPaid(): int
    {
        if ($this->relationLoaded('paymentAllocations')) {
            return (int) $this->paymentAllocations->sum('amount');
        }

        return (int) ($this->getAttribute('payment_allocations_sum_amount') ?? $this->paymentAllocations()->sum('amount'));
    }

    public function remainingAmount(): int
    {
        return max(0, $this->totalAmount() - $this->amountPaid());
    }

    public function paymentStatus(): string
    {
        if ($this->totalAmount() > 0 && $this->remainingAmount() === 0) {
            return 'Lunas';
        }

        return $this->amountPaid() > 0 ? 'Dibayar sebagian' : 'Belum dibayar';
    }

    public function paymentStatusBadgeClass(): string
    {
        return match ($this->paymentStatus()) {
            'Lunas' => 'badge-invoice-paid',
            'Dibayar sebagian' => 'badge-invoice-partial',
            default => 'badge-invoice-unpaid',
        };
    }

    public function invoiceNumber(): string
    {
        return 'INV-'.str_pad((string) $this->getKey(), 6, '0', STR_PAD_LEFT);
    }
}
