<?php

namespace App\Models;

use Database\Factories\LedgerReconciliationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'transaction_type',
    'transaction_id',
    'reconciled_by',
    'reconciled_at',
    'note',
])]
class LedgerReconciliation extends Model
{
    /** @use HasFactory<LedgerReconciliationFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'reconciled_at' => 'datetime',
        ];
    }

    public function reconciler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reconciled_by');
    }
}
