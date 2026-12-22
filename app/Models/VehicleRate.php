<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['customer_name', 'vehicle_type', 'effective_from', 'rate', 'updated_by'])]
class VehicleRate extends Model
{
    protected function casts(): array
    {
        return [
            'effective_from' => 'date',
            'rate' => 'integer',
        ];
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
