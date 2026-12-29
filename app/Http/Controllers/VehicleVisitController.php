<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\VehicleRate;
use App\Models\VehicleVisit;
use App\Services\AuditTrail;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;
use Throwable;

class VehicleVisitController extends Controller
{
    public function __construct(private AuditTrail $auditTrail) {}

    public function create(Request $request, ?string $vehicleType = null): View
    {
        $vehicleType ??= VehicleVisit::VEHICLE_DUMP_TRUCK;
        abort_unless(array_key_exists($vehicleType, VehicleVisit::vehicleTypes()), 404);

        $today = today()->toDateString();
        $customers = VehicleRate::query()
            ->whereDate('effective_from', '<=', $today)
            ->where('customer_name', '!=', '*')
            ->select('customer_name')
            ->distinct()
            ->orderBy('customer_name')
            ->pluck('customer_name');
        $hasEntryRates = VehicleRate::query()
            ->where('vehicle_type', $vehicleType)
            ->whereDate('effective_from', '<=', $today)
            ->where(function (Builder $query) use ($customers): void {
                $query->where('customer_name', '*')
                    ->orWhereIn('customer_name', $customers);
            })
            ->exists();

        $openVisits = VehicleVisit::query()
            ->where('recorded_by', $request->user()->id)
            ->whereNull('departed_at')
            ->latest('arrived_at')
            ->get();

        return view('vehicle-visits.create', [
            'customers' => $customers,
            'hasEntryRates' => $hasEntryRates,
            'selectedVehicleType' => $vehicleType,
            'vehicleTypes' => VehicleVisit::vehicleTypes(),
            'materialTypes' => VehicleVisit::materialTypes(),
            'openVisits' => $openVisits,
        ]);
    }

    public function store(Request $request, ?string $vehicleType = null): RedirectResponse
    {
        $validated = $request->validate([
            'operational_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'customer_name' => ['required', 'string', 'max:255'],
            'material_type' => ['required', Rule::in(array_keys(VehicleVisit::materialTypes()))],
            'vehicle_type' => $vehicleType === null
                ? ['required', Rule::in(array_keys(VehicleVisit::vehicleTypes()))]
                : [],
            'plate_number' => ['required', 'string', 'max:32', 'regex:/^[A-Za-z0-9 -]+$/'],
            'arrival_photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ], [
            'customer_name.required' => 'Pilih customer.',
            'material_type.required' => 'Pilih jenis material.',
            'material_type.in' => 'Jenis material tidak valid.',
            'vehicle_type.required' => 'Pilih jenis kendaraan.',
            'plate_number.required' => 'Isi nomor polisi kendaraan.',
            'plate_number.regex' => 'Nomor polisi hanya boleh berisi huruf, angka, spasi, dan tanda hubung.',
            'arrival_photo.required' => 'Foto kendaraan masuk wajib diambil.',
        ]);
        $validated['vehicle_type'] = $vehicleType ?? $validated['vehicle_type'];
        abort_unless(array_key_exists($validated['vehicle_type'], VehicleVisit::vehicleTypes()), 404);

        $customerName = trim($validated['customer_name']);
        $plateNumber = mb_strtoupper(trim($validated['plate_number']));
        $arrivedAt = Carbon::parse($validated['operational_date'])->setTimeFrom(now());
        $hasRate = VehicleRate::query()
            ->where('vehicle_type', $validated['vehicle_type'])
            ->whereDate('effective_from', '<=', $validated['operational_date'])
            ->where(function (Builder $query) use ($customerName): void {
                $query->where('customer_name', '*')
                    ->orWhere('customer_name', $customerName);
            })
            ->exists();

        if (! $hasRate) {
            return back()->withErrors([
                'vehicle_type' => 'Tarif customer dan jenis kendaraan ini belum ditetapkan Keuangan.',
            ])->withInput($request->except('arrival_photo'));
        }

        /** @var User $user */
        $user = $request->user();
        $photoPath = null;

        try {
            DB::transaction(function () use ($request, $validated, $customerName, $plateNumber, $arrivedAt, $user, &$photoPath): void {
                $photoPath = $request->file('arrival_photo')->store('vehicle-visits/arrival', 'local');
                if (! is_string($photoPath)) {
                    throw new RuntimeException('Foto kendaraan masuk gagal disimpan.');
                }

                $visit = VehicleVisit::query()->create([
                    'visit_number' => 'PENDING-'.str()->uuid(),
                    'customer_name' => $customerName,
                    'vehicle_type' => $validated['vehicle_type'],
                    'material_type' => $validated['material_type'],
                    'plate_number' => $plateNumber,
                    'arrived_at' => $arrivedAt,
                    'arrival_photo_path' => $photoPath,
                    'recorded_by' => $user->id,
                ]);
                $visit->update([
                    'visit_number' => 'PU-'.$arrivedAt->format('Ymd').'-'.str_pad((string) $visit->id, 6, '0', STR_PAD_LEFT),
                ]);

                $this->auditTrail->record(
                    $user,
                    'vehicle_visit.arrived',
                    $visit,
                    "Kendaraan {$visit->plate_number} masuk untuk {$visit->customer_name}.",
                    [
                        'customer_name' => ['old' => null, 'new' => $visit->customer_name],
                        'vehicle_type' => ['old' => null, 'new' => $visit->vehicle_type],
                        'material_type' => ['old' => null, 'new' => $visit->material_type],
                        'plate_number' => ['old' => null, 'new' => $visit->plate_number],
                        'arrival_photo_attached' => ['old' => false, 'new' => true],
                    ],
                );
            });
        } catch (Throwable $exception) {
            if ($photoPath !== null) {
                Storage::disk('local')->delete($photoPath);
            }
            throw $exception;
        }

        return redirect()->route($this->inputRouteName($validated['vehicle_type']))
            ->with('success', 'Kendaraan masuk berhasil dicatat. Lengkapi foto dan waktu keluar saat kendaraan meninggalkan lokasi.');
    }

