<?php

namespace App\Http\Controllers;

use App\Models\Expense;
use App\Models\Lpj;
use App\Models\User;
use App\Notifications\SubmissionNotification;
use App\Services\AuditTrail;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LpjController extends Controller
{
    public function __construct(private AuditTrail $auditTrail) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless(in_array($user->role, ['finance', 'owner'], true), 403);

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', Rule::in(array_keys(Lpj::types()))],
            'status' => ['nullable', Rule::in(array_keys(Lpj::statuses()))],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
        ]);

        $lpjs = Lpj::query()
            ->with(['creator', 'expenses.category'])
            ->when(isset($filters['type']), fn (Builder $query) => $query->where('lpj_type', $filters['type']))
            ->when(isset($filters['status']), fn (Builder $query) => $query->where('status', $filters['status']))
            ->when(isset($filters['date_from']), fn (Builder $query) => $query->whereDate('period_start', '>=', $filters['date_from']))
            ->when(isset($filters['date_to']), fn (Builder $query) => $query->whereDate('period_end', '<=', $filters['date_to']))
            ->when(filled($filters['q'] ?? null), function (Builder $query) use ($filters): void {
                $search = trim($filters['q']);
                $query->where(function (Builder $searchQuery) use ($search): void {
                    $searchQuery
                        ->where('lpj_number', 'like', '%'.$search.'%')
                        ->orWhereHas('creator', fn (Builder $creatorQuery) => $creatorQuery->where('name', 'like', '%'.$search.'%'));
                });
            })
            ->latest('period_end')
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        $statusCounts = collect(Lpj::statuses())
            ->mapWithKeys(fn (string $label, string $status): array => [$status => Lpj::query()->where('status', $status)->count()])
            ->all();

        return view('lpjs.index', [
            'lpjs' => $lpjs,
            'filters' => $filters,
            'types' => Lpj::types(),
            'statuses' => Lpj::statuses(),
            'statusCounts' => $statusCounts,
            'hasFilters' => collect($filters)->contains(fn (mixed $value): bool => $value !== null && $value !== ''),
        ]);
    }

    public function create(Request $request): View
    {
        abort_unless($request->user()->role === 'finance', 403);

        $validated = $request->validate([
            'lpj_type' => ['nullable', Rule::in([Lpj::TYPE_DAILY, Lpj::TYPE_MONTHLY])],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'month' => ['nullable', 'date_format:Y-m'],
        ]);
        $type = $validated['lpj_type'] ?? Lpj::TYPE_DAILY;
        [$start, $end] = $this->periodRange($type, $validated);
        $preview = $this->expensePreview($start, $end);

        return view('lpjs.create', [
            'type' => $type,
            'date' => $type === Lpj::TYPE_DAILY ? $start->toDateString() : null,
            'month' => $type === Lpj::TYPE_MONTHLY ? $start->format('Y-m') : null,
            'periodStart' => $start,
            'periodEnd' => $end,
            'expenses' => $preview['expenses'],
            'expenseGroups' => $preview['groups'],
            'totalExpense' => $preview['total'],
            'types' => Lpj::types(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()->role === 'finance', 403);

        $validated = $request->validate([
            'lpj_type' => ['required', Rule::in([Lpj::TYPE_DAILY, Lpj::TYPE_MONTHLY])],
            'date' => ['nullable', 'required_if:lpj_type,daily', 'date_format:Y-m-d'],
            'month' => ['nullable', 'required_if:lpj_type,monthly', 'date_format:Y-m'],
        ]);
        [$start, $end] = $this->periodRange($validated['lpj_type'], $validated);
        $lpj = DB::transaction(function () use ($validated, $start, $end, $request): Lpj {
            $preview = $this->expensePreview($start, $end, lockForUpdate: true);

            if ($preview['expenses']->isEmpty()) {
                throw ValidationException::withMessages([
                    'lpj_type' => 'Tidak ada pengeluaran disetujui pada periode ini untuk dibuat menjadi LPJ.',
                ]);
            }

            $existing = Lpj::query()
                ->where('lpj_type', $validated['lpj_type'])
                ->whereDate('period_start', $start->toDateString())
                ->whereDate('period_end', $end->toDateString())
                ->whereIn('status', [
                    Lpj::STATUS_DRAFT,
                    Lpj::STATUS_PENDING,
                    Lpj::STATUS_APPROVED,
                    Lpj::STATUS_CORRECTION_REQUIRED,
                ])
                ->lockForUpdate()
                ->exists();
            if ($existing) {
                throw ValidationException::withMessages([
                    'lpj_type' => 'LPJ untuk periode dan jenis ini sudah ada.',
                ]);
            }

            $lpj = Lpj::query()->create([
                'lpj_number' => 'PENDING',
                'lpj_type' => $validated['lpj_type'],
                'period_start' => $start->toDateString(),
                'period_end' => $end->toDateString(),
                'total_expense' => $preview['total'],
                'status' => Lpj::STATUS_DRAFT,
                'created_by' => $request->user()->id,
            ]);

            $lpj->lpj_number = $this->lpjNumber($lpj);
            $lpj->save();
            $lpj->expenses()->sync(
                $preview['expenses']->mapWithKeys(fn (Expense $expense): array => [
                    $expense->id => ['expense_amount' => (int) $expense->amount],
                ])->all(),
            );

            $this->auditTrail->record(
                $request->user(),
                'lpj.drafted',
                $lpj,
                'Draft LPJ disimpan',
                [
                    'lpj_number' => ['old' => null, 'new' => $lpj->lpj_number],
                    'lpj_type' => ['old' => null, 'new' => $lpj->lpj_type],
                    'period_start' => ['old' => null, 'new' => $lpj->period_start->toDateString()],
                    'period_end' => ['old' => null, 'new' => $lpj->period_end->toDateString()],
                    'expense_count' => ['old' => null, 'new' => $preview['expenses']->count()],
                    'total_expense' => ['old' => null, 'new' => $preview['total']],
                    'status' => ['old' => null, 'new' => Lpj::STATUS_DRAFT],
                ],
            );

            return $lpj;
        });

        return redirect()->route('lpjs.show', $lpj)
            ->with('success', 'Draft LPJ tersimpan. Periksa rincian dan PDF sebelum mengajukan.');
    }

    public function submit(Request $request, Lpj $lpj): RedirectResponse
    {
        abort_unless($request->user()->role === 'finance', 403);

        $lpj = DB::transaction(function () use ($request, $lpj): Lpj {
            $lockedLpj = Lpj::query()->lockForUpdate()->findOrFail($lpj->id);
            if ($lockedLpj->status !== Lpj::STATUS_DRAFT) {
                abort(409, 'Hanya draft LPJ yang dapat diajukan.');
            }

            if (! $lockedLpj->expenses()->exists()) {
                abort(409, 'Draft LPJ tidak memiliki rincian pengeluaran.');
            }

            $lockedLpj->update([
                'status' => Lpj::STATUS_PENDING,
                'submitted_at' => now(),
            ]);

            $this->auditTrail->record(
                $request->user(),
                'lpj.submitted',
                $lockedLpj,
                'LPJ diajukan untuk persetujuan Direktur',
                [
                    'status' => ['old' => Lpj::STATUS_DRAFT, 'new' => Lpj::STATUS_PENDING],
                    'submitted_at' => ['old' => null, 'new' => $lockedLpj->submitted_at->toIso8601String()],
                ],
            );

            return $lockedLpj;
        });

        $ownerUsers = User::query()->where('role', 'owner')->where('is_active', true)->get();
        Notification::send($ownerUsers, SubmissionNotification::lpjSubmitted($lpj));

        return redirect()->route('lpjs.show', $lpj)
            ->with('success', 'LPJ berhasil diajukan dan menunggu persetujuan Direktur.');
    }

    public function show(Request $request, Lpj $lpj): View
    {
        abort_unless(in_array($request->user()->role, ['finance', 'owner'], true), 403);
        $lpj->load(['creator', 'financeReviewer', 'directorReviewer', 'expenses.category', 'expenses.submitter', 'expenses.payer']);

        $groups = $lpj->expenses
            ->groupBy(fn (Expense $expense): string => $expense->category->name)
            ->map(fn ($expenses, string $category): array => [
                'category' => $category,
                'count' => $expenses->count(),
                'total' => (int) $expenses->sum('pivot.expense_amount'),
            ])
            ->values();

        return view('lpjs.show', [
            'lpj' => $lpj,
            'groups' => $groups,
            'types' => Lpj::types(),
            'statuses' => Lpj::statuses(),
        ]);
    }

    public function review(Request $request, Lpj $lpj): RedirectResponse
    {
        abort_unless($request->user()->role === 'owner', 403);
        $validated = $request->validate([
            'status' => ['required', Rule::in([Lpj::STATUS_APPROVED, Lpj::STATUS_REJECTED, Lpj::STATUS_CORRECTION_REQUIRED])],
            'review_note' => [
                'nullable',
                'string',
                'max:1000',
                Rule::requiredIf(in_array($request->input('status'), [Lpj::STATUS_REJECTED, Lpj::STATUS_CORRECTION_REQUIRED], true)),
            ],
        ], [
            'review_note.required' => 'Catatan Direktur wajib diisi saat menolak atau meminta perbaikan LPJ.',
        ]);

        $lpj = DB::transaction(function () use ($request, $lpj, $validated): Lpj {
            $lockedLpj = Lpj::query()->lockForUpdate()->findOrFail($lpj->id);
            if ($lockedLpj->status !== Lpj::STATUS_PENDING) {
                abort(409, 'LPJ ini sudah ditinjau atau tidak menunggu persetujuan Direktur.');
            }

            $lockedLpj->update([
                'status' => $validated['status'],
                'director_reviewer_id' => $request->user()->id,
                'director_reviewed_at' => now(),
                'review_note' => $validated['review_note'] ?? null,
            ]);

            $this->auditTrail->record(
                $request->user(),
                'lpj.reviewed',
                $lockedLpj,
                'LPJ ditinjau Direktur',
                [
                    'status' => ['old' => Lpj::STATUS_PENDING, 'new' => $lockedLpj->status],
                    'review_note' => ['old' => null, 'new' => $lockedLpj->review_note],
                ],
            );

            return $lockedLpj;
        });

        $lpj->creator()->first()?->notify(SubmissionNotification::lpjReviewed($lpj));

        return redirect()->route('lpjs.show', $lpj)
            ->with('success', 'Keputusan LPJ berhasil disimpan.');
    }

    public function resubmit(Request $request, Lpj $lpj): RedirectResponse
    {
        abort_unless($request->user()->role === 'finance', 403);
        $validated = $request->validate([
            'correction_response' => ['required', 'string', 'min:10', 'max:1000'],
        ], [
            'correction_response.required' => 'Tanggapan perbaikan wajib diisi.',
            'correction_response.min' => 'Tanggapan perbaikan harus berisi minimal 10 karakter.',
            'correction_response.max' => 'Tanggapan perbaikan tidak boleh lebih dari 1.000 karakter.',
        ]);

        $lpj = DB::transaction(function () use ($request, $lpj, $validated): Lpj {
            $preview = $this->expensePreview(
                CarbonImmutable::parse($lpj->period_start->toDateString()),
                CarbonImmutable::parse($lpj->period_end->toDateString())->endOfDay(),
                lockForUpdate: true,
            );

            $lockedLpj = Lpj::query()->lockForUpdate()->findOrFail($lpj->id);
            if ($lockedLpj->status !== Lpj::STATUS_CORRECTION_REQUIRED) {
                abort(409, 'LPJ ini tidak sedang menunggu perbaikan.');
            }

            if ($preview['expenses']->isEmpty()) {
                throw ValidationException::withMessages([
                    'lpj_type' => 'Tidak ada pengeluaran disetujui pada periode ini untuk diajukan ulang.',
                ]);
            }

            $oldTotal = $lockedLpj->total_expense;
            $oldExpenseCount = $lockedLpj->expenses()->count();
            $oldReviewNote = $lockedLpj->review_note;
            $oldCorrectionResponse = $lockedLpj->correction_response;
            $lockedLpj->expenses()->sync(
                $preview['expenses']->mapWithKeys(fn (Expense $expense): array => [
                    $expense->id => ['expense_amount' => (int) $expense->amount],
                ])->all(),
            );

            $lockedLpj->update([
                'total_expense' => $preview['total'],
                'status' => Lpj::STATUS_PENDING,
                'submitted_at' => now(),
                'director_reviewer_id' => null,
                'director_reviewed_at' => null,
                'correction_response' => trim($validated['correction_response']),
            ]);

            $this->auditTrail->record(
                $request->user(),
                'lpj.resubmitted',
                $lockedLpj,
                'LPJ diajukan ulang setelah perbaikan',
                [
                    'status' => ['old' => Lpj::STATUS_CORRECTION_REQUIRED, 'new' => Lpj::STATUS_PENDING],
                    'expense_count' => ['old' => $oldExpenseCount, 'new' => $preview['expenses']->count()],
                    'total_expense' => ['old' => $oldTotal, 'new' => $preview['total']],
                    'review_note' => ['old' => $oldReviewNote, 'new' => $lockedLpj->review_note],
                    'correction_response' => [
                        'old' => $oldCorrectionResponse,
                        'new' => $lockedLpj->correction_response,
                    ],
                ],
            );

            return $lockedLpj;
        });

        $ownerUsers = User::query()->where('role', 'owner')->where('is_active', true)->get();
        Notification::send($ownerUsers, SubmissionNotification::lpjSubmitted($lpj));

        return redirect()->route('lpjs.show', $lpj)
            ->with('success', 'LPJ berhasil diajukan ulang dan menunggu pemeriksaan Direktur.');
    }

    public function pdf(Request $request, Lpj $lpj): Response
    {
        abort_unless(in_array($request->user()->role, ['finance', 'owner'], true), 403);
        $lpj->load(['creator', 'directorReviewer', 'expenses.category', 'expenses.submitter', 'expenses.payer']);
        $groups = $lpj->expenses
            ->groupBy(fn (Expense $expense): string => $expense->category->name)
            ->map(fn ($expenses, string $category): array => [
                'category' => $category,
                'count' => $expenses->count(),
                'total' => (int) $expenses->sum('pivot.expense_amount'),
            ])
            ->values();

        return Pdf::loadView('lpjs.pdf', [
            'lpj' => $lpj,
            'groups' => $groups,
        ])
            ->setPaper('a4', 'portrait')
            ->download(str_replace('/', '-', $lpj->lpj_number).'.pdf');
    }

    private function periodRange(string $type, array $validated): array
    {
        if ($type === Lpj::TYPE_DAILY) {
            $date = CarbonImmutable::parse($validated['date'] ?? today()->toDateString())->startOfDay();
            if ($date->greaterThan(today())) {
                throw ValidationException::withMessages([
                    'date' => 'Tanggal LPJ tidak boleh berada di masa depan.',
                ]);
            }

            return [$date, $date->endOfDay()];
        }

        $month = CarbonImmutable::parse(($validated['month'] ?? now()->format('Y-m')).'-01')->startOfMonth();
        if ($month->greaterThan(now()->startOfMonth())) {
            throw ValidationException::withMessages([
                'month' => 'Bulan LPJ tidak boleh berada di masa depan.',
            ]);
        }

        return [$month, $month->endOfMonth()];
    }

    private function expensePreview(CarbonImmutable $start, CarbonImmutable $end, bool $lockForUpdate = false): array
    {
        $expenses = Expense::query()
            ->with(['category', 'submitter', 'payer', 'photoEvidences.lastUploader'])
            ->where('status', Expense::STATUS_APPROVED)
            ->whereDate('expense_date', '>=', $start->toDateString())
            ->whereDate('expense_date', '<=', $end->toDateString())
            ->latest('expense_date')
            ->latest('id')
            ->when($lockForUpdate, fn (Builder $query) => $query->lockForUpdate())
            ->get();

        $groups = $expenses
            ->groupBy(fn (Expense $expense): string => $expense->category->name)
            ->map(fn ($items, string $category): array => [
                'category' => $category,
                'count' => $items->count(),
                'total' => (int) $items->sum('amount'),
                'evidence_count' => $items
                    ->filter(fn (Expense $expense): bool => $expense->evidence_path !== null || $expense->payment_evidence_path !== null)
                    ->count(),
            ])
            ->values();

        return [
            'expenses' => $expenses,
            'groups' => $groups,
            'total' => (int) $expenses->sum('amount'),
        ];
    }

    private function lpjNumber(Lpj $lpj): string
    {
        $month = $lpj->period_start->format('m');
        $year = $lpj->period_start->format('Y');
        $sequence = str_pad((string) $lpj->id, 3, '0', STR_PAD_LEFT);

        if ($lpj->lpj_type === Lpj::TYPE_DAILY) {
            return 'LPJ/NKM/'.$sequence.'/'.$lpj->period_start->format('d').'/'.$month.'/'.$year;
        }

        return 'LPJ/NKM/'.$sequence.'/'.$month.'/'.$year;
    }
}
