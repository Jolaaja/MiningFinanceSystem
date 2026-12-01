<?php

namespace App\Services;

use App\Models\Equipment;
use Illuminate\Support\Collection;

class MaintenanceSchedule
{
    /**
     * @return Collection<int, array{
     *     equipment: Equipment,
     *     current_meter: float|null,
     *     last_service_meter: float|null,
     *     next_service_meter: float|null,
     *     remaining_hours: float|null,
     *     status: string
     * }>
     */
    public function forMeterUnits(): Collection
    {
        return Equipment::query()
            ->where('uses_hour_meter', true)
            ->with('latestMaintenanceRecord')
            ->orderBy('code')
            ->get()
            ->map(static function (Equipment $equipment): array {
                $currentMeter = $equipment->current_hour_meter === null
                    ? null
                    : (float) $equipment->current_hour_meter;
                $lastServiceMeter = $equipment->latestMaintenanceRecord === null
                    ? null
                    : (float) $equipment->latestMaintenanceRecord->meter_reading;
                $interval = $equipment->service_interval_hours === null
                    ? null
                    : (float) $equipment->service_interval_hours;
                $serviceBase = $lastServiceMeter ?? 0.0;
                $nextServiceMeter = $interval === null ? null : $serviceBase + $interval;
                $status = $currentMeter === null
                    ? 'no_reading'
                    : ($nextServiceMeter !== null && $currentMeter >= $nextServiceMeter ? 'due' : 'on_track');

                return [
                    'equipment' => $equipment,
                    'current_meter' => $currentMeter,
                    'last_service_meter' => $lastServiceMeter,
                    'next_service_meter' => $nextServiceMeter,
                    'remaining_hours' => $currentMeter === null || $nextServiceMeter === null
                        ? null
                        : max(0, $nextServiceMeter - $currentMeter),
                    'status' => $status,
                ];
            });
    }
}
