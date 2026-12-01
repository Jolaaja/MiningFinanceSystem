<?php

namespace App\Http\Controllers;

use App\Models\Equipment;
use App\Services\AuditTrail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class EquipmentController extends Controller
{
    public function __construct(private AuditTrail $auditTrail) {}

    public function index(): View
    {
        return view('equipment.index', [
            'equipment' => Equipment::query()->orderBy('code')->paginate(15),
            'types' => $this->types(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:30', Rule::unique('equipment', 'code')],
            'name' => ['required', 'string', 'max:120'],
            'type' => ['required', Rule::in(array_keys($this->types()))],
            'plate_number' => ['nullable', 'string', 'max:30'],
            'uses_hour_meter' => ['sometimes', 'boolean'],
            'service_interval_hours' => [
                Rule::requiredIf($request->boolean('uses_hour_meter')),
                'nullable',
                'numeric',
                'decimal:0,1',
                'min:0.1',
                'max:999999999.9',
            ],
        ]);
        $validated['uses_hour_meter'] = $request->boolean('uses_hour_meter');

        DB::transaction(function () use ($validated, $request): void {
            $equipment = Equipment::create($validated);

            $this->auditTrail->record(
                $request->user(),
                'equipment.created',
                $equipment,
                'Unit ditambahkan: '.$equipment->code,
                [
                    'code' => ['old' => null, 'new' => $equipment->code],
                    'name' => ['old' => null, 'new' => $equipment->name],
                    'type' => ['old' => null, 'new' => $equipment->type],
                    'uses_hour_meter' => ['old' => null, 'new' => $equipment->uses_hour_meter],
                    'service_interval_hours' => ['old' => null, 'new' => $equipment->service_interval_hours],
                ],
            );
        });

        return redirect()->route('equipment.index')->with('success', 'Unit berhasil ditambahkan.');
    }

    public function update(Request $request, Equipment $equipment): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:30', Rule::unique('equipment', 'code')->ignore($equipment->id)],
            'name' => ['required', 'string', 'max:120'],
            'type' => ['required', Rule::in(array_keys($this->types()))],
            'plate_number' => ['nullable', 'string', 'max:30'],
            'is_active' => ['required', 'boolean'],
            'uses_hour_meter' => ['required', 'boolean'],
            'service_interval_hours' => [
                Rule::requiredIf($request->boolean('uses_hour_meter')),
                'nullable',
                'numeric',
                'decimal:0,1',
                'min:0.1',
                'max:999999999.9',
            ],
        ]);

        DB::transaction(function () use ($equipment, $request, $validated): void {
            $lockedEquipment = Equipment::query()->lockForUpdate()->findOrFail($equipment->id);
            $previousValues = [
                'code' => $lockedEquipment->code,
                'name' => $lockedEquipment->name,
                'type' => $lockedEquipment->type,
                'plate_number' => $lockedEquipment->plate_number,
                'is_active' => $lockedEquipment->is_active,
                'uses_hour_meter' => $lockedEquipment->uses_hour_meter,
                'service_interval_hours' => $lockedEquipment->service_interval_hours,
            ];
            $lockedEquipment->update($validated);

            $this->auditTrail->record(
                $request->user(),
                'equipment.updated',
                $lockedEquipment,
                'Data unit diperbarui: '.$lockedEquipment->code,
                [
                    'code' => ['old' => $previousValues['code'], 'new' => $lockedEquipment->code],
                    'name' => ['old' => $previousValues['name'], 'new' => $lockedEquipment->name],
                    'type' => ['old' => $previousValues['type'], 'new' => $lockedEquipment->type],
                    'plate_number' => ['old' => $previousValues['plate_number'], 'new' => $lockedEquipment->plate_number],
                    'is_active' => ['old' => $previousValues['is_active'], 'new' => $lockedEquipment->is_active],
                    'uses_hour_meter' => [
                        'old' => $previousValues['uses_hour_meter'],
                        'new' => $lockedEquipment->uses_hour_meter,
                    ],
                    'service_interval_hours' => [
                        'old' => $previousValues['service_interval_hours'],
                        'new' => $lockedEquipment->service_interval_hours,
                    ],
                ],
            );
        });

        return redirect()->route('equipment.index')->with('success', 'Data unit berhasil diperbarui.');
    }

    /**
     * @return array<string, string>
     */
    private function types(): array
    {
        return [
            'dump_truck' => 'Dump truck',
            'excavator' => 'Excavator',
            'loader' => 'Loader',
            'other' => 'Lainnya',
        ];
    }
}
