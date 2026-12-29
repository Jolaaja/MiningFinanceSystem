<?php

namespace App\Models;

use Database\Factories\ExpenseFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

#[Fillable([
    'expense_category_id',
    'equipment_id',
    'user_id',
    'expense_type',
    'amount',
    'expense_date',
    'description',
    'evidence_path',
    'evidence_missing_reason',
    'status',
    'reviewed_by',
    'reviewed_at',
    'review_note',
    'paid_date',
    'payment_reference',
    'payment_evidence_path',
    'paid_by',
    'payment_method',
    'planned_payment_method',
    'resubmitted_from_id',
])]
class Expense extends Model
{
    /** @use HasFactory<ExpenseFactory> */
    use HasFactory;

    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const TYPE_MINE_OPERATIONAL = 'mine_operational';

    public const TYPE_DIRECTOR_OPERATIONAL = 'director_operational';

    public const PAYMENT_METHOD_TRANSFER = 'transfer';

    public const PAYMENT_METHOD_CASH = 'cash';

    protected function casts(): array
    {
        return [
            'expense_date' => 'date',
            'paid_date' => 'date',
            'reviewed_at' => 'datetime',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'expense_category_id');
    }

    public function equipment(): BelongsTo
    {
        return $this->belongsTo(Equipment::class);
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function payer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by');
    }

    public function expenseNumber(): string
    {
        $month = $this->expense_date?->format('m/Y') ?? now()->format('m/Y');

        return 'EXP/NKM/'.str_pad((string) $this->getKey(), 3, '0', STR_PAD_LEFT).'/'.$month;
    }

    public function paymentMethodLabel(): string
    {
        return $this->formatPaymentMethodLabel($this->payment_method);
    }

    public function plannedPaymentMethodLabel(): string
    {
        return $this->formatPaymentMethodLabel($this->planned_payment_method);
    }

    private function formatPaymentMethodLabel(?string $method): string
    {
        return match ($method) {
            self::PAYMENT_METHOD_TRANSFER => 'Transfer',
            self::PAYMENT_METHOD_CASH => 'Tunai',
            default => 'Belum dicatat',
        };
    }

    public function resubmissions(): HasMany
    {
        return $this->hasMany(self::class, 'resubmitted_from_id');
    }

    public function photoEvidences(): MorphMany
    {
        return $this->morphMany(PhotoEvidence::class, 'evidenceable');
    }
}
