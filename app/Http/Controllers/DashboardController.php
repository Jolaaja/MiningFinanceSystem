<?php

namespace App\Http\Controllers;

use App\Models\Delivery;
use App\Models\DeliveryOrderPayment;
use App\Models\Equipment;
use App\Models\Expense;
use App\Models\FundRequest;
use App\Models\WorkLog;
use App\Services\BudgetMonitor;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;

class DashboardController extends Controller
{
    public function __construct(
        private BudgetMonitor $budgetMonitor,
    ) {}

    public function __invoke(): View
    {
        $user = auth()->user();
        $canReview = $user->canReviewFinance();
        $canViewAll = $user->canViewAllOperations();
        $canViewBusinessReports = $user->canViewBusinessReports();

        $expenses = Expense::query()
            ->when(! $user->canViewAllExpenses(), fn (Builder $query) => $query->where('user_id', $user->id));
        $workLogs = WorkLog::query()
            ->when(! $canViewAll, fn (Builder $query) => $query->where('user_id', $user->id))
            ->when(
                $canViewAll,
                fn (Builder $query) => $query->where('status', '!=', WorkLog::STATUS_IN_PROGRESS),
            );
        $deliveries = Delivery::query()
            ->when(! $canViewAll, fn (Builder $query) => $query->where('submitted_by', $user->id))
            ->when(
                $user->canReviewFinance(),
                fn (Builder $query) => $query->where('status', '!=', Delivery::STATUS_IN_PROGRESS),
            );
        $monthExpenses = (clone $expenses)->whereBetween('expense_date', [
            now()->startOfMonth()->toDateString(),
            now()->endOfMonth()->toDateString(),
        ]);
        $monthDeliveries = Delivery::query()
            ->whereBetween('delivery_date', [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()])
            ->where('status', Delivery::STATUS_APPROVED);
        $monthPayments = DeliveryOrderPayment::query()->whereBetween('payment_date', [
            now()->startOfMonth()->toDateString(),
            now()->endOfMonth()->toDateString(),
        ]);
        $monthReturnedFunds = FundRequest::query()
            ->where('status', FundRequest::STATUS_SETTLED)
            ->whereBetween('settlement_verified_at', [now()->startOfMonth(), now()->endOfMonth()])
            ->sum('returned_amount');

        return view('dashboard', [
            'canReview' => $canReview,
            'canViewOperationalRecords' => $user->canViewOperationalRecords(),
            'canViewDeliveryOrders' => $user->canViewDeliveryOrders(),
            'canViewBusinessReports' => $canViewBusinessReports,
            'canManageOrders' => $user->can('manage-delivery-orders'),
            'budgetAlerts' => $canViewBusinessReports
                ? $this->budgetMonitor->forMonth(CarbonImmutable::now())
                    ->filter(fn (array $status): bool => $status['status'] !== 'on_track')
                    ->values()
                : collect(),
            'activeEquipmentCount' => Equipment::query()->where('is_active', true)->count(),
            'approvedRevenueTotal' => $canViewBusinessReports
                ? (clone $monthDeliveries)->sum('revenue_amount')
                : 0,
            'cashReceivedTotal' => $canViewBusinessReports
                ? $monthPayments->sum('amount') + $monthReturnedFunds
                : 0,
            'fundReturnedTotal' => $canViewBusinessReports ? $monthReturnedFunds : 0,
            'approvedExpenseTotal' => (clone $monthExpenses)
                ->where('status', Expense::STATUS_APPROVED)
                ->sum('amount'),
            'pendingExpenseCount' => (clone $expenses)->where('status', Expense::STATUS_PENDING)->count(),
            'pendingWorkLogCount' => $canReview
                ? 0
                : (clone $workLogs)->where('status', WorkLog::STATUS_PENDING)->count(),
            'todayWorkLogCount' => (clone $workLogs)->whereDate('work_date', today())->count(),
            'pendingDeliveryCount' => $user->can('submit-deliveries')
                ? (clone $deliveries)
                    ->whereIn('status', [
                        Delivery::STATUS_IN_PROGRESS,
                        Delivery::STATUS_PENDING,
                        Delivery::STATUS_REJECTED,
                    ])
                    ->count()
                : 0,
            'pendingDeliveryReviewCount' => $canReview
                ? (clone $deliveries)->where('status', Delivery::STATUS_AWAITING_REVIEW)->count()
                : 0,
            'todayDeliveryCount' => (clone $deliveries)->whereDate('delivery_date', today())->count(),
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
            'recentDeliveries' => $user->can('submit-deliveries')
                ? (clone $deliveries)
                    ->with(['order', 'submitter'])
                    ->latest('delivery_date')
                    ->latest('id')
                    ->limit(5)
                    ->get()
                : collect(),
        ]);
    }
}
