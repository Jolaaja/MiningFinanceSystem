<?php

namespace App\Http\Controllers;

use App\Models\Equipment;
use App\Models\User;
use App\Services\AuditTrail;
use App\Services\EquipmentCsvImportService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EquipmentController extends Controller
{
    public function __construct(private AuditTrail $auditTrail) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['all', 'active', 'inactive', 'meter'])],
        ]);
        $search = trim($filters['q'] ?? '');
        $status = $filters['status'] ?? 'all';

        return view('equipment.index', [
            'equipment' => Equipment::query()
                ->when($search !== '', fn (Builder $query) => $query
                    ->where(fn (Builder $searchQuery) => $searchQuery
                        ->where('code', 'like', '%'.$search.'%')
                        ->orWhere('name', 'like', '%'.$search.'%')
                        ->orWhere('plate_number', 'like', '%'.$search.'%')))
                ->when(
                    $status === 'active',
                    fn (Builder $query) => $query->where('is_active', true),
                )
                ->when(
                    $status === 'inactive',
                    fn (Builder $query) => $query->where('is_active', false),
                )
                ->when(
                    $status === 'meter',
                    fn (Builder $query) => $query->where('uses_hour_meter', true),
                )
                ->orderBy('code')
                ->paginate(15)
                ->withQueryString(),
            'types' => $this->types(),
            'filters' => $filters,
            'statusCounts' => [
                'all' => Equipment::query()->count(),
                'active' => Equipment::query()->where('is_active', true)->count(),
                'inactive' => Equipment::query()->where('is_active', false)->count(),
                'meter' => Equipment::query()->where('uses_hour_meter', true)->count(),
            ],
            'hasFilters' => collect($filters)->contains(fn (mixed $value): bool => $value !== null && $value !== ''),
        ]);
    }

    public function downloadImportTemplate(): StreamedResponse
    {
        return response()->streamDownload(static function (): void {
            $stream = fopen('php://output', 'wb');

            if ($stream === false) {
                throw new RuntimeException('Template CSV tidak dapat dibuat.');
            }

            try {
                fwrite($stream, "\xEF\xBB\xBF");
                fputcsv($stream, EquipmentCsvImportService::HEADERS, ',', '"', '\\');
            } finally {
                fclose($stream);
            }
        }, 'template-unit.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function previewImport(Request $request, EquipmentCsvImportService $importer): View
    {
        $request->session()->forget('equipment_import_preview');

        $request->validate([
            'equipment_csv' => ['required', 'file', 'mimes:csv,txt', 'extensions:csv,txt', 'max:1024'],
        ], [
            'equipment_csv.required' => 'Pilih file CSV daftar unit.',
            'equipment_csv.file' => 'File yang dipilih tidak dapat dibaca.',
            'equipment_csv.mimes' => 'File harus berisi data CSV atau teks.',
            'equipment_csv.extensions' => 'Gunakan ekstensi file .csv atau .txt.',
            'equipment_csv.max' => 'Ukuran file maksimal 1 MB.',
        ]);

        $file = $request->file('equipment_csv');

        if (! $file instanceof UploadedFile) {
            throw new RuntimeException('File CSV tidak tersedia setelah validasi.');
        }

        $preview = $importer->preview($file, $this->types());
        $previewToken = null;

        if ($preview['can_import']) {
            $previewToken = Str::random(40);

            /** @var User $user */
            $user = $request->user();
            $request->session()->put('equipment_import_preview', [
                'token' => $previewToken,
                'user_id' => $user->id,
                'expires_at' => now()->addMinutes(15)->timestamp,
                'rows' => $preview['valid_rows'],
            ]);
        }

        return view('equipment.import-preview', [
            'previewRows' => $preview['rows'],
            'generalErrors' => $preview['errors'],
            'previewToken' => $previewToken,
            'types' => $this->types(),
        ]);
    }

    public function importCsv(Request $request, EquipmentCsvImportService $importer): RedirectResponse
    {
        $validated = $request->validate([
            'preview_token' => ['required', 'string', 'size:40'],
        ]);
        $preview = $request->session()->get('equipment_import_preview');
        $user = $request->user();

        if (
            ! is_array($preview)
            || ! is_string($preview['token'] ?? null)
            || ! hash_equals($preview['token'], $validated['preview_token'])
            || ! is_numeric($preview['user_id'] ?? null)
            || (int) $preview['user_id'] !== $user?->id
            || ! is_numeric($preview['expires_at'] ?? null)
            || (int) $preview['expires_at'] < now()->timestamp
            || ! is_array($preview['rows'] ?? null)
            || $preview['rows'] === []
            || ! ($user instanceof User)
        ) {
            $request->session()->forget('equipment_import_preview');

            return redirect()->route('equipment.index')
                ->withErrors(['equipment_import' => 'Pratinjau import tidak berlaku atau sudah kedaluwarsa. Unggah file lagi.']);
        }

        try {
            $importedCount = $importer->import($preview['rows'], $user);
        } catch (ValidationException $exception) {
            $request->session()->forget('equipment_import_preview');

            return redirect()->route('equipment.index')->withErrors($exception->errors());
        }

        $request->session()->forget('equipment_import_preview');

        return redirect()->route('equipment.index')
            ->with('success', "{$importedCount} unit berhasil diimpor dari CSV.");
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:30', Rule::unique('equipment', 'code')],
            'name' => ['required', 'string', 'max:120'],
            'type' => ['required', Rule::in(array_keys($this->types()))],
            'plate_number' => ['nullable', 'string', 'max:30'],
            'uses_hour_meter' => ['sometimes', 'boolean'],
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
