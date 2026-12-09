<?php

namespace App\Http\Controllers;

use App\Models\Equipment;
use App\Models\User;
use App\Models\WorkLog;
use App\Notifications\SubmissionNotification;
use App\Services\AuditTrail;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class WorkLogController extends Controller
{
    public function __construct(private AuditTrail $auditTrail) {}

    public function index(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();
        $canViewAll = $user->canViewAllOperations();
        $statusOptions = [
            WorkLog::STATUS_PENDING,
            WorkLog::STATUS_APPROVED,
            WorkLog::STATUS_REJECTED,
        ];

        if ($user->role === 'operator') {
            $statusOptions[] = WorkLog::STATUS_IN_PROGRESS;
        }

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in($statusOptions)],
            'equipment_id' => ['nullable', 'integer', Rule::exists('equipment', 'id')],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
        ]);
        $search = trim($filters['q'] ?? '');
        $status = $filters['status'] ?? null;
        $workLogs = WorkLog::query()
            ->with(['equipment', 'operator', 'photoEvidences.lastUploader'])
            ->withCount('resubmissions')
            ->when(! $canViewAll, fn (Builder $query) => $query->where('user_id', $user->id))
            ->when(
                $canViewAll,
                fn (Builder $query) => $query->where('status', '!=', WorkLog::STATUS_IN_PROGRESS),
            )
            ->when($status !== null, fn (Builder $query) => $query->where('status', $status))
            ->when(
                ($filters['equipment_id'] ?? null) !== null,
                fn (Builder $query) => $query->where('equipment_id', $filters['equipment_id']),
            )
            ->when(
                ($filters['date_from'] ?? null) !== null,
                fn (Builder $query) => $query->where('work_date', '>=', $filters['date_from']),
            )
            ->when(
                ($filters['date_to'] ?? null) !== null,
                fn (Builder $query) => $query->where('work_date', '<=', $filters['date_to']),
            )
            ->when($search !== '', function (Builder $query) use ($search, $canViewAll): void {
                $query->where(function (Builder $searchQuery) use ($search, $canViewAll): void {
                    $pattern = '%'.$search.'%';
                    $searchQuery
                        ->where('description', 'like', $pattern)
                        ->orWhereHas('equipment', fn (Builder $equipmentQuery) => $equipmentQuery->where(
                            fn (Builder $equipmentColumns) => $equipmentColumns
                                ->where('code', 'like', $pattern)
                                ->orWhere('name', 'like', $pattern),
                        ));

                    if ($canViewAll) {
                        $searchQuery->orWhereHas('operator', fn (Builder $operatorQuery) => $operatorQuery->where('name', 'like', $pattern));
                    }
                });
            })
            ->latest('work_date')
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return view('work-logs.index', [
            'workLogs' => $workLogs,
            'canReview' => $user->canReviewFinance(),
            'equipmentOptions' => Equipment::query()->orderBy('code')->get(),
            'filters' => $filters,
            'hasFilters' => collect($filters)->contains(fn (mixed $value): bool => $value !== null && $value !== ''),
            'statuses' => [
                WorkLog::STATUS_PENDING => 'Menunggu',
                WorkLog::STATUS_APPROVED => 'Disetujui',
                WorkLog::STATUS_REJECTED => 'Ditolak',
            ] + ($user->role === 'operator'
                ? [WorkLog::STATUS_IN_PROGRESS => 'Sedang berjalan']
                : []),
        ]);
    }

    public function create(Request $request): View|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (! $user->canSubmitWorkLogs()) {
            return redirect()->route('work-logs.index');
        }

        return $this->workLogForm($request, null);
    }

    public function edit(Request $request, WorkLog $workLog): View
    {
        /** @var User $user */
        $user = $request->user();
        $this->ensureCanEditPending($workLog, $user);

        return $this->workLogForm($request, null, $workLog);
    }

    public function resubmit(Request $request, WorkLog $workLog): View
    {
        /** @var User $user */
        $user = $request->user();
        $this->ensureCanResubmit($workLog, $user);

        return $this->workLogForm($request, $workLog);
    }

    private function workLogForm(Request $request, ?WorkLog $resubmission, ?WorkLog $editing = null): View
    {
        $formRecord = $editing ?? $resubmission;
        $formRecord?->loadMissing('photoEvidences.lastUploader');

        return view('work-logs.create', [
            'equipment' => Equipment::query()
                ->where('is_active', true)
                ->when($editing !== null, fn (Builder $query) => $query->orWhereKey($editing->equipment_id))
                ->orderBy('code')
                ->get(),
            'resubmission' => $resubmission,
            'editing' => $editing,
            'formRecord' => $formRecord,
            'isFieldManager' => $request->user()->role === 'operator',
            'requiresPhotoEvidence' => $request->user()->role === 'operator',
            'hasReusableEvidence' => $formRecord?->evidence_path !== null
                && Storage::disk('local')->exists($formRecord->evidence_path),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        if ($request->user()->role === 'operator') {
            return $this->startWorkLog($request);
        }

        return $this->saveWorkLog($request, null);
    }

    private function startWorkLog(Request $request): RedirectResponse
    {
        $equipmentId = $request->input('equipment_id');
        $equipment = is_numeric($equipmentId)
            ? Equipment::query()->find((int) $equipmentId)
            : null;
        $usesHourMeter = $equipment?->uses_hour_meter === true;
        $meterRules = $usesHourMeter
            ? ['required', 'numeric', 'decimal:0,1', 'min:0', 'max:999999999.9']
            : ['prohibited'];

        $validated = $request->validate([
            'equipment_id' => [
                'required',
                'integer',
                Rule::exists('equipment', 'id')->where('is_active', true),
            ],
            'work_date' => ['prohibited'],
            'start_time' => ['prohibited'],
            'end_time' => ['prohibited'],
            'description' => ['required', 'string', 'max:2000'],
            'meter_start' => $meterRules,
            'meter_end' => ['prohibited'],
            'evidence' => ['prohibited'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $startedAt = now();
        $workDate = $startedAt->toDateString();
        $startTime = $startedAt->format('H:i:s');

        DB::transaction(function () use ($validated, $user, $usesHourMeter, $workDate, $startTime): void {
            $equipment = Equipment::query()->lockForUpdate()->findOrFail($validated['equipment_id']);
            abort_unless($equipment->is_active, 409, 'Unit ini tidak lagi aktif untuk pencatatan.');
            abort_unless(
                $equipment->uses_hour_meter === $usesHourMeter,
                409,
                'Pengaturan hour meter unit berubah. Muat ulang halaman lalu coba kembali.',
            );

            if (
                $usesHourMeter
                && $equipment->current_hour_meter !== null
                && (float) $validated['meter_start'] < (float) $equipment->current_hour_meter
            ) {
                throw ValidationException::withMessages([
                    'meter_start' => 'Angka hour meter mulai tidak boleh lebih rendah dari catatan terakhir unit.',
                ]);
            }

            $workLog = WorkLog::query()->create([
                'equipment_id' => $equipment->id,
                'user_id' => $user->id,
                'work_date' => $workDate,
                'start_time' => $startTime,
                'end_time' => null,
                'description' => $validated['description'],
                'meter_start' => $validated['meter_start'] ?? null,
                'meter_end' => null,
                'status' => WorkLog::STATUS_IN_PROGRESS,
            ]);

            $this->auditTrail->record(
                $user,
                'work_log.started',
                $workLog,
                'Aktivitas alat dimulai',
                [
                    'status' => ['old' => null, 'new' => $workLog->status],
                    'equipment_id' => ['old' => null, 'new' => $workLog->equipment_id],
                    'work_date' => ['old' => null, 'new' => $workLog->work_date->toDateString()],
                    'start_time' => ['old' => null, 'new' => $workLog->start_time],
                    'meter_start' => ['old' => null, 'new' => $workLog->meter_start],
                ],
            );
        });

        return redirect()->route('work-logs.index')
            ->with('success', 'Aktivitas dimulai. Tekan “Selesaikan shift” saat pekerjaan berakhir.');
    }

    public function finish(Request $request, WorkLog $workLog): View
    {
        /** @var User $user */
        $user = $request->user();
        $this->ensureCanFinish($workLog, $user);

        return view('work-logs.finish', [
            'workLog' => $workLog->loadMissing('equipment'),
            'requiresHourMeter' => $workLog->meter_start !== null,
        ]);
    }

    public function finishStore(Request $request, WorkLog $workLog): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->ensureCanFinish($workLog, $user);

        $validated = $request->validate([
            'work_date' => ['prohibited'],
            'start_time' => ['prohibited'],
            'end_time' => ['prohibited'],
            'equipment_id' => ['prohibited'],
            'description' => ['prohibited'],
            'meter_start' => ['prohibited'],
            'meter_end' => $workLog->meter_start !== null
                ? ['required', 'numeric', 'decimal:0,1', 'min:0', 'max:999999999.9']
                : ['prohibited'],
            'evidence' => [
                'required',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:5120',
            ],
        ], [
            'evidence.required' => 'Foto aktivitas wajib diunggah sebelum mengakhiri shift.',
            'meter_end.required' => 'Angka hour meter selesai wajib diisi sebelum mengakhiri shift.',
        ]);

        $storedEvidencePath = null;

        try {
            DB::transaction(function () use (
                $request,
                $workLog,
                $user,
                $validated,
                &$storedEvidencePath,
            ): void {
                $lockedWorkLog = WorkLog::query()->lockForUpdate()->findOrFail($workLog->id);
                $this->ensureCanFinish($lockedWorkLog, $user);

                if (
                    $lockedWorkLog->meter_start !== null
                    && (float) $validated['meter_end'] < (float) $lockedWorkLog->meter_start
                ) {
                    throw ValidationException::withMessages([
                        'meter_end' => 'Angka hour meter selesai tidak boleh lebih rendah dari angka mulai.',
                    ]);
                }

                $previousStatus = $lockedWorkLog->status;
                $previousEvidencePath = $lockedWorkLog->evidence_path;
                $lockedWorkLog->update([
                    'end_time' => now()->format('H:i:s'),
                    'meter_end' => $validated['meter_end'] ?? null,
                    'evidence_path' => $this->storeEvidence(
                        $request,
                        $previousEvidencePath,
                        $storedEvidencePath,
                    ),
                    'status' => WorkLog::STATUS_PENDING,
                ]);

                $this->auditTrail->record(
                    $user,
                    'work_log.submitted',
                    $lockedWorkLog,
                    'Aktivitas alat selesai dan dikirim untuk ditinjau',
                    [
                        'status' => ['old' => $previousStatus, 'new' => $lockedWorkLog->status],
                        'end_time' => ['old' => null, 'new' => $lockedWorkLog->end_time],
                        'meter_end' => ['old' => null, 'new' => $lockedWorkLog->meter_end],
                        'evidence_added' => $lockedWorkLog->evidence_path !== $previousEvidencePath,
                    ],
                );

                $equipmentCode = Equipment::query()->whereKey($lockedWorkLog->equipment_id)->value('code');

                if (! is_string($equipmentCode)) {
                    abort(404);
                }

                $financeUsers = User::query()
                    ->where('role', 'finance')
                    ->where('is_active', true)
                    ->get();

                Notification::send(
                    $financeUsers,
                    SubmissionNotification::workLogSubmitted($lockedWorkLog, $user->name, $equipmentCode),
                );
            });
        } catch (\Throwable $exception) {
            if (
                $storedEvidencePath !== null
                && ! Storage::disk('local')->delete($storedEvidencePath)
            ) {
                report(new RuntimeException('Bukti aktivitas alat gagal dibersihkan setelah transaksi dibatalkan.'));
            }

            throw $exception;
        }

        return redirect()->route('work-logs.index')
            ->with('success', 'Aktivitas selesai dan berhasil dikirim ke Keuangan.');
    }

    public function storeResubmission(Request $request, WorkLog $workLog): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->ensureCanResubmit($workLog, $user);

        return $this->saveWorkLog($request, $workLog);
    }

    public function updatePending(Request $request, WorkLog $workLog): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->ensureCanEditPending($workLog, $user);

        return $this->saveWorkLog($request, null, $workLog);
    }

    private function saveWorkLog(Request $request, ?WorkLog $resubmission, ?WorkLog $editing = null): RedirectResponse
    {
        $isFieldManager = $request->user()->role === 'operator';
        $source = $editing ?? $resubmission;

        abort_if(
            $isFieldManager && $source === null,
            409,
            'Manager Lapangan harus memulai aktivitas sebelum menyelesaikannya.',
        );

        $equipmentId = $request->input('equipment_id');
        $selectedEquipment = is_numeric($equipmentId)
            ? Equipment::query()->find((int) $equipmentId)
            : null;
        $usesHourMeter = $selectedEquipment?->uses_hour_meter === true;
        $meterRules = $usesHourMeter
            ? ['required', 'numeric', 'decimal:0,1', 'min:0', 'max:999999999.9']
            : ['prohibited'];
        $validated = $request->validate([
            'equipment_id' => [
                'required',
                'integer',
                Rule::exists('equipment', 'id')->where(function ($query) use ($editing): void {
                    $query->where('is_active', true);

                    if ($editing !== null) {
                        $query->orWhere('id', $editing->equipment_id);
                    }
                }),
            ],
            'work_date' => $isFieldManager
                ? ['prohibited']
                : ['required', 'date', 'before_or_equal:today'],
            'start_time' => $isFieldManager
                ? ['prohibited']
                : ['required', 'date_format:H:i'],
            'end_time' => $isFieldManager
                ? ['prohibited']
                : ['required', 'date_format:H:i', 'different:start_time'],
            'description' => ['required', 'string', 'max:2000'],
            'meter_start' => $meterRules,
            'meter_end' => [...$meterRules, 'gte:meter_start'],
            'evidence' => [
                Rule::requiredIf(
                    $request->user()->role === 'operator'
                    && ($editing === null || $editing->evidence_path === null),
                ),
                'nullable',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:5120',
            ],
        ], [
            'evidence.required' => 'Foto aktivitas wajib diunggah untuk setiap pengajuan.',
        ]);

        $validated['work_date'] = $isFieldManager
            ? $source->work_date->toDateString()
            : $validated['work_date'];
        $validated['start_time'] = $isFieldManager
            ? $source->start_time
            : $validated['start_time'];
        $validated['end_time'] = $isFieldManager
            ? $source->end_time
            : $validated['end_time'];

        if (
            $usesHourMeter
            && $selectedEquipment?->current_hour_meter !== null
            && (float) $validated['meter_start'] < (float) $selectedEquipment->current_hour_meter
        ) {
            throw ValidationException::withMessages([
                'meter_start' => 'Angka hour meter mulai tidak boleh lebih rendah dari catatan terakhir unit.',
            ]);
        }

        unset($validated['evidence']);

        $attributes = [
            ...$validated,
            'user_id' => $request->user()->id,
            'status' => WorkLog::STATUS_PENDING,
            'resubmitted_from_id' => $resubmission?->id,
        ];

        /** @var User $user */
        $user = $request->user();
        $storedEvidencePath = null;

        try {
            DB::transaction(function () use (
                $resubmission,
                $editing,
                $request,
                $user,
                $isFieldManager,
                $attributes,
                &$storedEvidencePath,
            ): void {
                $evidenceSource = null;
                $this->ensureCurrentDayForFieldManager($user, $attributes['work_date']);

                if ($resubmission !== null) {
                    $source = WorkLog::query()->lockForUpdate()->findOrFail($resubmission->id);
                    $this->ensureCanResubmit($source, $user);
                    $evidenceSource = $source;

                    if ($isFieldManager) {
                        $attributes['work_date'] = $source->work_date->toDateString();
                        $attributes['start_time'] = $source->start_time;
                        $attributes['end_time'] = $source->end_time;
                    }
                }

                if ($editing !== null) {
                    $workLog = WorkLog::query()->lockForUpdate()->findOrFail($editing->id);
                    $this->ensureCanEditPending($workLog, $user);
                    $evidenceSource = $workLog;

                    if ($isFieldManager) {
                        $attributes['work_date'] = $workLog->work_date->toDateString();
                        $attributes['start_time'] = $workLog->start_time;
                        $attributes['end_time'] = $workLog->end_time;
                    }

                    $previousValues = [
                        'equipment_id' => $workLog->equipment_id,
                        'work_date' => $workLog->work_date->toDateString(),
                        'start_time' => $workLog->start_time,
                        'end_time' => $workLog->end_time,
                        'description' => $workLog->description,
                        'evidence_path' => $workLog->evidence_path,
                        'meter_start' => $workLog->meter_start,
                        'meter_end' => $workLog->meter_end,
                    ];
                    $attributes['evidence_path'] = $this->storeEvidence(
                        $request,
                        $evidenceSource?->evidence_path,
                        $storedEvidencePath,
                    );

                    $workLog->update($attributes);
                    $this->auditTrail->record(
                        $user,
                        'work_log.updated',
                        $workLog,
                        'Pengajuan aktivitas alat diperbarui',
                        [
                            'equipment_id' => ['old' => $previousValues['equipment_id'], 'new' => $workLog->equipment_id],
                            'work_date' => ['old' => $previousValues['work_date'], 'new' => $workLog->work_date->toDateString()],
                            'start_time' => ['old' => $previousValues['start_time'], 'new' => $workLog->start_time],
                            'end_time' => ['old' => $previousValues['end_time'], 'new' => $workLog->end_time],
                            'description' => ['old' => $previousValues['description'], 'new' => $workLog->description],
                            'evidence_replaced' => $previousValues['evidence_path'] !== $workLog->evidence_path,
                            'meter_start' => ['old' => $previousValues['meter_start'], 'new' => $workLog->meter_start],
                            'meter_end' => ['old' => $previousValues['meter_end'], 'new' => $workLog->meter_end],
                        ],
                    );
                    $equipmentCode = Equipment::query()->whereKey($workLog->equipment_id)->value('code');

                    if (! is_string($equipmentCode)) {
                        abort(404);
                    }

                    $financeUsers = User::query()
                        ->where('role', 'finance')
                        ->where('is_active', true)
                        ->get();

                    Notification::send(
                        $financeUsers,
                        SubmissionNotification::workLogUpdated($workLog, $user->name, $equipmentCode),
                    );

                    return;
                }

                $attributes['evidence_path'] = $this->storeEvidence(
                    $request,
                    $evidenceSource?->evidence_path,
                    $storedEvidencePath,
                );

                $workLog = WorkLog::create($attributes);
                $this->auditTrail->record(
                    $user,
                    $resubmission === null ? 'work_log.submitted' : 'work_log.resubmitted',
                    $workLog,
                    $resubmission === null ? 'Aktivitas alat diajukan' : 'Pengajuan ulang aktivitas alat dikirim',
                    [
                        'status' => ['old' => null, 'new' => $workLog->status],
                        'equipment_id' => ['old' => null, 'new' => $workLog->equipment_id],
                        'work_date' => ['old' => null, 'new' => $workLog->work_date->toDateString()],
                        'start_time' => ['old' => null, 'new' => $workLog->start_time],
                        'end_time' => ['old' => null, 'new' => $workLog->end_time],
                        'meter_start' => ['old' => null, 'new' => $workLog->meter_start],
                        'meter_end' => ['old' => null, 'new' => $workLog->meter_end],
                    ],
                );
                $equipmentCode = Equipment::query()->whereKey($workLog->equipment_id)->value('code');

                if (! is_string($equipmentCode)) {
                    abort(404);
                }

                $financeUsers = User::query()
                    ->where('role', 'finance')
                    ->where('is_active', true)
                    ->get();

                Notification::send(
                    $financeUsers,
                    SubmissionNotification::workLogSubmitted($workLog, $user->name, $equipmentCode),
                );
            });
        } catch (\Throwable $exception) {
            if (
                $storedEvidencePath !== null
                && ! Storage::disk('local')->delete($storedEvidencePath)
            ) {
                report(new RuntimeException('Bukti aktivitas alat gagal dibersihkan setelah transaksi dibatalkan.'));
            }

            throw $exception;
        }

        return redirect()->route('work-logs.index')->with(
            'success',
            $editing !== null
                ? 'Perubahan aktivitas berhasil disimpan dan dikirim kembali untuk ditinjau.'
                : ($resubmission === null
                ? 'Aktivitas alat berhasil dikirim.'
                : 'Pengajuan ulang berhasil dikirim. Riwayat penolakan sebelumnya tetap tersimpan.'),
        );
    }

    private function storeEvidence(Request $request, ?string $existingPath, ?string &$storedPath): ?string
    {
        if ($request->hasFile('evidence')) {
            $path = $request->file('evidence')->store('work-logs', 'local');

            if (! is_string($path)) {
                throw new RuntimeException('Bukti aktivitas alat gagal disimpan.');
            }

            $storedPath = $path;

            return $path;
        }

        return $existingPath !== null && Storage::disk('local')->exists($existingPath)
            ? $existingPath
            : null;
    }

    public function review(Request $request, WorkLog $workLog): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in([WorkLog::STATUS_APPROVED, WorkLog::STATUS_REJECTED])],
            'review_note' => [
                'nullable',
                'string',
                'max:1000',
                Rule::requiredIf($request->input('status') === WorkLog::STATUS_REJECTED),
            ],
        ]);

        DB::transaction(function () use ($workLog, $validated, $request): void {
            $lockedWorkLog = WorkLog::query()->lockForUpdate()->findOrFail($workLog->id);

            if ($lockedWorkLog->status !== WorkLog::STATUS_PENDING) {
                abort(409, 'Aktivitas ini sudah pernah ditinjau.');
            }

            $previousStatus = $lockedWorkLog->status;
            $lockedWorkLog->update([
                'status' => $validated['status'],
                'review_note' => $validated['review_note'] ?? null,
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
            ]);

            if ($validated['status'] === WorkLog::STATUS_APPROVED && $lockedWorkLog->meter_end !== null) {
                $meterEquipment = Equipment::query()->lockForUpdate()->findOrFail($lockedWorkLog->equipment_id);
                $previousMeter = $meterEquipment->current_hour_meter;

                if (
                    $previousMeter !== null
                    && (float) $lockedWorkLog->meter_start < (float) $previousMeter
                ) {
                    abort(409, 'Catatan hour meter unit sudah berubah. Periksa kembali angka sebelum menyetujui aktivitas ini.');
                }

                $meterEquipment->update(['current_hour_meter' => $lockedWorkLog->meter_end]);
                $this->auditTrail->record(
                    $request->user(),
                    'equipment.meter_updated',
                    $meterEquipment,
                    'Hour meter unit diperbarui: '.$meterEquipment->code,
                    [
                        'current_hour_meter' => [
                            'old' => $previousMeter,
                            'new' => $meterEquipment->current_hour_meter,
                        ],
                    ],
                );
            }

            $this->auditTrail->record(
                $request->user(),
                'work_log.reviewed',
                $lockedWorkLog,
                $validated['status'] === WorkLog::STATUS_APPROVED
                    ? 'Aktivitas alat disetujui'
                    : 'Aktivitas alat ditolak',
                [
                    'status' => ['old' => $previousStatus, 'new' => $lockedWorkLog->status],
                    'review_note' => ['old' => null, 'new' => $lockedWorkLog->review_note],
                ],
            );

            $lockedWorkLog->operator()->firstOrFail()->notify(
                SubmissionNotification::workLogReviewed($lockedWorkLog),
            );
        });

        return redirect()->route('work-logs.index')->with('success', 'Status aktivitas berhasil diperbarui.');
    }

    public function evidence(Request $request, WorkLog $workLog): BinaryFileResponse
    {
        abort_if($workLog->evidence_path === null, 404);
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->canViewAllOperations() || $user->id === $workLog->user_id, 404);
        abort_unless(str_starts_with($workLog->evidence_path, 'work-logs/'), 404);

        $disk = Storage::disk('local');
        abort_unless($disk->exists($workLog->evidence_path), 404);

        return response()->file($disk->path($workLog->evidence_path), [
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function ensureCanFinish(WorkLog $workLog, User $user): void
    {
        abort_unless($user->role === 'operator' && $user->id === $workLog->user_id, 404);
        abort_if($workLog->status !== WorkLog::STATUS_IN_PROGRESS, 409);
    }

    private function ensureCanResubmit(WorkLog $workLog, User $user): void
    {
        abort_unless($user->id === $workLog->user_id, 404);
        abort_if($workLog->status !== WorkLog::STATUS_REJECTED, 409);
        abort_if($workLog->resubmissions()->exists(), 409);
        abort_if(
            $user->role === 'operator' && $workLog->work_date->toDateString() !== today()->toDateString(),
            409,
            'Aktivitas hanya dapat diperbarui pada tanggal pencatatan.',
        );
    }

    private function ensureCanEditPending(WorkLog $workLog, User $user): void
    {
        abort_unless($user->id === $workLog->user_id, 404);
        abort_if($workLog->status !== WorkLog::STATUS_PENDING, 409);
        abort_if(
            $user->role === 'operator' && $workLog->work_date->toDateString() !== today()->toDateString(),
            409,
            'Aktivitas hanya dapat diperbarui pada tanggal pencatatan.',
        );
    }

    private function ensureCurrentDayForFieldManager(User $user, string $workDate): void
    {
        abort_if(
            $user->role === 'operator' && $workDate !== today()->toDateString(),
            409,
            'Aktivitas alat hanya dapat dicatat pada tanggal hari ini.',
        );
    }
}
