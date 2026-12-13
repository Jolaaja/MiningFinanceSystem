<?php

namespace App\Models;

use Database\Factories\PayrollFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

#[Fillable([
    'employee_id',
    'employee_name',
    'payroll_month',
    'base_salary_amount',
    'status',
    'paid_date',
    'payment_method',
    'payment_evidence_path',
    'paid_by',
    'created_by',
])]
class Payroll extends Model
{
    public const STATUS_UNPAID = 'unpaid';

    public const STATUS_PAID = 'paid';

    public const METHOD_TRANSFER = 'transfer';

    public const METHOD_CASH = 'cash';

    /** @use HasFactory<PayrollFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'payroll_month' => 'date',
            'base_salary_amount' => 'integer',
            'paid_date' => 'date',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function payer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(PayrollItem::class);
    }

    public function photoEvidences(): MorphMany
    {
        return $this->morphMany(PhotoEvidence::class, 'evidenceable');
    }

    public function paymentMethodLabel(): string
    {
        return match ($this->payment_method) {
            self::METHOD_TRANSFER => 'Transfer',
            self::METHOD_CASH => 'Tunai',
            default => 'Belum dicatat',
        };
    }

    public function earningTotal(): int
    {
        return $this->items->where('item_type', PayrollItem::TYPE_EARNING)->sum('amount');
    }

    public function deductionTotal(): int
    {
        return $this->items->where('item_type', PayrollItem::TYPE_DEDUCTION)->sum('amount');
    }

    public function netAmount(): int
    {
        return $this->base_salary_amount + $this->earningTotal() - $this->deductionTotal();
    }
}