    public function depart(Request $request, VehicleVisit $vehicleVisit): RedirectResponse
    {
        $validated = $request->validate([
            'departure_photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ], ['departure_photo.required' => 'Foto kendaraan keluar wajib diambil.']);

        /** @var User $user */
        $user = $request->user();
        $photoPath = null;

        try {
            DB::transaction(function () use ($request, $vehicleVisit, $user, &$photoPath): void {
                $visit = VehicleVisit::query()->lockForUpdate()->findOrFail($vehicleVisit->id);
                abort_unless($visit->recorded_by === $user->id, 403);
                abort_if($visit->departed_at !== null, 409, 'Kendaraan ini sudah dicatat keluar.');

                $photoPath = $request->file('departure_photo')->store('vehicle-visits/departure', 'local');
                if (! is_string($photoPath)) {
                    throw new RuntimeException('Foto kendaraan keluar gagal disimpan.');
                }

                $visit->update([
                    'departed_at' => now(),
                    'departure_photo_path' => $photoPath,
                ]);
                $this->auditTrail->record(
                    $user,
                    'vehicle_visit.departed',
                    $visit,
                    "Kendaraan {$visit->plate_number} keluar.",
                    ['departure_photo_attached' => ['old' => false, 'new' => true]],
                );
            });
        } catch (Throwable $exception) {
            if ($photoPath !== null) {
                Storage::disk('local')->delete($photoPath);
            }
            throw $exception;
        }

        return redirect()->route($this->inputRouteName($vehicleVisit->vehicle_type))
            ->with('success', 'Kendaraan keluar berhasil dicatat.');
    }

    public function documentation(Request $request): View
    {
        $filters = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'plate' => ['nullable', 'string', 'max:32'],
        ]);
        $user = $request->user();
        $visits = VehicleVisit::query()
            ->where('recorded_by', $user->id)
            ->when($filters['date'] ?? null, fn (Builder $query, string $date) => $query->whereDate('arrived_at', $date))
            ->when($filters['plate'] ?? null, fn (Builder $query, string $plate) => $query->where('plate_number', 'like', '%'.trim($plate).'%'))
            ->latest('arrived_at')
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        return view('vehicle-visits.documentation', [
            'visits' => $visits,
            'filters' => $filters,
            'vehicleTypes' => VehicleVisit::vehicleTypes(),
            'materialTypes' => VehicleVisit::materialTypes(),
        ]);
    }

    private function inputRouteName(string $vehicleType): string
    {
        return match ($vehicleType) {
            VehicleVisit::VEHICLE_DUMP_TRUCK => 'vehicle-visits.dump-truck.create',
            VehicleVisit::VEHICLE_COLT_DIESEL => 'vehicle-visits.colt-diesel.create',
        };
    }
}
