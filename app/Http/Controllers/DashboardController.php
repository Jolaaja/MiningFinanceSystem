<?php

namespace App\Http\Controllers;

use App\Models\Equipment;
use App\Models\Expense;
use App\Models\WorkLog;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;

class DashboardController extends Controller
{
    public function __invoke(): View
    {
        $user = auth()->user();
        $canReview = $user->canReviewFinance();

        $expenses = Expense::query()
            ->when(! $canReview, fn (Builder $query) => $query->where('user_id', $user->id));
        $workLogs = WorkLog::query()
            ->when(! $canReview, fn (Builder $query) => $query->where('user_id', $user->id));
        $monthExpenses = (clone $expenses)->whereBetween('expense_date', [
            now()->startOfMonth()->toDateString(),
            now()->endOfMonth()->toDateString(),
        ]);

        return view('dashboard', [
            'canReview' => $canReview,
            'activeEquipmentCount' => Equipment::query()->where('is_active', true)->count(),
            'approvedExpenseTotal' => (clone $monthExpenses)
                ->where('status', Expense::STATUS_APPROVED)
                ->sum('amount'),
            'pendingExpenseCount' => (clone $expenses)->where('status', Expense::STATUS_PENDING)->count(),
            'pendingWorkLogCount' => (clone $workLogs)->where('status', WorkLog::STATUS_PENDING)->count(),
            'todayWorkLogCount' => (clone $workLogs)->whereDate('work_date', today())->count(),
            'recentExpenses' => (clone $expenses)
                ->with(['category', 'equipment', 'submitter'])
                ->latest('expense_date')
                ->latest('id')
                ->limit(5)
                ->get(),
            'recentWorkLogs' => (clone $workLogs)
                ->with(['equipment', 'operator'])
                ->latest('work_date')
                ->latest('id')
                ->limit(5)
                ->get(),
        ]);
    }
}
