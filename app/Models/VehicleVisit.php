<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'visit_number',
    'customer_name',
    'vehicle_type',
    'material_type',
    'plate_number',
    'arrived_at',
    'arrival_photo_path',
    'departed_at',
    'departure_photo_path',
    'recorded_by',
])]
class VehicleVisit extends Model
{
    public const VEHICLE_DUMP_TRUCK = 'dump_truck';

    public const VEHICLE_COLT_DIESEL = 'colt_diesel';

    public const MATERIAL_SCREENED = 'screened';

    public const MATERIAL_UNSCREENED = 'unscreened';

    protected function casts(): array
    {
        return [
            'arrived_at' => 'datetime',
            'departed_at' => 'datetime',
        ];
    }

    public static function vehicleTypes(): array
    {
        return [
            self::VEHICLE_DUMP_TRUCK => 'DT',
            self::VEHICLE_COLT_DIESEL => 'CD',
        ];
    }

    public static function materialTypes(): array
    {
        return [
            self::MATERIAL_SCREENED => 'Diayak',
            self::MATERIAL_UNSCREENED => 'Tidak diayak',
        ];
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function customerInvoiceLine(): HasOne
    {
        return $this->hasOne(CustomerInvoiceLine::class);
    }
}
