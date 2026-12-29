<?php

namespace App\Http\Controllers;

use App\Models\CustomerInvoice;
use App\Models\CustomerInvoicePayment;
use App\Models\Delivery;
use App\Models\DeliveryOrder;
use App\Models\DeliveryOrderPayment;
use App\Models\Equipment;
use App\Models\Expense;
use App\Models\FundRequest;
use App\Models\OtherIncome;
use App\Models\User;
use App\Models\VehicleRate;
use App\Models\VehicleVisit;
use App\Models\WorkLog;
use App\Services\BudgetMonitor;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DashboardController extends Controller
{
    public function __construct(
        private BudgetMonitor $budgetMonitor,
    ) {}

    public function __invoke(Request $request): View|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        if ($user->role === 'operator') {
            $visits = VehicleVisit::query()
                ->where('recorded_by', $user->id)
                ->latest('arrived_at')
                ->latest('id');

            return view('operator-dashboard', [
                'todayVisitCount' => (clone $visits)->whereDate('arrived_at', today())->count(),
                'openVisitCount' => (clone $visits)->whereNull('departed_at')->count(),
                'recentVisits' => $visits->limit(5)->get(),
                'vehicleTypes' => VehicleVisit::vehicleTypes(),
                'materialTypes' => VehicleVisit::materialTypes(),
            ]);
        }
        $canReview = $user->canReviewFinance();
        $canViewAll = $user->canViewAllOperations();
        $canViewBusinessReports = $user->canViewBusinessReports();
        $defaultPeriod = $canReview ? 'day' : 'month';
        $request->merge([
            'period' => $request->input('period', $defaultPeriod),
        ]);
        $filters = $request->validate([
            'period' => ['required', Rule::in(['day', 'week', 'month', 'custom'])],
            'date_from' => [
                'nullable',
                'date_format:Y-m-d',
                Rule::requiredIf($request->input('period') === 'custom'),
            ],
            'date_to' => [
                'nullable',
                'date_format:Y-m-d',
                Rule::requiredIf($request->input('period') === 'custom'),
                'after_or_equal:date_from',
            ],
        ]);
        [$periodStart, $periodEnd] = $this->periodRange($filters);
        $periodStartDate = $periodStart->toDateString();
        $periodEndDate = $periodEnd->toDateString();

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
        $periodExpenses = (clone $expenses)
            ->whereDate('expense_date', '>=', $periodStartDate)
            ->whereDate('expense_date', '<=', $periodEndDate);
        $periodDeliveries = Delivery::query()
            ->whereDate('delivery_date', '>=', $periodStartDate)
            ->whereDate('delivery_date', '<=', $periodEndDate)
            ->where('status', Delivery::STATUS_APPROVED);
        $periodPayments = DeliveryOrderPayment::query()
            ->whereDate('payment_date', '>=', $periodStartDate)
            ->whereDate('payment_date', '<=', $periodEndDate);
        $periodOtherIncomes = OtherIncome::query()
            ->where('status', OtherIncome::STATUS_APPROVED)
            ->whereDate('income_date', '>=', $periodStartDate)
            ->whereDate('income_date', '<=', $periodEndDate);
        $periodReturnedFunds = FundRequest::query()
            ->where('status', FundRequest::STATUS_SETTLED)
            ->whereBetween('settlement_verified_at', [$periodStart, $periodEnd])
            ->sum('returned_amount');
        $periodManualInvoicePayments = CustomerInvoicePayment::query()
            ->whereDate('payment_date', '>=', $periodStartDate)
            ->whereDate('payment_date', '<=', $periodEndDate)
            ->sum('amount');
        $periodVehicleVisits = VehicleVisit::query()
            ->whereBetween('arrived_at', [$periodStart, $periodEnd])
            ->whereNotNull('departed_at')
            ->get();
        $periodVehicleRevenue = 0;
        foreach ($periodVehicleVisits as $visit) {
            $rate = VehicleRate::query()
                ->where('customer_name', $visit->customer_name)
                ->where('vehicle_type', $visit->vehicle_type)
                ->whereDate('effective_from', '<=', $visit->arrived_at->toDateString())
                ->latest('effective_from')
                ->latest('id')
                ->first();
            if ($rate === null) {
                $rate = VehicleRate::query()
                    ->where('customer_name', '*')
                    ->where('vehicle_type', $visit->vehicle_type)
                    ->whereDate('effective_from', '<=', $visit->arrived_at->toDateString())
                    ->latest('effective_from')
                    ->latest('id')
                    ->first();
            }
            $periodVehicleRevenue += $rate?->rate ?? 0;
        }
        $todayVehicleVisits = VehicleVisit::query()
            ->whereDate('arrived_at', today())
            ->get();
        $outstandingReceivableTotal = $canReview
            ? DeliveryOrder::query()
                ->withSum([
                    'deliveries as approved_revenue' => fn (Builder $query) => $query
                        ->where('status', Delivery::STATUS_APPROVED),
                ], 'revenue_amount')
                ->withSum('payments as received_amount', 'amount')
                ->get()
                ->sum(fn (DeliveryOrder $order): int => $order->remainingCollectionAmount(
                    (int) ($order->approved_revenue ?? 0),
                    (int) ($order->received_amount ?? 0),
                ))
            : 0;
        $unpaidInvoiceCount = $canReview
            ? CustomerInvoice::query()
                ->withSum('lines', 'amount')
                ->withSum('paymentAllocations', 'amount')
                ->withSum('manualPayments', 'amount')
                ->get()
                ->filter(fn (CustomerInvoice $invoice): bool => $invoice->remainingAmount() > 0)
                ->count()
            : 0;
        $pendingApprovalCount = $canReview
            ? (clone $expenses)->where('status', Expense::STATUS_PENDING)->count()
                + Delivery::query()->where('status', Delivery::STATUS_AWAITING_REVIEW)->count()
                + FundRequest::query()->where('status', FundRequest::STATUS_PENDING)->count()
            : 0;
        $pendingLpjCount = $canReview
            ? FundRequest::query()
                ->whereIn('status', [
                    FundRequest::STATUS_DISBURSED,
                    FundRequest::STATUS_SETTLEMENT_SUBMITTED,
                ])
                ->count()
            : 0;

        $managerActionCounts = [
            'deliveries' => 0,
            'work_logs' => 0,
            'rejected_expenses' => 0,
            'lpj_due' => 0,
            'rejected_fund_requests' => 0,
        ];
        $managerReviewCounts = [
            'deliveries' => 0,
            'expenses' => 0,
            'expenses_awaiting_payment' => 0,
            'fund_requests' => 0,
            'funds_awaiting_disbursement' => 0,
            'lpj' => 0,
        ];
        $managerReadyOrderCount = 0;

        if ($user->role === 'operator') {
            $managerActionCounts = [
                'deliveries' => (clone $deliveries)->whereIn('status', [
                    Delivery::STATUS_IN_PROGRESS,
                    Delivery::STATUS_PENDING,
                    Delivery::STATUS_REJECTED,
                ])->count(),
                'work_logs' => (clone $workLogs)->whereIn('status', [
                    WorkLog::STATUS_IN_PROGRESS,
                    WorkLog::STATUS_PENDING,
                    WorkLog::STATUS_REJECTED,
                ])->count(),
                'rejected_expenses' => (clone $expenses)->where('status', Expense::STATUS_REJECTED)->count(),
                'lpj_due' => FundRequest::query()
                    ->where('user_id', $user->id)
                    ->where('status', FundRequest::STATUS_DISBURSED)
                    ->count(),
                'rejected_fund_requests' => FundRequest::query()
                    ->where('user_id', $user->id)
                    ->where('status', FundRequest::STATUS_REJECTED)
                    ->count(),
            ];
            $managerReviewCounts = [
                'deliveries' => (clone $deliveries)->where('status', Delivery::STATUS_AWAITING_REVIEW)->count(),
                'expenses' => (clone $expenses)->where('status', Expense::STATUS_PENDING)->count(),
                'expenses_awaiting_payment' => (clone $expenses)
                    ->where('status', Expense::STATUS_APPROVED)
                    ->whereNull('paid_date')
                    ->count(),
                'fund_requests' => FundRequest::query()
                    ->where('user_id', $user->id)
                    ->where('status', FundRequest::STATUS_PENDING)
                    ->count(),
                'funds_awaiting_disbursement' => FundRequest::query()
                    ->where('user_id', $user->id)
                    ->where('status', FundRequest::STATUS_APPROVED)
                    ->count(),
                'lpj' => FundRequest::query()
                    ->where('user_id', $user->id)
                    ->where('status', FundRequest::STATUS_SETTLEMENT_SUBMITTED)
                    ->count(),
            ];

            $openOrders = DeliveryOrder::query()
                ->withSum('payments as received_amount', 'amount')
                ->whereRaw(
                    'ordered_quantity > COALESCE((SELECT SUM(deliveries.billable_quantity) FROM deliveries WHERE deliveries.delivery_order_id = delivery_orders.id AND deliveries.status IN (?, ?, ?, ?)), 0)',
                    Delivery::STATUSES_RESERVING_QUANTITY,
                )
                ->get();
            $managerReadyOrderCount = $openOrders
                ->filter(fn (DeliveryOrder $order): bool => (int) $order->received_amount >= $order->depositTarget())
                ->count();
        }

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
                ? (clone $periodDeliveries)->sum('revenue_amount')
                : 0,
            'periodVehicleRevenue' => $canReview ? $periodVehicleRevenue : 0,
            'todayVehicleVisitCount' => $todayVehicleVisits->count(),
            'todayVehicleCompletedCount' => $todayVehicleVisits->whereNotNull('departed_at')->count(),
            'todayVehicleOpenCount' => $todayVehicleVisits->whereNull('departed_at')->count(),
            'cashReceivedTotal' => $canViewBusinessReports
                ? $periodPayments->sum('amount')
                    + (int) (clone $periodOtherIncomes)->sum('amount')
                    + (int) $periodManualInvoicePayments
                    + $periodReturnedFunds
                : 0,
            'fundReturnedTotal' => $canViewBusinessReports ? $periodReturnedFunds : 0,
            'approvedExpenseTotal' => (clone $periodExpenses)
                ->where('status', Expense::STATUS_APPROVED)
                ->sum('amount'),
            'pendingExpenseCount' => (clone $expenses)->where('status', Expense::STATUS_PENDING)->count(),
            'pendingApprovalCount' => $pendingApprovalCount,
            'pendingLpjCount' => $pendingLpjCount,
            'unpaidInvoiceCount' => $unpaidInvoiceCount,
            'outstandingReceivableTotal' => $outstandingReceivableTotal,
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
            'managerActionCounts' => $managerActionCounts,
            'managerActionCount' => array_sum($managerActionCounts),
            'managerReviewCounts' => $managerReviewCounts,
            'managerReviewCount' => array_sum($managerReviewCounts),
            'managerReadyOrderCount' => $managerReadyOrderCount,
            'period' => $filters['period'],
            'periodRangeLabel' => $this->periodRangeLabel(
                $filters['period'],
                $periodStart,
                $periodEnd,
            ),
            'periodShortLabel' => $this->periodShortLabel($filters['period']),
            'periodDateFrom' => $filters['date_from'] ?? null,
            'periodDateTo' => $filters['date_to'] ?? null,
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

    /**
     * @param  array<string, mixed>  $filters
     * @return array{CarbonImmutable, CarbonImmutable}
     */
    private function periodRange(array $filters): array
    {
        $now = CarbonImmutable::now();

        return match ($filters['period']) {
            'day' => [$now->startOfDay(), $now->endOfDay()],
            'week' => [$now->startOfWeek(CarbonImmutable::MONDAY), $now->endOfWeek(CarbonImmutable::SUNDAY)],
            'month' => [$now->startOfMonth(), $now->endOfMonth()],
            'custom' => [
                CarbonImmutable::parse($filters['date_from'])->startOfDay(),
                CarbonImmutable::parse($filters['date_to'])->endOfDay(),
            ],
        };
    }

    private function periodRangeLabel(
        string $period,
        CarbonImmutable $periodStart,
        CarbonImmutable $periodEnd,
    ): string {
        return match ($period) {
            'day' => $periodStart->translatedFormat('d F Y'),
            'week' => $periodStart->translatedFormat('d M').' – '.$periodEnd->translatedFormat('d M Y'),
            'month' => $periodStart->translatedFormat('F Y'),
            'custom' => $periodStart->translatedFormat('d M Y').' – '.$periodEnd->translatedFormat('d M Y'),
        };
    }

    private function periodShortLabel(string $period): string
    {
        return match ($period) {
            'day' => 'hari ini',
            'week' => 'minggu ini',
            'month' => 'bulan ini',
            'custom' => 'periode khusus',
        };
    }
}
