<?php

namespace App\Http\Controllers;

use App\Models\VehicleRate;
use App\Models\VehicleRevenueRecap;
use App\Models\VehicleVisit;
use App\Services\AuditTrail;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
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
            'rate_customer' => ['nullable', 'string', 'max:255'],
            'vehicle_type' => ['nullable', Rule::in(array_keys(VehicleVisit::vehicleTypes()))],
            'plate' => ['nullable', 'string', 'max:32'],
        ]);
        if ($request->user()->role === 'operator') {
            return $this->operatorHistory($request, $filters);
        }

        $date = $filters['date'] ?? today()->toDateString();
        $rateCustomer = trim($filters['rate_customer'] ?? '') ?: '*';
        $visitsQuery = VehicleVisit::query()
            ->with('recorder')
            ->whereDate('arrived_at', $date)
            ->when($filters['customer'] ?? null, fn (Builder $query, string $customer) => $query->where('customer_name', $customer))
            ->when($filters['vehicle_type'] ?? null, fn (Builder $query, string $type) => $query->where('vehicle_type', $type))
            ->when($filters['plate'] ?? null, fn (Builder $query, string $plate) => $query->where('plate_number', 'like', '%'.trim($plate).'%'));

        $visits = (clone $visitsQuery)->latest('arrived_at')->latest('id')->paginate(25)->withQueryString();
        $completeVisits = $this->completedVisitGroups($date);
        $previewLines = collect($this->dailyRevenueLines($completeVisits, $date));
        $operationalCounts = collect([
            VehicleVisit::VEHICLE_DUMP_TRUCK => 0,
            VehicleVisit::VEHICLE_COLT_DIESEL => 0,
        ]);
        foreach ($completeVisits as $row) {
            $operationalCounts[$row->vehicle_type] += (int) $row->vehicle_count;
        }
        $recap = VehicleRevenueRecap::query()
            ->with(['lines', 'locker'])
            ->whereDate('recap_date', $date)
            ->first();
        $customers = VehicleVisit::query()
            ->select('customer_name')
            ->distinct()
            ->orderBy('customer_name')
            ->pluck('customer_name')
            ->merge(
                VehicleRate::query()
                    ->where('customer_name', '!=', '*')
                    ->select('customer_name')
                    ->distinct()
                    ->orderBy('customer_name')
                    ->pluck('customer_name'),
            )
            ->unique()
            ->sort()
            ->values();

        return view('vehicle-revenue.index', [
            'date' => $date,
            'filters' => $filters,
            'visits' => $visits,
            'previewLines' => $previewLines,
            'operationalCounts' => $operationalCounts,
            'recap' => $recap,
            'customers' => $customers,
            'vehicleTypes' => VehicleVisit::vehicleTypes(),
            'materialTypes' => VehicleVisit::materialTypes(),
            'rateCustomer' => $rateCustomer,
            'rates' => VehicleRate::query()->with('updater')->latest('effective_from')->latest('id')->paginate(20, ['*'], 'rates_page')->withQueryString(),
            'selectedRates' => collect(VehicleVisit::vehicleTypes())
                ->mapWithKeys(function (string $label, string $type) use ($date, $rateCustomer): array {
                    $rate = VehicleRate::query()
                        ->where('customer_name', $rateCustomer)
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
            'customer_name' => ['nullable', 'string', 'max:255'],
            'vehicle_type' => ['required_with:rate', Rule::in(array_keys(VehicleVisit::vehicleTypes()))],
            'rate' => ['required_with:vehicle_type', 'integer', 'min:1', 'max:999999999999999'],
            'dt_rate' => ['required_without:rate', 'integer', 'min:1', 'max:999999999999999'],
            'cd_rate' => ['required_without:rate', 'integer', 'min:1', 'max:999999999999999'],
        ]);
        $customerName = trim($validated['customer_name'] ?? '') ?: '*';
        $rates = isset($validated['rate'])
            ? [$validated['vehicle_type'] => $validated['rate']]
            : [
                VehicleVisit::VEHICLE_DUMP_TRUCK => $validated['dt_rate'],
                VehicleVisit::VEHICLE_COLT_DIESEL => $validated['cd_rate'],
            ];
        $rateChanges = [];
        foreach ($rates as $type => $rate) {
            $rateChanges[$type.'_rate'] = ['new' => $rate];
        }
        $auditableRate = null;
        DB::transaction(function () use ($validated, $customerName, $rates, $request, &$auditableRate): void {
            foreach ($rates as $type => $rate) {
                $auditableRate = $this->saveRate(
                    $customerName,
                    $type,
                    $validated['effective_from'],
                    $rate,
                    $request->user()->id,
                );
            }
        });
        $this->auditTrail->record(
            $request->user(),
            'vehicle_rate.saved',
            $auditableRate,
            "Tarif DT/CD disimpan untuk {$validated['effective_from']}.",
            ['customer_name' => ['new' => $customerName]] + $rateChanges,
        );

        return redirect()->route('vehicle-revenue.index', [
            'date' => $request->input('date') ?: today()->toDateString(),
            'rate_customer' => $customerName === '*' ? null : $customerName,
        ])
            ->with('success', 'Tarif DT/CD berhasil disimpan.');
    }

    public function copyRate(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'source_date' => ['required', 'date'],
            'target_date' => ['required', 'date'],
            'date' => ['nullable', 'date'],
            'customer_name' => ['nullable', 'string', 'max:255'],
        ]);
        $customerName = trim($validated['customer_name'] ?? '') ?: '*';

        $auditableRate = null;
        DB::transaction(function () use ($validated, $customerName, $request, &$auditableRate): void {
            foreach (array_keys(VehicleVisit::vehicleTypes()) as $type) {
                $source = VehicleRate::query()
                    ->where('customer_name', $customerName)
                    ->where('vehicle_type', $type)
                    ->whereDate('effective_from', '<=', $validated['source_date'])
                    ->latest('effective_from')
                    ->first();

                if ($source === null) {
                    throw ValidationException::withMessages([
                        'source_date' => 'Tarif '.(VehicleVisit::vehicleTypes()[$type] ?? $type)." belum ada pada atau sebelum tanggal {$validated['source_date']}.",
                    ]);
                }

                $auditableRate = $this->saveRate(
                    $customerName,
                    $type,
                    $validated['target_date'],
                    $source->rate,
                    $request->user()->id,
                );
            }
        });

        $this->auditTrail->record(
            $request->user(),
            'vehicle_rate.copied',
            $auditableRate,
            "Tarif disalin dari {$validated['source_date']} ke {$validated['target_date']}.",
            [
                'customer_name' => ['new' => $customerName],
                'source_date' => ['new' => $validated['source_date']],
                'target_date' => ['new' => $validated['target_date']],
            ],
        );

        return redirect()->route('vehicle-revenue.index', [
            'date' => $validated['date'] ?? $validated['target_date'],
            'rate_customer' => $customerName === '*' ? null : $customerName,
        ])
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

            $groups = $this->completedVisitGroups($date);
            if ($groups->isEmpty()) {
                throw ValidationException::withMessages([
                    'recap_date' => 'Belum ada kendaraan selesai keluar pada tanggal ini untuk direkap.',
                ]);
            }

            $lines = collect($this->dailyRevenueLines($groups, $date));
            if ($lines->contains(fn (array $line): bool => $line['unit_rate'] === null)) {
                $missingLine = $lines->first(fn (array $line): bool => $line['unit_rate'] === null);
                throw ValidationException::withMessages([
                    'recap_date' => 'Tarif kendaraan '.(VehicleVisit::vehicleTypes()[$missingLine['vehicle_type']] ?? $missingLine['vehicle_type']).' untuk '.$missingLine['customer_name'].' belum tersedia pada tanggal tersebut.',
                ]);
            }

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

    private function completedVisitGroups(string $date): Collection
    {
        return VehicleVisit::query()
            ->whereDate('arrived_at', $date)
            ->whereNotNull('departed_at')
            ->selectRaw('customer_name, vehicle_type, COUNT(*) as vehicle_count')
            ->groupBy('customer_name', 'vehicle_type')
            ->orderBy('vehicle_type')
            ->orderBy('customer_name')
            ->get();
    }

    private function saveRate(
        string $customerName,
        string $vehicleType,
        string $effectiveFrom,
        int $rate,
        int $updatedBy,
    ): VehicleRate {
        $vehicleRate = VehicleRate::query()
            ->where('customer_name', $customerName)
            ->where('vehicle_type', $vehicleType)
            ->whereDate('effective_from', $effectiveFrom)
            ->first();

        if ($vehicleRate === null) {
            $vehicleRate = new VehicleRate([
                'customer_name' => $customerName,
                'vehicle_type' => $vehicleType,
                'effective_from' => $effectiveFrom,
            ]);
        }

        $vehicleRate->rate = $rate;
        $vehicleRate->updated_by = $updatedBy;
        $vehicleRate->save();

        return $vehicleRate;
    }

    private function dailyRevenueLines(Collection $visitGroups, string $date): array
    {
        if ($visitGroups->isEmpty()) {
            return [];
        }

        $globalRates = [];
        $customerRates = [];
        $rates = VehicleRate::query()
            ->whereIn('vehicle_type', array_keys(VehicleVisit::vehicleTypes()))
            ->whereDate('effective_from', '<=', $date)
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->get();

        foreach ($rates as $rate) {
            if ($rate->customer_name === '*') {
                $globalRates[$rate->vehicle_type] ??= $rate;

                continue;
            }

            $customerRates[$rate->customer_name][$rate->vehicle_type] ??= $rate;
        }

        $lines = [];
        foreach ($visitGroups as $group) {
            $customerRate = $customerRates[$group->customer_name][$group->vehicle_type] ?? null;
            $rate = $customerRate ?? $globalRates[$group->vehicle_type] ?? null;
            $lineCustomerName = $customerRate === null ? ($rate === null ? $group->customer_name : '*') : $group->customer_name;
            $lineKey = $lineCustomerName;

            if (! isset($lines[$group->vehicle_type][$lineKey])) {
                $lines[$group->vehicle_type][$lineKey] = [
                    'customer_name' => $lineCustomerName,
                    'vehicle_type' => $group->vehicle_type,
                    'vehicle_count' => 0,
                    'unit_rate' => $rate?->rate,
                    'amount' => $rate === null ? null : 0,
                ];
            }

            $lines[$group->vehicle_type][$lineKey]['vehicle_count'] += (int) $group->vehicle_count;
            if ($rate !== null) {
                $lines[$group->vehicle_type][$lineKey]['amount'] += (int) $group->vehicle_count * $rate->rate;
            }
        }

        return collect($lines)
            ->flatMap(fn (array $vehicleLines): array => array_values($vehicleLines))
            ->values()
            ->all();
    }

    public function photo(Request $request, VehicleVisit $vehicleVisit, string $side): BinaryFileResponse
    {
        if ($request->user()->role === 'operator') {
            abort_unless($vehicleVisit->recorded_by === $request->user()->id, 404);
        }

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
            'materialTypes' => VehicleVisit::materialTypes(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function operatorHistory(Request $request, array $filters): View
    {
        $visits = VehicleVisit::query()
            ->where('recorded_by', $request->user()->id)
            ->when($filters['date'] ?? null, fn (Builder $query, string $date) => $query->whereDate('arrived_at', $date))
            ->when($filters['customer'] ?? null, fn (Builder $query, string $customer) => $query->where('customer_name', $customer))
            ->when($filters['vehicle_type'] ?? null, fn (Builder $query, string $type) => $query->where('vehicle_type', $type))
            ->when($filters['plate'] ?? null, fn (Builder $query, string $plate) => $query->where('plate_number', 'like', '%'.trim($plate).'%'))
            ->latest('arrived_at')
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        return view('vehicle-visits.history', [
            'visits' => $visits,
            'filters' => $filters,
            'vehicleTypes' => VehicleVisit::vehicleTypes(),
            'materialTypes' => VehicleVisit::materialTypes(),
        ]);
    }
}
