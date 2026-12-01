<?php

namespace App\Models;

use Database\Factories\EquipmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'code',
    'name',
    'type',
    'plate_number',
    'is_active',
    'uses_hour_meter',
    'current_hour_meter',
    'service_interval_hours',
])]
class Equipment extends Model
{
    /** @use HasFactory<EquipmentFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'uses_hour_meter' => 'boolean',
            'current_hour_meter' => 'decimal:1',
            'service_interval_hours' => 'decimal:1',
        ];
    }

    public function maintenanceRecords(): HasMany
    {
        return $this->hasMany(MaintenanceRecord::class);
    }

    public function latestMaintenanceRecord(): HasOne
    {
        return $this->hasOne(MaintenanceRecord::class)->latestOfMany();
    }
}
