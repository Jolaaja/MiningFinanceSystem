<?php

namespace App\Models;

use Database\Factories\CustomerInvoiceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'delivery_order_id',
    'invoice_date',
    'due_date',
    'paper_size',
    'recipient_label',
    'customer_name',
    'customer_address',
    'customer_email',
    'customer_phone',
    'customer_reference',
    'payment_terms',
    'notes',
    'created_by',
])]
class CustomerInvoice extends Model
{
    public const PAPER_SIZE_A4 = 'a4';

    public const PAPER_SIZE_A5 = 'a5';

    public const PAPER_SIZE_LETTER = 'letter';

    public const RECIPIENT_LABEL_TAGIHAN_UNTUK = 'tagihan_untuk';

    public const RECIPIENT_LABEL_KEPADA_YTH = 'kepada_yth';

    public const RECIPIENT_LABEL_BILL_TO = 'bill_to';

    public const DEFAULT_RECIPIENT_LABEL = self::RECIPIENT_LABEL_TAGIHAN_UNTUK;

    public const RECIPIENT_LABELS = [
        self::RECIPIENT_LABEL_TAGIHAN_UNTUK => 'Tagihan untuk',
        self::RECIPIENT_LABEL_KEPADA_YTH => 'Kepada Yth.',
        self::RECIPIENT_LABEL_BILL_TO => 'Bill To',
    ];

    public const PAPER_SIZES = [
        self::PAPER_SIZE_A4,
        self::PAPER_SIZE_A5,
        self::PAPER_SIZE_LETTER,
    ];

    /** @use HasFactory<CustomerInvoiceFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'invoice_date' => 'date',
            'due_date' => 'date',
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

    public function manualPayments(): HasMany
    {
        return $this->hasMany(CustomerInvoicePayment::class);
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
        $allocatedAmount = $this->relationLoaded('paymentAllocations')
            ? (int) $this->paymentAllocations->sum('amount')
            : (int) ($this->getAttribute('payment_allocations_sum_amount') ?? $this->paymentAllocations()->sum('amount'));
        $manualPaymentAmount = $this->relationLoaded('manualPayments')
            ? (int) $this->manualPayments->sum('amount')
            : (int) ($this->getAttribute('manual_payments_sum_amount') ?? $this->manualPayments()->sum('amount'));

        return $allocatedAmount + $manualPaymentAmount;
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

    public function paperSizeLabel(): string
    {
        return match ($this->paper_size) {
            self::PAPER_SIZE_A5 => 'A5',
            self::PAPER_SIZE_LETTER => 'Letter',
            default => 'A4',
        };
    }

    public function paperSizeCssName(): string
    {
        return $this->paperSizeLabel();
    }

    public function recipientLabel(): string
    {
        return self::recipientLabelText($this->recipient_label);
    }

    public static function recipientLabelText(mixed $recipientLabel = null): string
    {
        if (! is_string($recipientLabel)) {
            $recipientLabel = self::DEFAULT_RECIPIENT_LABEL;
        }

        return self::RECIPIENT_LABELS[$recipientLabel] ?? self::RECIPIENT_LABELS[self::DEFAULT_RECIPIENT_LABEL];
    }
}
