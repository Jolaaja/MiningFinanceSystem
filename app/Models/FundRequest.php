<?php

namespace App\Models;

use Database\Factories\FundRequestFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Arr;

#[Fillable([
    'user_id',
    'expense_category_id',
    'equipment_id',
    'driver_name',
    'vehicle_type',
    'vehicle_plate',
    'needed_by',
    'requested_amount',
    'purpose',
    'status',
    'approved_amount',
    'reviewed_by',
    'reviewed_at',
    'review_note',
    'disbursed_amount',
    'disbursement_method',
    'disbursed_at',
    'disbursement_reference',
    'disbursement_evidence_path',
    'disbursed_by',
    'spent_amount',
    'evidence_path',
    'evidence_missing_reason',
    'settlement_submitted_at',
    'returned_amount',
    'return_reference',
    'return_evidence_path',
    'settlement_note',
    'settlement_verified_by',
    'settlement_verified_at',
])]
class FundRequest extends Model
{
    /** @use HasFactory<FundRequestFactory> */
    use HasFactory;

    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_DISBURSED = 'disbursed';

    public const STATUS_SETTLEMENT_SUBMITTED = 'settlement_submitted';

    public const STATUS_SETTLED = 'settled';

    public const DISBURSEMENT_TRANSFER = 'transfer';

    public const DISBURSEMENT_CASH = 'cash';

    public const REQUEST_CATEGORY_SLUGS = [
        'operasional-lapangan',
        'pengeluaran-lainnya',
    ];

    public function requestNumber(): string
    {
        return 'PG-'.str_pad((string) $this->getKey(), 3, '0', STR_PAD_LEFT);
    }

    protected function casts(): array
    {
        return [
            'needed_by' => 'date',
            'reviewed_at' => 'datetime',
            'disbursed_at' => 'datetime',
            'settlement_submitted_at' => 'datetime',
            'settlement_verified_at' => 'datetime',
        ];
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'expense_category_id');
    }

    public function equipment(): BelongsTo
    {
        return $this->belongsTo(Equipment::class);
    }

    public function vehicleTypeLabel(): string
    {
        if ($this->vehicle_type === null) {
            return 'Belum ditentukan';
        }

        return Arr::get(Delivery::vehicleTypes(), $this->vehicle_type, 'Belum ditentukan');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function disburser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'disbursed_by');
    }

    public function settlementVerifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'settlement_verified_by');
    }

    public function photoEvidences(): MorphMany
    {
        return $this->morphMany(PhotoEvidence::class, 'evidenceable');
    }
}
