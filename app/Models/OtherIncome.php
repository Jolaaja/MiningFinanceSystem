<?php

namespace App\Models;

use Database\Factories\OtherIncomeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

#[Fillable([
    'income_type',
    'source',
    'received_from',
    'income_date',
    'amount',
    'description',
    'evidence_path',
    'submitted_by',
    'status',
    'reviewed_by',
    'reviewed_at',
    'review_note',
])]
class OtherIncome extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const TYPE_OTHER_SALE = 'other_sale';

    public const TYPE_SERVICE = 'service';

    public const TYPE_REFUND = 'refund';

    public const TYPE_OTHER = 'other';

    /** @use HasFactory<OtherIncomeFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'income_date' => 'date',
            'amount' => 'integer',
            'reviewed_at' => 'datetime',
        ];
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function photoEvidences(): MorphMany
    {
        return $this->morphMany(PhotoEvidence::class, 'evidenceable');
    }

    public function incomeNumber(): string
    {
        return 'PM-'.str_pad((string) $this->getKey(), 6, '0', STR_PAD_LEFT);
    }

    public function incomeTypeLabel(): string
    {
        return match ($this->income_type) {
            self::TYPE_OTHER_SALE => 'Penjualan di luar pesanan',
            self::TYPE_SERVICE => 'Jasa',
            self::TYPE_REFUND => 'Pengembalian / kompensasi',
            self::TYPE_OTHER => 'Pemasukan lainnya',
            default => $this->income_type,
        };
    }
}
