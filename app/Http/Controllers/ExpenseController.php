<?php

namespace App\Http\Controllers;

use App\Models\Equipment;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\User;
use App\Notifications\SubmissionNotification;
use App\Services\AuditTrail;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ExpenseController extends Controller
{
    public function __construct(private AuditTrail $auditTrail) {}

    public function index(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();
        $canViewAll = $user->canViewAllExpenses();
        $expenseTypes = [
            Expense::TYPE_MINE_OPERATIONAL => 'Operasional Tambang',
            Expense::TYPE_DIRECTOR_OPERATIONAL => 'Operasional Direktur',
        ];
        $statusOptions = array_keys($this->statuses());
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in($statusOptions)],
            'expense_type' => ['nullable', Rule::in(array_keys($expenseTypes))],
            'category_id' => ['nullable', 'integer', Rule::exists('expense_categories', 'id')],
            'equipment_id' => ['nullable', 'integer', Rule::exists('equipment', 'id')],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'shortcut' => ['nullable', Rule::in(['pending', 'approved', 'rejected', 'unpaid', 'paid'])],
        ]);
        $search = trim($filters['q'] ?? '');
        $status = $filters['status'] ?? null;
        $shortcut = $filters['shortcut'] ?? null;
        $expenses = Expense::query()
            ->with(['category', 'equipment', 'submitter', 'payer', 'photoEvidences.lastUploader'])
            ->withCount('resubmissions')
            ->when(! $canViewAll, fn (Builder $query) => $query->where('user_id', $user->id))
            ->when(
                $user->role === 'operator',
                fn (Builder $query) => $query->where('expense_type', Expense::TYPE_MINE_OPERATIONAL),
            )
            ->when(
                $user->canReviewFinance() && ($filters['expense_type'] ?? null) !== null,
                fn (Builder $query) => $query->where('expense_type', $filters['expense_type']),
            )
            ->when($status !== null, fn (Builder $query) => $query->where('status', $status))
            ->when(
                $shortcut === 'pending',
                fn (Builder $query) => $query->where('status', Expense::STATUS_PENDING),
            )
            ->when(
                $shortcut === 'approved',
                fn (Builder $query) => $query->where('status', Expense::STATUS_APPROVED),
            )
            ->when(
                $shortcut === 'rejected',
                fn (Builder $query) => $query->where('status', Expense::STATUS_REJECTED),
            )
            ->when(
                $shortcut === 'unpaid',
                fn (Builder $query) => $query
                    ->where('status', Expense::STATUS_APPROVED)
                    ->whereNull('paid_date'),
            )
            ->when(
                $shortcut === 'paid',
                fn (Builder $query) => $query
                    ->where('status', Expense::STATUS_APPROVED)
                    ->whereNotNull('paid_date'),
            )
            ->when(
                ($filters['category_id'] ?? null) !== null,
                fn (Builder $query) => $query->where('expense_category_id', $filters['category_id']),
            )
            ->when(
                ($filters['equipment_id'] ?? null) !== null,
                fn (Builder $query) => $query->where('equipment_id', $filters['equipment_id']),
            )
            ->when(
                ($filters['date_from'] ?? null) !== null,
                fn (Builder $query) => $query->where('expense_date', '>=', $filters['date_from']),
            )
            ->when(
                ($filters['date_to'] ?? null) !== null,
                fn (Builder $query) => $query->where('expense_date', '<=', $filters['date_to']),
            )
            ->when($search !== '', function (Builder $query) use ($search, $canViewAll): void {
                $query->where(function (Builder $searchQuery) use ($search, $canViewAll): void {
                    $pattern = '%'.$search.'%';
                    $searchQuery
                        ->where('description', 'like', $pattern)
                        ->orWhereHas('category', fn (Builder $categoryQuery) => $categoryQuery->where('name', 'like', $pattern))
                        ->orWhereHas('equipment', fn (Builder $equipmentQuery) => $equipmentQuery->where(
                            fn (Builder $equipmentColumns) => $equipmentColumns
                                ->where('code', 'like', $pattern)
                                ->orWhere('name', 'like', $pattern),
                        ));

                    if ($canViewAll) {
                        $searchQuery->orWhereHas('submitter', fn (Builder $submitterQuery) => $submitterQuery->where('name', 'like', $pattern));
                    }
                });
            })
            ->latest('expense_date')
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        $visibleExpenseQuery = Expense::query()
            ->when(! $canViewAll, fn (Builder $query) => $query->where('user_id', $user->id))
            ->when(
                $user->role === 'operator',
                fn (Builder $query) => $query->where('expense_type', Expense::TYPE_MINE_OPERATIONAL),
            );

        $expenseSummary = [
            'approved_paid' => (clone $visibleExpenseQuery)
                ->where('status', Expense::STATUS_APPROVED)
                ->whereNotNull('paid_date')
                ->sum('amount'),
            'pending' => (clone $visibleExpenseQuery)
                ->where('status', Expense::STATUS_PENDING)
                ->count(),
        ];

        return view('expenses.index', [
            'expenses' => $expenses,
            'canReview' => $user->canApproveExpenses(),
            'canPay' => $user->role === 'finance',
            'expenseSummary' => $expenseSummary,
            'expenseTypes' => $expenseTypes,
            'directorOperationalCount' => $user->canReviewFinance()
                ? Expense::query()->where('expense_type', Expense::TYPE_DIRECTOR_OPERATIONAL)->count()
                : null,
            'statuses' => $this->statuses(),
            'categories' => ExpenseCategory::query()->orderBy('name')->get(),
            'equipmentOptions' => Equipment::query()->orderBy('code')->get(),
            'filters' => $filters,
            'hasFilters' => collect($filters)->contains(fn (mixed $value): bool => $value !== null && $value !== ''),
            'shortcutCounts' => [
                'all' => (clone $visibleExpenseQuery)->count(),
                'pending' => (clone $visibleExpenseQuery)->where('status', Expense::STATUS_PENDING)->count(),
                'approved' => (clone $visibleExpenseQuery)->where('status', Expense::STATUS_APPROVED)->count(),
                'rejected' => (clone $visibleExpenseQuery)->where('status', Expense::STATUS_REJECTED)->count(),
                'unpaid' => (clone $visibleExpenseQuery)
                    ->where('status', Expense::STATUS_APPROVED)
                    ->whereNull('paid_date')
                    ->count(),
                'paid' => (clone $visibleExpenseQuery)
                    ->where('status', Expense::STATUS_APPROVED)
                    ->whereNotNull('paid_date')
                    ->count(),
            ],
        ]);
    }

    public function create(Request $request): View
    {
        return $this->expenseForm($request, null);
    }

    public function show(Request $request, Expense $expense): View
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->canViewAllExpenses() || $expense->user_id === $user->id, 404);
        $expense->load(['category', 'equipment', 'submitter', 'reviewer', 'payer', 'photoEvidences.lastUploader']);

        return view('expenses.show', [
            'expense' => $expense,
            'canReview' => $user->canApproveExpenses(),
            'canPay' => $user->role === 'finance',
            'statuses' => $this->statuses(),
        ]);
    }

    public function history(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(array_keys($this->statuses()))],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
        ]);
        $search = trim($filters['q'] ?? '');
        $historyQuery = Expense::query()
            ->with(['category', 'equipment', 'submitter', 'reviewer', 'payer'])
            ->when(! $user->canViewAllExpenses(), fn (Builder $query) => $query->where('user_id', $user->id))
            ->when(
                $user->role === 'operator',
                fn (Builder $query) => $query->where('expense_type', Expense::TYPE_MINE_OPERATIONAL),
            )
            ->when(isset($filters['status']), fn (Builder $query) => $query->where('status', $filters['status']))
            ->when(isset($filters['date_from']), fn (Builder $query) => $query->whereDate('expense_date', '>=', $filters['date_from']))
            ->when(isset($filters['date_to']), fn (Builder $query) => $query->whereDate('expense_date', '<=', $filters['date_to']))
            ->when($search !== '', function (Builder $query) use ($search): void {
                $pattern = '%'.$search.'%';
                $query->where(function (Builder $searchQuery) use ($pattern): void {
                    $searchQuery
                        ->where('description', 'like', $pattern)
                        ->orWhereHas('category', fn (Builder $categoryQuery) => $categoryQuery->where('name', 'like', $pattern))
                        ->orWhereHas('submitter', fn (Builder $submitterQuery) => $submitterQuery->where('name', 'like', $pattern));
                });
            });
        $expenses = (clone $historyQuery)
            ->latest('expense_date')
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        $paidExpenses = (clone $historyQuery)
            ->where('status', Expense::STATUS_APPROVED)
            ->whereNotNull('paid_date');

        return view('expenses.history', [
            'expenses' => $expenses,
            'filters' => $filters,
            'statuses' => $this->statuses(),
            'historySummary' => [
                'paid_total' => (clone $paidExpenses)->sum('amount'),
                'paid_count' => (clone $paidExpenses)->count(),
            ],
            'hasFilters' => collect($filters)->contains(fn (mixed $value): bool => $value !== null && $value !== ''),
        ]);
    }

    public function edit(Request $request, Expense $expense): View
    {
        /** @var User $user */
        $user = $request->user();
        $this->ensureCanEditPending($expense, $user);

        return $this->expenseForm($request, null, $expense);
    }

    public function resubmit(Request $request, Expense $expense): View
    {
        /** @var User $user */
        $user = $request->user();
        $this->ensureCanResubmit($expense, $user);

        return $this->expenseForm($request, $expense);
    }

    private function expenseForm(Request $request, ?Expense $resubmission, ?Expense $editing = null): View
    {
        $formRecord = $editing ?? $resubmission;
        $formRecord?->loadMissing('photoEvidences.lastUploader');

        return view('expenses.create', [
            'categories' => ExpenseCategory::query()
                ->where('is_active', true)
                ->when($editing !== null, fn (Builder $query) => $query->orWhereKey($editing->expense_category_id))
                ->orderBy('name')
                ->get(),
            'equipment' => Equipment::query()
                ->where('is_active', true)
                ->when($editing !== null && $editing->equipment_id !== null, fn (Builder $query) => $query->orWhereKey($editing->equipment_id))
                ->orderBy('code')
                ->get(),
            'resubmission' => $resubmission,
            'editing' => $editing,
            'formRecord' => $formRecord,
            'isFieldManager' => $request->user()->role === 'operator',
            'isDirector' => $request->user()->role === 'owner',
            'hasReusableEvidence' => $formRecord?->evidence_path !== null
                && Storage::disk('local')->exists($formRecord->evidence_path),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        return $this->saveExpense($request, null);
    }

    public function storeResubmission(Request $request, Expense $expense): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->ensureCanResubmit($expense, $user);

        return $this->saveExpense($request, $expense);
    }

    public function updatePending(Request $request, Expense $expense): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->ensureCanEditPending($expense, $user);

        return $this->saveExpense($request, null, $expense);
    }

    private function saveExpense(Request $request, ?Expense $resubmission, ?Expense $editing = null): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $isFieldManager = $user->role === 'operator';
        $validated = $request->validate([
            'expense_category_id' => [
                'required',
                'integer',
                Rule::exists('expense_categories', 'id')->where(function ($query) use ($editing): void {
                    $query->where('is_active', true);

                    if ($editing !== null) {
                        $query->orWhere('id', $editing->expense_category_id);
                    }
                }),
            ],
            'equipment_id' => [
                'nullable',
                'integer',
                Rule::exists('equipment', 'id')->where(function ($query) use ($editing): void {
                    $query->where('is_active', true);

                    if ($editing !== null && $editing->equipment_id !== null) {
                        $query->orWhere('id', $editing->equipment_id);
                    }
                }),
            ],
            'planned_payment_method' => [
                'required',
                Rule::in([Expense::PAYMENT_METHOD_TRANSFER, Expense::PAYMENT_METHOD_CASH]),
            ],
            'amount' => ['required', 'integer', 'min:1', 'max:999999999999'],
            'expense_date' => $isFieldManager
                ? ['prohibited']
                : ['required', 'date', 'before_or_equal:today'],
            'expense_type' => ['prohibited'],
            'description' => ['required', 'string', 'max:2000'],
            'evidence' => [
                Rule::requiredIf($editing === null || $editing->evidence_path === null),
                'nullable',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:5120',
            ],
            'evidence_missing_reason' => ['prohibited'],
        ], [
            'evidence.required' => 'Foto bukti wajib diunggah untuk setiap pengajuan.',
        ]);

        unset($validated['evidence']);
        $validated['expense_date'] = $isFieldManager
            ? today()->toDateString()
            : $validated['expense_date'];

        $attributes = [
            ...$validated,
            'user_id' => $request->user()->id,
            'expense_type' => $user->role === 'owner'
                ? Expense::TYPE_DIRECTOR_OPERATIONAL
                : Expense::TYPE_MINE_OPERATIONAL,
            'status' => Expense::STATUS_PENDING,
            'resubmitted_from_id' => $resubmission?->id,
        ];

        $storedEvidencePath = null;

        try {
            DB::transaction(function () use ($resubmission, $editing, $request, $user, $attributes, &$storedEvidencePath): void {
                $evidenceSource = null;
                $this->ensureCurrentDayForFieldManager($user, $attributes['expense_date']);

                if ($resubmission !== null) {
                    $source = Expense::query()->lockForUpdate()->findOrFail($resubmission->id);
                    $this->ensureCanResubmit($source, $user);
                    $evidenceSource = $source;
                }

                if ($editing !== null) {
                    $expense = Expense::query()->lockForUpdate()->findOrFail($editing->id);
                    $this->ensureCanEditPending($expense, $user);
                    $evidenceSource = $expense;
                    $previousValues = [
                        'expense_category_id' => $expense->expense_category_id,
                        'equipment_id' => $expense->equipment_id,
                        'amount' => $expense->amount,
                        'planned_payment_method' => $expense->planned_payment_method,
                        'expense_date' => $expense->expense_date->toDateString(),
                        'description' => $expense->description,
                        'evidence_path' => $expense->evidence_path,
                        'evidence_missing_reason' => $expense->evidence_missing_reason,
                    ];
                    $attributes['evidence_path'] = $this->storeEvidence(
                        $request,
                        $evidenceSource?->evidence_path,
                        $storedEvidencePath,
                    );
                    if ($attributes['evidence_path'] !== null) {
                        unset($attributes['evidence_missing_reason']);
                    }

                    $expense->update($attributes);
                    $this->auditTrail->record(
                        $user,
                        'expense.updated',
                        $expense,
                        'Pengajuan pengeluaran diperbarui',
                        [
                            'expense_category_id' => ['old' => $previousValues['expense_category_id'], 'new' => $expense->expense_category_id],
                            'equipment_id' => ['old' => $previousValues['equipment_id'], 'new' => $expense->equipment_id],
                            'amount' => ['old' => $previousValues['amount'], 'new' => $expense->amount],
                            'planned_payment_method' => [
                                'old' => $previousValues['planned_payment_method'],
                                'new' => $expense->planned_payment_method,
                            ],
                            'expense_date' => ['old' => $previousValues['expense_date'], 'new' => $expense->expense_date->toDateString()],
                            'description' => ['old' => $previousValues['description'], 'new' => $expense->description],
                            'evidence_replaced' => $previousValues['evidence_path'] !== $expense->evidence_path,
                            'evidence_missing_reason' => [
                                'old' => $previousValues['evidence_missing_reason'],
                                'new' => $expense->evidence_missing_reason,
                            ],
                        ],
                    );
                    $financeUsers = User::query()
                        ->where('role', 'finance')
                        ->where('is_active', true)
                        ->get();

                    Notification::send(
                        $financeUsers,
                        SubmissionNotification::expenseUpdated($expense, $user->name),
                    );

                    return;
                }

                $attributes['evidence_path'] = $this->storeEvidence(
                    $request,
                    $evidenceSource?->evidence_path,
                    $storedEvidencePath,
                );
                if ($attributes['evidence_path'] !== null) {
                    unset($attributes['evidence_missing_reason']);
                }

                $expense = Expense::create($attributes);
                $this->auditTrail->record(
                    $user,
                    $resubmission === null ? 'expense.submitted' : 'expense.resubmitted',
                    $expense,
                    $resubmission === null ? 'Pengeluaran diajukan' : 'Pengajuan ulang pengeluaran dikirim',
                    [
                        'status' => ['old' => null, 'new' => $expense->status],
                        'amount' => ['old' => null, 'new' => $expense->amount],
                        'planned_payment_method' => ['old' => null, 'new' => $expense->planned_payment_method],
                        'expense_date' => ['old' => null, 'new' => $expense->expense_date->toDateString()],
                    ],
                );
                $financeUsers = User::query()
                    ->where('role', 'finance')
                    ->where('is_active', true)
                    ->get();

                Notification::send(
                    $financeUsers,
                    SubmissionNotification::expenseSubmitted($expense, $user->name),
                );
            });
        } catch (\Throwable $exception) {
            if (
                $storedEvidencePath !== null
                && ! Storage::disk('local')->delete($storedEvidencePath)
            ) {
                report(new RuntimeException('Bukti pengeluaran gagal dibersihkan setelah transaksi dibatalkan.'));
            }

            throw $exception;
        }

        return redirect()->route('expenses.index')->with(
            'success',
            $editing !== null
                ? 'Perubahan pengajuan berhasil disimpan dan dikirim kembali untuk ditinjau.'
                : ($resubmission === null
                ? 'Pengeluaran dikirim untuk ditinjau.'
                : 'Pengajuan ulang berhasil dikirim. Riwayat penolakan sebelumnya tetap tersimpan.'),
        );
    }

    private function storeEvidence(Request $request, ?string $existingPath, ?string &$storedPath): ?string
    {
        if ($request->hasFile('evidence')) {
            $path = $request->file('evidence')->store('expenses', 'local');

            if (! is_string($path)) {
                throw new RuntimeException('Bukti pengeluaran gagal disimpan.');
            }

            $storedPath = $path;

            return $path;
        }

        return $existingPath !== null && Storage::disk('local')->exists($existingPath)
            ? $existingPath
            : null;
    }

    public function review(Request $request, Expense $expense): RedirectResponse
    {
        abort_unless($request->user()->canApproveExpenses(), 403);
        $validated = $request->validate([
            'status' => ['required', Rule::in([Expense::STATUS_APPROVED, Expense::STATUS_REJECTED])],
            'review_note' => [
                'nullable',
                'string',
                'max:1000',
                Rule::requiredIf($request->input('status') === Expense::STATUS_REJECTED),
            ],
        ]);

        DB::transaction(function () use ($expense, $validated, $request): void {
            $lockedExpense = Expense::query()->lockForUpdate()->findOrFail($expense->id);

            if ($lockedExpense->status !== Expense::STATUS_PENDING) {
                abort(409, 'Pengajuan ini sudah pernah ditinjau.');
            }

            $previousStatus = $lockedExpense->status;
            $lockedExpense->update([
                'status' => $validated['status'],
                'review_note' => $validated['review_note'] ?? null,
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
            ]);

            $this->auditTrail->record(
                $request->user(),
                'expense.reviewed',
                $lockedExpense,
                $validated['status'] === Expense::STATUS_APPROVED
                    ? 'Pengeluaran disetujui'
                    : 'Pengeluaran ditolak',
                [
                    'status' => ['old' => $previousStatus, 'new' => $lockedExpense->status],
                    'review_note' => ['old' => null, 'new' => $lockedExpense->review_note],
                ],
            );

            $lockedExpense->submitter()->firstOrFail()->notify(
                SubmissionNotification::expenseReviewed($lockedExpense),
            );
        });

        return redirect()->route('expenses.index')->with('success', 'Status pengeluaran berhasil diperbarui.');
    }

    public function markPaid(Request $request, Expense $expense): RedirectResponse
    {
        $validated = $request->validate([
            'paid_date' => ['required', 'date', 'before_or_equal:today'],
            'payment_method' => ['required', Rule::in([Expense::PAYMENT_METHOD_TRANSFER, Expense::PAYMENT_METHOD_CASH])],
            'payment_reference' => ['nullable', 'string', 'max:255'],
            'payment_evidence' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ], [
            'payment_evidence.required' => 'Foto bukti pembayaran wajib diunggah.',
        ]);

        $storedEvidencePath = null;

        try {
            DB::transaction(function () use ($expense, $validated, $request, &$storedEvidencePath): void {
                $lockedExpense = Expense::query()->lockForUpdate()->findOrFail($expense->id);

                if ($lockedExpense->status !== Expense::STATUS_APPROVED) {
                    abort(409, 'Pembayaran hanya dapat dicatat untuk pengeluaran yang sudah disetujui.');
                }

                if ($lockedExpense->paid_date !== null) {
                    abort(409, 'Pembayaran pengeluaran ini sudah pernah dicatat.');
                }

                $storedPath = $request->file('payment_evidence')->store(
                    'expenses/'.$lockedExpense->id.'/payment',
                    'local',
                );
                if (! is_string($storedPath)) {
                    throw new RuntimeException('Bukti pembayaran pengeluaran gagal disimpan.');
                }
                $storedEvidencePath = $storedPath;

                $lockedExpense->update([
                    'paid_date' => $validated['paid_date'],
                    'payment_method' => $validated['payment_method'],
                    'payment_reference' => filled($validated['payment_reference'] ?? null)
                        ? trim($validated['payment_reference'])
                        : null,
                    'payment_evidence_path' => $storedEvidencePath,
                    'paid_by' => $request->user()->id,
                ]);

                $this->auditTrail->record(
                    $request->user(),
                    'expense.paid',
                    $lockedExpense,
                    'Pembayaran pengeluaran dicatat',
                    [
                        'payment_status' => ['old' => 'unpaid', 'new' => 'paid'],
                        'paid_date' => ['old' => null, 'new' => $lockedExpense->paid_date->toDateString()],
                        'payment_method' => ['old' => null, 'new' => $lockedExpense->payment_method],
                        'payment_reference' => ['old' => null, 'new' => $lockedExpense->payment_reference],
                        'payment_evidence_attached' => ['old' => false, 'new' => true],
                    ],
                );
            });
        } catch (\Throwable $exception) {
            if (
                $storedEvidencePath !== null
                && ! Storage::disk('local')->delete($storedEvidencePath)
            ) {
                report(new RuntimeException('Bukti pembayaran pengeluaran gagal dibersihkan setelah transaksi dibatalkan.'));
            }

            throw $exception;
        }

        return redirect()->route('expenses.index')->with('success', 'Pembayaran berhasil dicatat.');
    }

    public function evidence(Request $request, Expense $expense): BinaryFileResponse
    {
        abort_if($expense->evidence_path === null, 404);
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->canViewAllExpenses() || $user->id === $expense->user_id, 404);
        abort_unless(str_starts_with($expense->evidence_path, 'expenses/'), 404);

        $disk = Storage::disk('local');
        abort_unless($disk->exists($expense->evidence_path), 404);

        return response()->file($disk->path($expense->evidence_path), [
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function paymentEvidence(Request $request, Expense $expense): BinaryFileResponse
    {
        $evidencePath = $expense->payment_evidence_path;
        abort_if($evidencePath === null, 404);
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->canViewAllExpenses() || $user->id === $expense->user_id, 404);
        abort_unless(str_starts_with($evidencePath, 'expenses/'.$expense->id.'/payment/'), 404);

        $disk = Storage::disk('local');
        abort_unless($disk->exists($evidencePath), 404);

        return response()->file($disk->path($evidencePath), [
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function statuses(): array
    {
        return [
            Expense::STATUS_PENDING => 'Menunggu',
            Expense::STATUS_APPROVED => 'Disetujui',
            Expense::STATUS_REJECTED => 'Ditolak',
        ];
    }

    private function ensureCanResubmit(Expense $expense, User $user): void
    {
        abort_unless($user->id === $expense->user_id, 404);
        abort_if($expense->status !== Expense::STATUS_REJECTED, 409);
        abort_if($expense->resubmissions()->exists(), 409);
        abort_if(
            $user->role === 'operator' && $expense->expense_date->toDateString() !== today()->toDateString(),
            409,
            'Pengajuan hanya dapat diperbarui pada tanggal pencatatan.',
        );
    }

    private function ensureCanEditPending(Expense $expense, User $user): void
    {
        abort_unless($user->id === $expense->user_id, 404);
        abort_if($expense->status !== Expense::STATUS_PENDING, 409);
        abort_if(
            $user->role === 'operator' && $expense->expense_date->toDateString() !== today()->toDateString(),
            409,
            'Pengajuan hanya dapat diperbarui pada tanggal pencatatan.',
        );
    }

    private function ensureCurrentDayForFieldManager(User $user, string $expenseDate): void
    {
        abort_if(
            $user->role === 'operator' && $expenseDate !== today()->toDateString(),
            409,
            'Pengeluaran hanya dapat dicatat pada tanggal hari ini.',
        );
    }
}
