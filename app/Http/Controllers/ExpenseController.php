<?php

namespace App\Http\Controllers;

use App\Models\Equipment;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\User;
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

class ExpenseController extends Controller
{
    public function index(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();
        $statusOptions = array_keys($this->statuses());
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in($statusOptions)],
            'category_id' => ['nullable', 'integer', Rule::exists('expense_categories', 'id')],
            'equipment_id' => ['nullable', 'integer', Rule::exists('equipment', 'id')],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
        ]);
        $search = trim($filters['q'] ?? '');
        $status = $filters['status'] ?? null;
        $expenses = Expense::query()
            ->with(['category', 'equipment', 'submitter'])
            ->withCount('resubmissions')
            ->when(! $user->canReviewFinance(), fn (Builder $query) => $query->where('user_id', $user->id))
            ->when($status !== null, fn (Builder $query) => $query->where('status', $status))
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
            ->when($search !== '', function (Builder $query) use ($search, $user): void {
                $query->where(function (Builder $searchQuery) use ($search, $user): void {
                    $pattern = '%'.$search.'%';
                    $searchQuery
                        ->where('description', 'like', $pattern)
                        ->orWhereHas('category', fn (Builder $categoryQuery) => $categoryQuery->where('name', 'like', $pattern))
                        ->orWhereHas('equipment', fn (Builder $equipmentQuery) => $equipmentQuery->where(
                            fn (Builder $equipmentColumns) => $equipmentColumns
                                ->where('code', 'like', $pattern)
                                ->orWhere('name', 'like', $pattern),
                        ));

                    if ($user->canReviewFinance()) {
                        $searchQuery->orWhereHas('submitter', fn (Builder $submitterQuery) => $submitterQuery->where('name', 'like', $pattern));
                    }
                });
            })
            ->latest('expense_date')
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return view('expenses.index', [
            'expenses' => $expenses,
            'canReview' => $user->canReviewFinance(),
            'statuses' => $this->statuses(),
            'categories' => ExpenseCategory::query()->orderBy('name')->get(),
            'equipmentOptions' => Equipment::query()->orderBy('code')->get(),
            'filters' => $filters,
            'hasFilters' => collect($filters)->contains(fn (mixed $value): bool => $value !== null && $value !== ''),
        ]);
    }

    public function create(): View
    {
        return $this->expenseForm(null);
    }

    public function resubmit(Request $request, Expense $expense): View
    {
        /** @var User $user */
        $user = $request->user();
        $this->ensureCanResubmit($expense, $user);

        return $this->expenseForm($expense);
    }

    private function expenseForm(?Expense $resubmission): View
    {
        return view('expenses.create', [
            'categories' => ExpenseCategory::query()->where('is_active', true)->orderBy('name')->get(),
            'equipment' => Equipment::query()->where('is_active', true)->orderBy('code')->get(),
            'resubmission' => $resubmission,
            'hasReusableEvidence' => $resubmission?->evidence_path !== null
                && Storage::disk('local')->exists($resubmission->evidence_path),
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

    private function saveExpense(Request $request, ?Expense $resubmission): RedirectResponse
    {
        $hasReusableEvidence = $resubmission?->evidence_path !== null
            && Storage::disk('local')->exists($resubmission->evidence_path);
        $validated = $request->validate([
            'expense_category_id' => ['required', 'integer', Rule::exists('expense_categories', 'id')->where('is_active', true)],
            'equipment_id' => ['nullable', 'integer', Rule::exists('equipment', 'id')->where('is_active', true)],
            'amount' => ['required', 'integer', 'min:1', 'max:999999999999'],
            'expense_date' => ['required', 'date', 'before_or_equal:today'],
            'description' => ['required', 'string', 'max:2000'],
            'evidence' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'evidence_missing_reason' => [
                Rule::requiredIf(! $hasReusableEvidence && ! $request->hasFile('evidence')),
                'nullable',
                'string',
                'max:500',
            ],
        ]);

        $evidencePath = $request->file('evidence')?->store('expenses', 'local')
            ?? ($hasReusableEvidence ? $resubmission?->evidence_path : null);

        unset($validated['evidence']);
        if ($evidencePath !== null) {
            unset($validated['evidence_missing_reason']);
        }

        $attributes = [
            ...$validated,
            'user_id' => $request->user()->id,
            'evidence_path' => $evidencePath,
            'status' => Expense::STATUS_PENDING,
            'resubmitted_from_id' => $resubmission?->id,
        ];

        /** @var User $user */
        $user = $request->user();
        DB::transaction(function () use ($resubmission, $user, $attributes): void {
            if ($resubmission !== null) {
                $source = Expense::query()->lockForUpdate()->findOrFail($resubmission->id);
                $this->ensureCanResubmit($source, $user);
            }

            $expense = Expense::create($attributes);
            $financeUsers = User::query()
                ->whereIn('role', ['admin', 'finance'])
                ->where('is_active', true)
                ->get();

            Notification::send(
                $financeUsers,
                SubmissionNotification::expenseSubmitted($expense, $user->name),
            );
        });

        return redirect()->route('expenses.index')->with(
            'success',
            $resubmission === null
                ? 'Pengeluaran dikirim untuk ditinjau.'
                : 'Pengajuan ulang berhasil dikirim. Riwayat penolakan sebelumnya tetap tersimpan.',
        );
    }

    public function review(Request $request, Expense $expense): RedirectResponse
    {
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

            $lockedExpense->update([
                'status' => $validated['status'],
                'review_note' => $validated['review_note'] ?? null,
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
            ]);

            $lockedExpense->submitter()->firstOrFail()->notify(
                SubmissionNotification::expenseReviewed($lockedExpense),
            );
        });

        return redirect()->route('expenses.index')->with('success', 'Status pengeluaran berhasil diperbarui.');
    }

    public function evidence(Request $request, Expense $expense): BinaryFileResponse
    {
        abort_if($expense->evidence_path === null, 404);
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->canReviewFinance() || $user->id === $expense->user_id, 404);
        abort_unless(str_starts_with($expense->evidence_path, 'expenses/'), 404);

        $disk = Storage::disk('local');
        abort_unless($disk->exists($expense->evidence_path), 404);

        return response()->file($disk->path($expense->evidence_path), [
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
    }
}
