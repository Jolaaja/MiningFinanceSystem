<?php

namespace App\Http\Controllers;

use App\Models\Delivery;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\AuditTrail;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class VehicleController extends Controller
{
    public function __construct(private AuditTrail $auditTrail) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['all', 'active', 'inactive'])],
        ]);
        $search = trim($filters['q'] ?? '');
        $status = $filters['status'] ?? 'all';

        return view('vehicles.index', [
            'vehicles' => Vehicle::query()
                ->when($search !== '', fn (Builder $query) => $query
                    ->where('plate_number', 'like', '%'.$search.'%'))
                ->when(
                    $status === 'active',
                    fn (Builder $query) => $query->where('is_active', true),
                )
                ->when(
                    $status === 'inactive',
                    fn (Builder $query) => $query->where('is_active', false),
                )
                ->orderByDesc('is_active')
                ->orderBy('vehicle_type')
                ->orderBy('plate_number')
                ->paginate(20)
                ->withQueryString(),
            'vehicleTypes' => Delivery::vehicleTypes(),
            'filters' => $filters,
            'statusCounts' => [
                'all' => Vehicle::query()->count(),
                'active' => Vehicle::query()->where('is_active', true)->count(),
                'inactive' => Vehicle::query()->where('is_active', false)->count(),
            ],
            'hasFilters' => collect($filters)->contains(fn (mixed $value): bool => $value !== null && $value !== ''),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->normalizePlateNumber($request);

        $validated = $request->validate([
            'vehicle_type' => ['required', 'string', Rule::in(array_keys(Delivery::vehicleTypes()))],
            'plate_number' => ['required', 'string', 'max:32', Rule::unique('vehicles', 'plate_number')],
        ], [
            'vehicle_type.required' => 'Pilih jenis kendaraan.',
            'vehicle_type.in' => 'Jenis kendaraan tidak tersedia.',
            'plate_number.required' => 'Isi nomor kendaraan.',
            'plate_number.max' => 'Nomor kendaraan maksimal 32 karakter.',
            'plate_number.unique' => 'Nomor kendaraan sudah terdaftar.',
        ]);

        DB::transaction(function () use ($validated, $request): void {
            $vehicle = Vehicle::query()->create([
                ...$validated,
                'is_active' => true,
            ]);

            /** @var User $user */
            $user = $request->user();
            $this->auditTrail->record(
                $user,
                'vehicle.created',
                $vehicle,
                "Kendaraan {$vehicle->plate_number} ditambahkan.",
                [
                    'vehicle_type' => ['old' => null, 'new' => $vehicle->vehicle_type],
                    'plate_number' => ['old' => null, 'new' => $vehicle->plate_number],
                    'is_active' => ['old' => null, 'new' => $vehicle->is_active],
                ],
            );
        });

        return redirect()->route('vehicles.index')->with('success', 'Kendaraan berhasil ditambahkan.');
    }

    public function update(Request $request, Vehicle $vehicle): RedirectResponse
    {
        $this->normalizePlateNumber($request);

        $validated = $request->validate([
            'vehicle_type' => ['required', 'string', Rule::in(array_keys(Delivery::vehicleTypes()))],
            'plate_number' => [
                'required',
                'string',
                'max:32',
                Rule::unique('vehicles', 'plate_number')->ignore($vehicle->id),
            ],
            'is_active' => ['required', 'boolean'],
        ], [
            'vehicle_type.required' => 'Pilih jenis kendaraan.',
            'vehicle_type.in' => 'Jenis kendaraan tidak tersedia.',
            'plate_number.required' => 'Isi nomor kendaraan.',
            'plate_number.max' => 'Nomor kendaraan maksimal 32 karakter.',
            'plate_number.unique' => 'Nomor kendaraan sudah terdaftar.',
            'is_active.required' => 'Tentukan status kendaraan.',
            'is_active.boolean' => 'Status kendaraan tidak valid.',
        ]);

        DB::transaction(function () use ($validated, $request, $vehicle): void {
            $lockedVehicle = Vehicle::query()->lockForUpdate()->findOrFail($vehicle->id);
            $oldValues = [
                'vehicle_type' => $lockedVehicle->vehicle_type,
                'plate_number' => $lockedVehicle->plate_number,
                'is_active' => $lockedVehicle->is_active,
            ];

            $lockedVehicle->update($validated);

            /** @var User $user */
            $user = $request->user();
            $this->auditTrail->record(
                $user,
                'vehicle.updated',
                $lockedVehicle,
                "Kendaraan {$lockedVehicle->plate_number} diperbarui.",
                [
                    'vehicle_type' => ['old' => $oldValues['vehicle_type'], 'new' => $lockedVehicle->vehicle_type],
                    'plate_number' => ['old' => $oldValues['plate_number'], 'new' => $lockedVehicle->plate_number],
                    'is_active' => ['old' => $oldValues['is_active'], 'new' => $lockedVehicle->is_active],
                ],
            );
        });

        return redirect()->route('vehicles.index')->with('success', 'Data kendaraan berhasil diperbarui.');
    }

    private function normalizePlateNumber(Request $request): void
    {
        $plateNumber = $request->input('plate_number');

        if (is_string($plateNumber)) {
            $request->merge(['plate_number' => mb_strtoupper(trim($plateNumber))]);
        }
    }
}
