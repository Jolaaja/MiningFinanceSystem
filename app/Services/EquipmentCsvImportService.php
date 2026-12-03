<?php

namespace App\Services;

use App\Models\Equipment;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class EquipmentCsvImportService
{
    public const HEADERS = [
        'code',
        'name',
        'type',
        'plate_number',
        'uses_hour_meter',
        'service_interval_hours',
    ];

    private const MAX_ROWS = 200;

    public function __construct(private AuditTrail $auditTrail) {}

    /**
     * @param  array<string, string>  $types
     * @return array{
     *     rows: list<array{line: int, data: array<string, string|null>, errors: list<string>}>,
     *     errors: list<string>,
     *     valid_rows: list<array{code: string, name: string, type: string, plate_number: string|null, uses_hour_meter: bool, service_interval_hours: string|null}>,
     *     can_import: bool
     * }
     */
    public function preview(UploadedFile $file, array $types): array
    {
        $path = $file->getRealPath();

        if (! is_string($path)) {
            throw new RuntimeException('File CSV tidak dapat dibaca.');
        }

        $stream = fopen($path, 'rb');

        if ($stream === false) {
            throw new RuntimeException('File CSV tidak dapat dibuka.');
        }

        try {
            $firstLine = fgets($stream);

            if ($firstLine === false) {
                return $this->emptyPreview('File CSV kosong.');
            }

            $delimiter = substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : ',';
            rewind($stream);

            $headers = fgetcsv($stream, null, $delimiter, '"', '\\');

            if (! is_array($headers)) {
                return $this->emptyPreview('Baris header CSV tidak ditemukan.');
            }

            if (isset($headers[0])) {
                $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $headers[0]) ?? (string) $headers[0];
            }

            $headers = array_map(
                static fn (mixed $header): string => mb_strtolower(trim((string) $header)),
                $headers,
            );
            $headerErrors = [];

            if (count($headers) !== count(array_unique($headers))) {
                $headerErrors[] = 'Nama kolom pada header CSV tidak boleh berulang.';
            }

            $missingHeaders = array_values(array_diff(self::HEADERS, $headers));
            $unexpectedHeaders = array_values(array_diff($headers, self::HEADERS));

            if ($missingHeaders !== []) {
                $headerErrors[] = 'Kolom wajib yang belum ada: '.implode(', ', $missingHeaders).'.';
            }

            if ($unexpectedHeaders !== []) {
                $headerErrors[] = 'Kolom tidak dikenal: '.implode(', ', $unexpectedHeaders).'.';
            }

            if ($headerErrors !== []) {
                return [
                    'rows' => [],
                    'errors' => $headerErrors,
                    'valid_rows' => [],
                    'can_import' => false,
                ];
            }

            $headerIndexes = array_flip($headers);
            $previewRows = [];
            $generalErrors = [];
            $lineNumber = 1;
            $recordCount = 0;

            while (($values = fgetcsv($stream, null, $delimiter, '"', '\\')) !== false) {
                $lineNumber++;

                if ($values === [null] || count(array_filter(
                    $values,
                    static fn (mixed $value): bool => trim((string) $value) !== '',
                )) === 0) {
                    continue;
                }

                $recordCount++;

                if ($recordCount > self::MAX_ROWS) {
                    $generalErrors[] = 'File hanya boleh berisi maksimal '.self::MAX_ROWS.' unit per impor.';

                    break;
                }

                if (count($values) !== count($headers)) {
                    $previewRows[] = [
                        'line' => $lineNumber,
                        'data' => array_fill_keys(self::HEADERS, ''),
                        'errors' => ['Jumlah kolom pada baris ini tidak sesuai dengan header CSV.'],
                    ];

                    continue;
                }

                $data = [];

                foreach (self::HEADERS as $header) {
                    $value = trim((string) $values[$headerIndexes[$header]]);
                    $data[$header] = in_array($header, ['plate_number', 'service_interval_hours'], true) && $value === ''
                        ? null
                        : $value;
                }

                $validator = Validator::make($data, [
                    'code' => ['required', 'string', 'max:30'],
                    'name' => ['required', 'string', 'max:120'],
                    'type' => ['required', 'string', Rule::in(array_keys($types))],
                    'plate_number' => ['nullable', 'string', 'max:30'],
                    'uses_hour_meter' => ['required', Rule::in(['0', '1'])],
                    'service_interval_hours' => [
                        Rule::requiredIf(($data['uses_hour_meter'] ?? null) === '1'),
                        'nullable',
                        'numeric',
                        'decimal:0,1',
                        'min:0.1',
                        'max:999999999.9',
                    ],
                ], [
                    'code.required' => 'Kode unit wajib diisi.',
                    'code.max' => 'Kode unit maksimal 30 karakter.',
                    'name.required' => 'Nama unit wajib diisi.',
                    'name.max' => 'Nama unit maksimal 120 karakter.',
                    'type.in' => 'Jenis alat tidak dikenali. Gunakan kode jenis yang tersedia.',
                    'plate_number.max' => 'Nomor polisi maksimal 30 karakter.',
                    'uses_hour_meter.required' => 'Kolom uses_hour_meter wajib diisi dengan 0 atau 1.',
                    'uses_hour_meter.in' => 'Kolom uses_hour_meter hanya boleh berisi 0 atau 1.',
                    'service_interval_hours.required' => 'Isi interval servis jika unit memakai hour meter.',
                    'service_interval_hours.numeric' => 'Interval servis harus berupa angka.',
                    'service_interval_hours.decimal' => 'Interval servis maksimal memakai satu angka desimal.',
                    'service_interval_hours.min' => 'Interval servis minimal 0,1 jam.',
                    'service_interval_hours.max' => 'Interval servis melebihi batas.',
                ]);
                $rowErrors = $validator->errors()->all();

                if (($data['uses_hour_meter'] ?? null) === '0' && filled($data['service_interval_hours'] ?? null)) {
                    $rowErrors[] = 'Kosongkan interval servis jika unit tidak memakai hour meter.';
                }

                $previewRows[] = [
                    'line' => $lineNumber,
                    'data' => $data,
                    'errors' => $rowErrors,
                ];
            }

            if ($recordCount === 0) {
                $generalErrors[] = 'CSV harus memiliki minimal satu baris data unit.';
            }

            $codeRows = [];

            foreach ($previewRows as $index => $row) {
                $code = trim((string) ($row['data']['code'] ?? ''));

                if ($code !== '') {
                    $codeRows[mb_strtolower($code)][] = $index;
                }
            }

            foreach ($codeRows as $indexes) {
                if (count($indexes) < 2) {
                    continue;
                }

                foreach ($indexes as $index) {
                    $previewRows[$index]['errors'][] = 'Kode unit muncul lebih dari sekali dalam file.';
                }
            }

            $codesToCheck = [];

            foreach ($previewRows as $row) {
                if ($row['errors'] === []) {
                    $codesToCheck[] = $row['data']['code'];
                }
            }

            $existingCodes = Equipment::query()
                ->whereIn('code', $codesToCheck)
                ->pluck('code')
                ->map(static fn (string $code): string => mb_strtolower($code))
                ->all();
            $existingCodeLookup = array_fill_keys($existingCodes, true);

            foreach ($previewRows as &$row) {
                $code = mb_strtolower((string) ($row['data']['code'] ?? ''));

                if ($row['errors'] === [] && isset($existingCodeLookup[$code])) {
                    $row['errors'][] = 'Kode unit sudah terdaftar. Baris ini tidak dapat diimpor.';
                }
            }

            unset($row);

            $validRows = [];

            foreach ($previewRows as $row) {
                if ($row['errors'] !== []) {
                    continue;
                }

                $validRows[] = [
                    'code' => $row['data']['code'],
                    'name' => $row['data']['name'],
                    'type' => $row['data']['type'],
                    'plate_number' => $row['data']['plate_number'],
                    'uses_hour_meter' => $row['data']['uses_hour_meter'] === '1',
                    'service_interval_hours' => $row['data']['service_interval_hours'],
                ];
            }

            return [
                'rows' => $previewRows,
                'errors' => $generalErrors,
                'valid_rows' => $validRows,
                'can_import' => $generalErrors === []
                    && $previewRows !== []
                    && count($validRows) === count($previewRows),
            ];
        } finally {
            fclose($stream);
        }
    }

    /**
     * @param  list<array{code: string, name: string, type: string, plate_number: string|null, uses_hour_meter: bool, service_interval_hours: string|null}>  $rows
     */
    public function import(array $rows, User $actor): int
    {
        if ($rows === []) {
            throw ValidationException::withMessages([
                'equipment_import' => 'Tidak ada data unit yang siap diimpor.',
            ]);
        }

        return DB::transaction(function () use ($rows, $actor): int {
            $existingCode = Equipment::query()
                ->whereIn('code', array_column($rows, 'code'))
                ->value('code');

            if ($existingCode !== null) {
                throw ValidationException::withMessages([
                    'equipment_import' => "Kode unit {$existingCode} sudah terdaftar. Buat pratinjau baru setelah file diperbaiki.",
                ]);
            }

            foreach ($rows as $row) {
                $equipment = Equipment::query()->create([
                    ...$row,
                    'is_active' => true,
                ]);

                $this->auditTrail->record(
                    $actor,
                    'equipment.created',
                    $equipment,
                    'Unit diimpor dari CSV: '.$equipment->code,
                    [
                        'code' => ['old' => null, 'new' => $equipment->code],
                        'name' => ['old' => null, 'new' => $equipment->name],
                        'type' => ['old' => null, 'new' => $equipment->type],
                        'plate_number' => ['old' => null, 'new' => $equipment->plate_number],
                        'is_active' => ['old' => null, 'new' => $equipment->is_active],
                        'uses_hour_meter' => ['old' => null, 'new' => $equipment->uses_hour_meter],
                        'service_interval_hours' => [
                            'old' => null,
                            'new' => $equipment->service_interval_hours,
                        ],
                    ],
                );
            }

            return count($rows);
        });
    }

    /**
     * @return array{
     *     rows: list<array{line: int, data: array<string, string|null>, errors: list<string>}>,
     *     errors: list<string>,
     *     valid_rows: list<array{code: string, name: string, type: string, plate_number: string|null, uses_hour_meter: bool, service_interval_hours: string|null}>,
     *     can_import: bool
     * }
     */
    private function emptyPreview(string $error): array
    {
        return [
            'rows' => [],
            'errors' => [$error],
            'valid_rows' => [],
            'can_import' => false,
        ];
    }
}
