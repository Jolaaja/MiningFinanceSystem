<?php

namespace App\Http\Controllers;

use App\Models\Equipment;
use App\Models\MaintenanceRecord;
use App\Services\AuditTrail;
use App\Services\MaintenanceSchedule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class MaintenanceController extends Controller
{
    public function __construct(
        private AuditTrail $auditTrail,
        private MaintenanceSchedule $maintenanceSchedule,
    ) {}

    public function index(): View
    {
        return view('maintenance.index', [
            'schedules' => $this->maintenanceSchedule->forMeterUnits(),
            'equipmentOptions' => Equipment::query()
                ->where('uses_hour_meter', true)
                ->orderBy('code')
                ->get(),
            'records' => MaintenanceRecord::query()
                ->with(['equipment', 'creator'])
                ->latest('serviced_at')
                ->latest('id')
                ->paginate(20),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'equipment_id' => [
                'required',
                'integer',
                Rule::exists('equipment', 'id')->where('uses_hour_meter', true),
            ],
            'serviced_at' => ['required', 'date', 'before_or_equal:today'],
            'meter_reading' => ['required', 'numeric', 'decimal:0,1', 'min:0', 'max:999999999.9'],
            'description' => ['required', 'string', 'max:2000'],
        ]);

        DB::transaction(function () use ($validated, $request): void {
            $equipment = Equipment::query()->lockForUpdate()->findOrFail($validated['equipment_id']);

            if (! $equipment->uses_hour_meter) {
                abort(409, 'Catatan servis hanya dapat ditambahkan untuk unit dengan hour meter.');
            }

            $previousMeter = $equipment->current_hour_meter;
            $reading = (float) $validated['meter_reading'];

            if ($previousMeter !== null && $reading < (float) $previousMeter) {
                throw ValidationException::withMessages([
                    'meter_reading' => 'Angka meter servis tidak boleh lebih rendah dari catatan terakhir unit.',
                ]);
            }

            $record = MaintenanceRecord::query()->create([
                'equipment_id' => $equipment->id,
                'serviced_at' => $validated['serviced_at'],
                'meter_reading' => $validated['meter_reading'],
                'description' => $validated['description'],
                'created_by' => $request->user()->id,
            ]);

            if ($previousMeter === null || $reading > (float) $previousMeter) {
                $equipment->update(['current_hour_meter' => $validated['meter_reading']]);
                $this->auditTrail->record(
                    $request->user(),
                    'equipment.meter_updated',
                    $equipment,
                    'Hour meter unit diperbarui: '.$equipment->code,
                    [
                        'current_hour_meter' => [
                            'old' => $previousMeter,
                            'new' => $equipment->current_hour_meter,
                        ],
                    ],
                );
            }

            $this->auditTrail->record(
                $request->user(),
                'maintenance.created',
                $record,
                'Servis unit dicatat: '.$equipment->code,
                [
                    'serviced_at' => ['old' => null, 'new' => $record->serviced_at->toDateString()],
                    'meter_reading' => ['old' => null, 'new' => $record->meter_reading],
                    'description' => ['old' => null, 'new' => $record->description],
                ],
            );
        });

        return redirect()->route('maintenance.index')->with('success', 'Catatan servis berhasil disimpan.');
    }
}
