<?php

namespace App\Http\Controllers;

use App\Models\Equipment;
use App\Models\User;
use App\Models\WorkLog;
use App\Notifications\SubmissionNotification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class WorkLogController extends Controller
{
    public function index(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();
        $statusOptions = [
            WorkLog::STATUS_PENDING,
            WorkLog::STATUS_APPROVED,
            WorkLog::STATUS_REJECTED,
        ];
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
            ->with(['equipment', 'operator'])
            ->withCount('resubmissions')
            ->when(! $user->canReviewFinance(), fn (Builder $query) => $query->where('user_id', $user->id))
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
            ->when($search !== '', function (Builder $query) use ($search, $user): void {
                $query->where(function (Builder $searchQuery) use ($search, $user): void {
                    $pattern = '%'.$search.'%';
                    $searchQuery
                        ->where('description', 'like', $pattern)
                        ->orWhereHas('equipment', fn (Builder $equipmentQuery) => $equipmentQuery->where(
                            fn (Builder $equipmentColumns) => $equipmentColumns
                                ->where('code', 'like', $pattern)
                                ->orWhere('name', 'like', $pattern),
                        ));

                    if ($user->canReviewFinance()) {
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
            ],
        ]);
    }

    public function create(): View
    {
        return $this->workLogForm(null);
    }

    public function resubmit(Request $request, WorkLog $workLog): View
    {
        /** @var User $user */
        $user = $request->user();
        $this->ensureCanResubmit($workLog, $user);

        return $this->workLogForm($workLog);
    }

    private function workLogForm(?WorkLog $resubmission): View
    {
        return view('work-logs.create', [
            'equipment' => Equipment::query()->where('is_active', true)->orderBy('code')->get(),
            'resubmission' => $resubmission,
            'hasReusableEvidence' => $resubmission?->evidence_path !== null
                && Storage::disk('local')->exists($resubmission->evidence_path),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        return $this->saveWorkLog($request, null);
    }

    public function storeResubmission(Request $request, WorkLog $workLog): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->ensureCanResubmit($workLog, $user);

        return $this->saveWorkLog($request, $workLog);
    }

    private function saveWorkLog(Request $request, ?WorkLog $resubmission): RedirectResponse
    {
        $validated = $request->validate([
            'equipment_id' => ['required', 'integer', Rule::exists('equipment', 'id')->where('is_active', true)],
            'work_date' => ['required', 'date', 'before_or_equal:today'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'different:start_time'],
            'description' => ['required', 'string', 'max:2000'],
            'evidence' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        $hasReusableEvidence = $resubmission?->evidence_path !== null
            && Storage::disk('local')->exists($resubmission->evidence_path);
        $evidencePath = $request->file('evidence')?->store('work-logs', 'local')
            ?? ($hasReusableEvidence ? $resubmission?->evidence_path : null);
        unset($validated['evidence']);

        $attributes = [
            ...$validated,
            'user_id' => $request->user()->id,
            'evidence_path' => $evidencePath,
            'status' => WorkLog::STATUS_PENDING,
            'resubmitted_from_id' => $resubmission?->id,
        ];

        /** @var User $user */
        $user = $request->user();
        DB::transaction(function () use ($resubmission, $user, $attributes): void {
            if ($resubmission !== null) {
                $source = WorkLog::query()->lockForUpdate()->findOrFail($resubmission->id);
                $this->ensureCanResubmit($source, $user);
            }

            $workLog = WorkLog::create($attributes);
            $equipmentCode = Equipment::query()->whereKey($workLog->equipment_id)->value('code');

            if (! is_string($equipmentCode)) {
                abort(404);
            }

            $financeUsers = User::query()
                ->whereIn('role', ['admin', 'finance'])
                ->where('is_active', true)
                ->get();

            Notification::send(
                $financeUsers,
                SubmissionNotification::workLogSubmitted($workLog, $user->name, $equipmentCode),
            );
        });

        return redirect()->route('work-logs.index')->with(
            'success',
            $resubmission === null
                ? 'Aktivitas alat berhasil dikirim.'
                : 'Pengajuan ulang berhasil dikirim. Riwayat penolakan sebelumnya tetap tersimpan.',
        );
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

            $lockedWorkLog->update([
                'status' => $validated['status'],
                'review_note' => $validated['review_note'] ?? null,
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
            ]);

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
        abort_unless($user->canReviewFinance() || $user->id === $workLog->user_id, 404);
        abort_unless(str_starts_with($workLog->evidence_path, 'work-logs/'), 404);

        $disk = Storage::disk('local');
        abort_unless($disk->exists($workLog->evidence_path), 404);

        return response()->file($disk->path($workLog->evidence_path), [
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function ensureCanResubmit(WorkLog $workLog, User $user): void
    {
        abort_unless($user->id === $workLog->user_id, 404);
        abort_if($workLog->status !== WorkLog::STATUS_REJECTED, 409);
        abort_if($workLog->resubmissions()->exists(), 409);
    }
}
