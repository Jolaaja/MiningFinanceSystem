<?php

namespace App\Services;

use App\Models\Expense;
use App\Models\MonthlyBudget;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class BudgetMonitor
{
    /**
     * @return Collection<int, array{budget: MonthlyBudget, actual: int, percentage: int, status: string}>
     */
    public function forMonth(CarbonImmutable $month): Collection
    {
        $month = $month->startOfMonth();
        $actuals = Expense::query()
            ->where('status', Expense::STATUS_APPROVED)
            ->whereBetween('expense_date', [$month->toDateString(), $month->endOfMonth()->toDateString()])
            ->selectRaw('expense_category_id, SUM(amount) as total')
            ->groupBy('expense_category_id')
            ->pluck('total', 'expense_category_id');

        return MonthlyBudget::query()
            ->with('category')
            ->whereDate('budget_month', $month->toDateString())
            ->orderBy('expense_category_id')
            ->get()
            ->map(static function (MonthlyBudget $budget) use ($actuals): array {
                $actual = (int) $actuals->get($budget->expense_category_id, 0);
                $ratio = $actual / $budget->amount * 100;
                $percentage = (int) round($ratio);
                $status = $actual > $budget->amount
                    ? 'exceeded'
                    : ($actual === $budget->amount ? 'limit_reached' : ($ratio >= 80 ? 'warning' : 'on_track'));

                return [
                    'budget' => $budget,
                    'actual' => $actual,
                    'percentage' => $percentage,
                    'status' => $status,
                ];
            });
    }
}
