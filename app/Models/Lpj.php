<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable([
    'lpj_number',
    'lpj_type',
    'period_start',
    'period_end',
    'total_expense',
    'status',
    'created_by',
    'submitted_at',
    'finance_reviewer_id',
    'finance_reviewed_at',
    'director_reviewer_id',
    'director_reviewed_at',
    'review_note',
    'correction_response',
    'pdf_path',
])]
class Lpj extends Model
{
    public const TYPE_DAILY = 'daily';

    public const TYPE_MONTHLY = 'monthly';

    public const STATUS_DRAFT = 'draft';

    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_CORRECTION_REQUIRED = 'correction_required';

    public static function types(): array
    {
        return [
            self::TYPE_DAILY => 'Harian',
            self::TYPE_MONTHLY => 'Bulanan',
        ];
    }

    public static function statuses(): array
    {
        return [
            self::STATUS_DRAFT => 'Draft',
            self::STATUS_PENDING => 'Menunggu Persetujuan Direktur',
            self::STATUS_APPROVED => 'Disetujui',
            self::STATUS_REJECTED => 'Ditolak',
            self::STATUS_CORRECTION_REQUIRED => 'Perlu Perbaikan',
        ];
    }

    protected function casts(): array
    {
        return [
            'period_start' => 'date',
            'period_end' => 'date',
            'total_expense' => 'integer',
            'submitted_at' => 'datetime',
            'finance_reviewed_at' => 'datetime',
            'director_reviewed_at' => 'datetime',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function financeReviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'finance_reviewer_id');
    }

    public function directorReviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'director_reviewer_id');
    }

    public function expenses(): BelongsToMany
    {
        return $this->belongsToMany(Expense::class, 'lpj_expenses')
            ->withPivot(['expense_amount'])
            ->withTimestamps();
    }
}
