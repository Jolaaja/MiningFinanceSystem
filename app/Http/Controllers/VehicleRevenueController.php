<?php

namespace App\Http\Controllers;

use App\Models\VehicleRate;
use App\Models\VehicleRevenueRecap;
use App\Models\VehicleVisit;
use App\Services\AuditTrail;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class VehicleRevenueController extends Controller
{
    public function __construct(private AuditTrail $auditTrail) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'date' => ['nullable', 'date', 'before_or_equal:today'],
            'customer' => ['nullable', 'string', 'max:255'],
            'vehicle_type' => ['nullable', Rule::in(array_keys(VehicleVisit::vehicleTypes()))],
            'plate' => ['nullable', 'string', 'max:32'],
        ]);
        $date = $filters['date'] ?? today()->toDateString();
        $visitsQuery = VehicleVisit::query()
            ->with('recorder')
            ->whereDate('arrived_at', $date)
            ->when($filters['customer'] ?? null, fn (Builder $query, string $customer) => $query->where('customer_name', $customer))
            ->when($filters['vehicle_type'] ?? null, fn (Builder $query, string $type) => $query->where('vehicle_type', $type))
            ->when($filters['plate'] ?? null, fn (Builder $query, string $plate) => $query->where('plate_number', 'like', '%'.trim($plate).'%'));

        $visits = (clone $visitsQuery)->latest('arrived_at')->latest('id')->paginate(25)->withQueryString();
        $completeVisits = VehicleVisit::query()
            ->whereDate('arrived_at', $date)
            ->whereNotNull('departed_at')
            ->selectRaw('vehicle_type, COUNT(*) as vehicle_count')
            ->groupBy('vehicle_type')
            ->orderBy('vehicle_type')
            ->get();
        $previewLines = $completeVisits->map(function (object $row) use ($date): array {
            $rate = VehicleRate::query()
                ->where('vehicle_type', $row->vehicle_type)
                ->where('customer_name', '*')
                ->whereDate('effective_from', '<=', $date)
                ->latest('effective_from')
                ->latest('id')
                ->first();
            if ($rate === null) {
                $rate = VehicleRate::query()
                    ->where('vehicle_type', $row->vehicle_type)
                    ->where('customer_name', '!=', '*')
                    ->whereDate('effective_from', '<=', $date)
                    ->latest('effective_from')
                    ->latest('id')
                    ->first();
            }

            return [
                'vehicle_type' => $row->vehicle_type,
                'vehicle_count' => (int) $row->vehicle_count,
                'unit_rate' => $rate?->rate,
                'amount' => $rate === null ? null : (int) $row->vehicle_count * $rate->rate,
            ];
        });
        $operationalCounts = collect([
            VehicleVisit::VEHICLE_DUMP_TRUCK => 0,
            VehicleVisit::VEHICLE_COLT_DIESEL => 0,
        ]);
        foreach ($completeVisits as $row) {
            $operationalCounts[$row->vehicle_type] = (int) $row->vehicle_count;
        }
        $recap = VehicleRevenueRecap::query()
            ->with(['lines', 'locker'])
            ->whereDate('recap_date', $date)
            ->first();
        $customers = VehicleVisit::query()->select('customer_name')->distinct()->orderBy('customer_name')->pluck('customer_name');

        return view('vehicle-revenue.index', [
            'date' => $date,
            'filters' => $filters,
            'visits' => $visits,
            'previewLines' => $previewLines,
            'operationalCounts' => $operationalCounts,
            'recap' => $recap,
            'customers' => $customers,
            'vehicleTypes' => VehicleVisit::vehicleTypes(),
            'rates' => VehicleRate::query()->with('updater')->where('customer_name', '*')->latest('effective_from')->latest('id')->paginate(20, ['*'], 'rates_page')->withQueryString(),
            'selectedRates' => collect(VehicleVisit::vehicleTypes())
                ->mapWithKeys(function (string $label, string $type) use ($date): array {
                    $rate = VehicleRate::query()
                        ->where('customer_name', '*')
                        ->where('vehicle_type', $type)
                        ->whereDate('effective_from', '<=', $date)
                        ->latest('effective_from')
                        ->latest('id')
                        ->first();

                    return [$type => $rate];
                }),
            'hasMissingRates' => $previewLines->contains(fn (array $line): bool => $line['unit_rate'] === null),
            'hasFilters' => collect($filters)->contains(fn (mixed $value): bool => $value !== null && $value !== ''),
        ]);
    }

    public function storeRate(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'effective_from' => ['required', 'date'],
            'dt_rate' => ['required', 'integer', 'min:1', 'max:999999999999999'],
            'cd_rate' => ['required', 'integer', 'min:1', 'max:999999999999999'],
        ]);
        $auditableRate = null;
        DB::transaction(function () use ($validated, $request, &$auditableRate): void {
            foreach ([VehicleVisit::VEHICLE_DUMP_TRUCK => 'dt_rate', VehicleVisit::VEHICLE_COLT_DIESEL => 'cd_rate'] as $type => $field) {
                $auditableRate = VehicleRate::query()->updateOrCreate(
                    ['customer_name' => '*', 'vehicle_type' => $type, 'effective_from' => $validated['effective_from']],
                    ['rate' => $validated[$field], 'updated_by' => $request->user()->id],
                );
            }
        });
        $this->auditTrail->record($request->user(), 'vehicle_rate.saved', $auditableRate, "Tarif DT/CD disimpan untuk {$validated['effective_from']}.", ['dt_rate' => ['new' => $validated['dt_rate']], 'cd_rate' => ['new' => $validated['cd_rate']]]);

        return redirect()->route('vehicle-revenue.index', ['date' => $request->input('date') ?: today()->toDateString()])
            ->with('success', 'Tarif DT/CD berhasil disimpan.');
    }

    public function copyRate(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'source_date' => ['required', 'date'],
            'target_date' => ['required', 'date'],
            'date' => ['nullable', 'date'],
        ]);

        $auditableRate = null;
        DB::transaction(function () use ($validated, $request, &$auditableRate): void {
            foreach (array_keys(VehicleVisit::vehicleTypes()) as $type) {
                $source = VehicleRate::query()
                    ->where('customer_name', '*')
                    ->where('vehicle_type', $type)
                    ->whereDate('effective_from', '<=', $validated['source_date'])
                    ->latest('effective_from')
                    ->first();

                if ($source === null) {
                    throw ValidationException::withMessages([
                        'source_date' => 'Tarif '.(VehicleVisit::vehicleTypes()[$type] ?? $type)." belum ada pada atau sebelum tanggal {$validated['source_date']}.",
                    ]);
                }

                $auditableRate = VehicleRate::query()->updateOrCreate(
                    ['customer_name' => '*', 'vehicle_type' => $type, 'effective_from' => $validated['target_date']],
                    ['rate' => $source->rate, 'updated_by' => $request->user()->id],
                );
            }
        });

        $this->auditTrail->record($request->user(), 'vehicle_rate.copied', $auditableRate, "Tarif disalin dari {$validated['source_date']} ke {$validated['target_date']}.", []);

        return redirect()->route('vehicle-revenue.index', ['date' => $validated['date'] ?? $validated['target_date']])
            ->with('success', 'Tarif berhasil disalin ke tanggal tujuan.');
    }

    public function lockRecap(Request $request): RedirectResponse
    {
        $validated = $request->validate(['recap_date' => ['required', 'date', 'before_or_equal:today']]);
        $date = $validated['recap_date'];

        DB::transaction(function () use ($request, $date): void {
            if (VehicleRevenueRecap::query()->whereDate('recap_date', $date)->lockForUpdate()->exists()) {
                abort(409, 'Rekap tanggal ini sudah dikunci dan tidak dapat diubah.');
            }

            $groups = VehicleVisit::query()
                ->whereDate('arrived_at', $date)
                ->whereNotNull('departed_at')
                ->selectRaw('customer_name, vehicle_type, COUNT(*) as vehicle_count')
                ->groupBy('customer_name', 'vehicle_type')
                ->get();
            if ($groups->isEmpty()) {
                throw ValidationException::withMessages([
                    'recap_date' => 'Belum ada kendaraan selesai keluar pada tanggal ini untuk direkap.',
                ]);
            }

            $lines = $groups->map(function (object $row) use ($date): array {
                $rate = VehicleRate::query()
                    ->where('vehicle_type', $row->vehicle_type)
                    ->where('customer_name', '*')
                    ->whereDate('effective_from', '<=', $date)
                    ->latest('effective_from')
                    ->latest('id')
                    ->first();
                if ($rate === null) {
                    $rate = VehicleRate::query()
                        ->where('customer_name', $row->customer_name)
                        ->where('vehicle_type', $row->vehicle_type)
                        ->whereDate('effective_from', '<=', $date)
                        ->latest('effective_from')
                        ->latest('id')
                        ->first();
                }
                if ($rate === null) {
                    throw ValidationException::withMessages([
                        'recap_date' => 'Tarif kendaraan '.(VehicleVisit::vehicleTypes()[$row->vehicle_type] ?? $row->vehicle_type).' belum tersedia pada tanggal tersebut.',
                    ]);
                }

                return [
                    'customer_name' => '*',
                    'vehicle_type' => $row->vehicle_type,
                    'vehicle_count' => (int) $row->vehicle_count,
                    'unit_rate' => $rate->rate,
                    'amount' => (int) $row->vehicle_count * $rate->rate,
                ];
            });
            $recap = VehicleRevenueRecap::query()->create([
                'recap_date' => $date,
                'total_amount' => $lines->sum('amount'),
                'locked_by' => $request->user()->id,
                'locked_at' => now(),
            ]);
            $recap->lines()->createMany($lines->all());
            $this->auditTrail->record(
                $request->user(),
                'vehicle_revenue_recap.locked',
                $recap,
                "Rekap pemasukan kendaraan tanggal {$date} dikunci.",
                ['total_amount' => ['old' => null, 'new' => $recap->total_amount], 'line_count' => ['old' => 0, 'new' => $lines->count()]],
            );
        });

        return redirect()->route('vehicle-revenue.index', ['date' => $date])->with('success', 'Rekap pemasukan harian berhasil dikunci.');
    }

    public function photo(VehicleVisit $vehicleVisit, string $side): BinaryFileResponse
    {
        abort_unless(in_array($side, ['arrival', 'departure'], true), 404);
        $path = $side === 'arrival' ? $vehicleVisit->arrival_photo_path : $vehicleVisit->departure_photo_path;
        abort_unless(is_string($path) && Storage::disk('local')->exists($path), 404);

        return response()->file(Storage::disk('local')->path($path));
    }

    public function show(VehicleVisit $vehicleVisit): View
    {
        $vehicleVisit->load('recorder');

        return view('vehicle-revenue.show', [
            'visit' => $vehicleVisit,
            'vehicleTypes' => VehicleVisit::vehicleTypes(),
        ]);
    }
}
