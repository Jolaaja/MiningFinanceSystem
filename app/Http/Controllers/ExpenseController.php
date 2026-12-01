<?php

namespace App\Http\Controllers;

use App\Models\Equipment;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
            'status' => ['nullable', Rule::in($statusOptions)],
        ]);
        $status = $filters['status'] ?? null;
        $expenses = Expense::query()
            ->with(['category', 'equipment', 'submitter'])
            ->when(! $user->canReviewFinance(), fn (Builder $query) => $query->where('user_id', $user->id))
            ->when($status !== null, fn (Builder $query) => $query->where('status', $status))
            ->latest('expense_date')
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return view('expenses.index', [
            'expenses' => $expenses,
            'canReview' => $user->canReviewFinance(),
            'statuses' => $this->statuses(),
        ]);
    }

    public function create(): View
    {
        return view('expenses.create', [
            'categories' => ExpenseCategory::query()->where('is_active', true)->orderBy('name')->get(),
            'equipment' => Equipment::query()->where('is_active', true)->orderBy('code')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'expense_category_id' => ['required', 'integer', Rule::exists('expense_categories', 'id')->where('is_active', true)],
            'equipment_id' => ['nullable', 'integer', Rule::exists('equipment', 'id')->where('is_active', true)],
            'amount' => ['required', 'integer', 'min:1', 'max:999999999999'],
            'expense_date' => ['required', 'date', 'before_or_equal:today'],
            'description' => ['required', 'string', 'max:2000'],
            'evidence' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'evidence_missing_reason' => [
                'required_without:evidence',
                'nullable',
                'string',
                'max:500',
                Rule::prohibitedIf($request->hasFile('evidence')),
            ],
        ]);

        $evidencePath = $request->file('evidence')?->store('expenses', 'local');
        unset($validated['evidence']);

        Expense::create([
            ...$validated,
            'user_id' => $request->user()->id,
            'evidence_path' => $evidencePath,
            'status' => Expense::STATUS_PENDING,
        ]);

        return redirect()->route('expenses.index')->with('success', 'Pengeluaran dikirim untuk ditinjau.');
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
}
