<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Delivery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AuditLogController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', Rule::in(['all', 'finance', 'account', 'master_data', 'operational'])],
        ]);
        $search = trim($filters['q'] ?? '');
        $category = $filters['category'] ?? 'all';
        $query = $this->visibleAuditLogs()
            ->with('actor')
            ->when($search !== '', fn (Builder $builder) => $builder
                ->where(fn (Builder $searchQuery) => $searchQuery
                    ->where('summary', 'like', '%'.$search.'%')
                    ->orWhere('event', 'like', '%'.$search.'%')
                    ->orWhereHas('actor', fn (Builder $actorQuery) => $actorQuery
                        ->where('name', 'like', '%'.$search.'%'))))
            ->when($category !== 'all', fn (Builder $builder) => $builder
                ->whereIn('event', $this->eventsForCategory($category)))
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        return view('audit-logs.index', [
            'logs' => $query,
            'filters' => $filters,
            'categoryCounts' => [
                'all' => AuditLog::query()->count(),
                'finance' => $this->categoryCount('finance'),
                'account' => $this->categoryCount('account'),
                'master_data' => $this->categoryCount('master_data'),
                'operational' => $this->categoryCount('operational'),
            ],
            'hasFilters' => collect($filters)->contains(fn (mixed $value): bool => $value !== null && $value !== ''),
        ]);
    }

    private function categoryCount(string $category): int
    {
        return $this->visibleAuditLogs()
            ->whereIn('event', $this->eventsForCategory($category))
            ->count();
    }

    private function visibleAuditLogs(): Builder
    {
        return AuditLog::query()
            ->where(function (Builder $query): void {
                $query
                    ->whereNotIn('event', ['delivery.started', 'delivery.arrived'])
                    ->orWhereHasMorph(
                        'auditable',
                        Delivery::class,
                        fn (Builder $deliveryQuery) => $deliveryQuery
                            ->where('status', '!=', Delivery::STATUS_IN_PROGRESS),
                    );
            });
    }

    /**
     * @return list<string>
     */
    private function eventsForCategory(string $category): array
    {
        return match ($category) {
            'finance' => [
                'expense.updated',
                'expense.submitted',
                'expense.resubmitted',
                'expense.reviewed',
                'expense.paid',
                'fund_request.submitted',
                'fund_request.reviewed',
                'fund_request.disbursed',
                'fund_request.settlement_submitted',
                'fund_request.settled',
                'other_income.submitted',
                'other_income.reviewed',
                'delivery_order.created',
                'delivery_order.updated',
                'delivery_order.deleted',
                'delivery_order.payment_recorded',
                'delivery.started',
                'delivery.arrived',
                'delivery.completed',
                'delivery.submitted',
                'delivery.reviewed',
                'delivery.resubmitted',
                'delivery.evidence_updated',
                'customer_invoice.created',
                'customer_invoice.payment_recorded',
                'customer_invoice.payment_allocation_updated',
                'payroll.created',
                'payroll.updated',
                'payroll.paid',
                'employee.created',
                'employee.updated',
                'monthly_budget.created',
                'monthly_budget.updated',
                'expense_category.created',
                'expense_category.updated',
                'payout_account.updated',
                'photo_evidence.updated',
            ],
            'account' => [
                'user.created',
                'user.deleted',
                'user.updated',
            ],
            'master_data' => [
                'equipment.created',
                'equipment.updated',
                'equipment.meter_updated',
            ],
            'operational' => [
                'work_log.updated',
                'work_log.submitted',
                'work_log.resubmitted',
                'work_log.auto_approved',
                'work_log.reviewed',
            ],
            default => [],
        };
    }
}
