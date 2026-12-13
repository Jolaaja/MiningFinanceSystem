<?php

namespace App\Http\Controllers;

use App\Models\ExpenseCategory;
use App\Models\MonthlyBudget;
use App\Services\AuditTrail;
use App\Services\BudgetMonitor;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class BudgetController extends Controller
{
    public function __construct(
        private AuditTrail $auditTrail,
        private BudgetMonitor $budgetMonitor,
    ) {}

    public function index(Request $request): View
    {
        $validated = $request->validate([
            'month' => ['nullable', 'date_format:Y-m'],
        ]);
        $month = $validated['month'] ?? now()->format('Y-m');
        $budgetStatuses = $this->budgetMonitor->forMonth(CarbonImmutable::parse($month.'-01'));
        $statusFilter = $request->validate([
            'status' => ['nullable', Rule::in(['all', 'on_track', 'warning', 'limit_reached', 'exceeded'])],
        ])['status'] ?? 'all';
        $filteredStatuses = $statusFilter === 'all'
            ? $budgetStatuses
            : $budgetStatuses->filter(fn (array $status): bool => $status['status'] === $statusFilter);

        return view('budgets.index', [
            'month' => $month,
            'budgetStatuses' => $filteredStatuses,
            'allBudgetStatuses' => $budgetStatuses,
            'statusFilter' => $statusFilter,
            'categories' => ExpenseCategory::query()->where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'expense_category_id' => [
                'required',
                'integer',
                Rule::exists('expense_categories', 'id')->where('is_active', true),
            ],
            'budget_month' => ['required', 'date_format:Y-m'],
            'amount' => ['required', 'integer', 'min:1', 'max:999999999999'],
        ]);
        $budgetMonth = CarbonImmutable::parse($validated['budget_month'].'-01')->toDateString();

        DB::transaction(function () use ($validated, $budgetMonth, $request): void {
            $category = ExpenseCategory::query()
                ->lockForUpdate()
                ->findOrFail($validated['expense_category_id']);

            if (! $category->is_active) {
                abort(409, 'Anggaran hanya dapat dibuat untuk kategori aktif.');
            }

            $budget = MonthlyBudget::query()
                ->where('expense_category_id', $validated['expense_category_id'])
                ->whereDate('budget_month', $budgetMonth)
                ->lockForUpdate()
                ->first();
            $previousAmount = $budget?->amount;
            $previousCategoryId = $budget?->expense_category_id;
            $previousMonth = $budget?->budget_month?->format('Y-m');

            if ($budget === null) {
                $budget = MonthlyBudget::query()->create([
                    'expense_category_id' => $validated['expense_category_id'],
                    'budget_month' => $budgetMonth,
                    'amount' => $validated['amount'],
                    'created_by' => $request->user()->id,
                ]);
            } else {
                $budget->update(['amount' => $validated['amount']]);
            }

            $isNewBudget = $previousAmount === null;
            $this->auditTrail->record(
                $request->user(),
                $isNewBudget ? 'monthly_budget.created' : 'monthly_budget.updated',
                $budget,
                $isNewBudget ? 'Anggaran kategori dibuat' : 'Anggaran kategori diperbarui',
                [
                    'expense_category_id' => ['old' => $previousCategoryId, 'new' => $budget->expense_category_id],
                    'budget_month' => ['old' => $previousMonth, 'new' => $budget->budget_month->format('Y-m')],
                    'amount' => ['old' => $previousAmount, 'new' => $budget->amount],
                ],
            );
        });

        return redirect()
            ->route('budgets.index', ['month' => $validated['budget_month']])
            ->with('success', 'Anggaran kategori berhasil disimpan.');
    }
}
