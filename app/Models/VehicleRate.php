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

    public static function effectiveForCustomerOn(
        string $customerName,
        string $vehicleType,
        string $date,
        bool $lockForUpdate = false,
    ): ?self {
        $findRate = static function (string $rateCustomer) use (
            $vehicleType,
            $date,
            $lockForUpdate,
        ): ?self {
            $query = self::query()
                ->where('customer_name', $rateCustomer)
                ->where('vehicle_type', $vehicleType)
                ->whereDate('effective_from', '<=', $date)
                ->latest('effective_from')
                ->latest('id');

            if ($lockForUpdate) {
                $query->lockForUpdate();
            }

            return $query->first();
        };

        return $findRate($customerName)
            ?? ($customerName === '*' ? null : $findRate('*'));
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
