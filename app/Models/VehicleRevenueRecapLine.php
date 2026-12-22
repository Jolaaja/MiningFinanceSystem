<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'vehicle_revenue_recap_id',
    'customer_name',
    'vehicle_type',
    'vehicle_count',
    'unit_rate',
    'amount',
])]
class VehicleRevenueRecapLine extends Model
{
    protected function casts(): array
    {
        return [
            'vehicle_count' => 'integer',
            'unit_rate' => 'integer',
            'amount' => 'integer',
        ];
    }

    public function recap(): BelongsTo
    {
        return $this->belongsTo(VehicleRevenueRecap::class, 'vehicle_revenue_recap_id');
    }
}
