<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['recap_date', 'total_amount', 'locked_by', 'locked_at'])]
class VehicleRevenueRecap extends Model
{
    protected function casts(): array
    {
        return [
            'recap_date' => 'date',
            'total_amount' => 'integer',
            'locked_at' => 'datetime',
        ];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(VehicleRevenueRecapLine::class);
    }

    public function locker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'locked_by');
    }
}
