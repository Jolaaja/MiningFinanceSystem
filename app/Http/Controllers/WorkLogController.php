<?php

namespace App\Http\Controllers;

use App\Models\Equipment;
use App\Models\User;
use App\Models\WorkLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
            'status' => ['nullable', Rule::in($statusOptions)],
        ]);
        $status = $filters['status'] ?? null;
        $workLogs = WorkLog::query()
            ->with(['equipment', 'operator'])
            ->when(! $user->canReviewFinance(), fn (Builder $query) => $query->where('user_id', $user->id))
            ->when($status !== null, fn (Builder $query) => $query->where('status', $status))
            ->latest('work_date')
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return view('work-logs.index', [
            'workLogs' => $workLogs,
            'canReview' => $user->canReviewFinance(),
            'statuses' => [
                WorkLog::STATUS_PENDING => 'Menunggu',
                WorkLog::STATUS_APPROVED => 'Disetujui',
                WorkLog::STATUS_REJECTED => 'Ditolak',
            ],
        ]);
    }

    public function create(): View
    {
        return view('work-logs.create', [
            'equipment' => Equipment::query()->where('is_active', true)->orderBy('code')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'equipment_id' => ['required', 'integer', Rule::exists('equipment', 'id')->where('is_active', true)],
            'work_date' => ['required', 'date', 'before_or_equal:today'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
            'description' => ['required', 'string', 'max:2000'],
            'evidence' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        $evidencePath = $request->file('evidence')?->store('work-logs', 'local');
        unset($validated['evidence']);

        WorkLog::create([
            ...$validated,
            'user_id' => $request->user()->id,
            'evidence_path' => $evidencePath,
            'status' => WorkLog::STATUS_PENDING,
        ]);

        return redirect()->route('work-logs.index')->with('success', 'Aktivitas alat berhasil dikirim.');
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
}
