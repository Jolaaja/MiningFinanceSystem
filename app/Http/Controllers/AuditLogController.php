<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Delivery;
use App\Models\DeliveryOrder;
use App\Models\DeliveryOrderPayment;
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
        $restrictedMorphTypes = [
            (new Delivery)->getMorphClass(),
            (new DeliveryOrder)->getMorphClass(),
            (new DeliveryOrderPayment)->getMorphClass(),
        ];

        $query = AuditLog::query()
            ->whereNotIn('auditable_type', $restrictedMorphTypes)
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
                'all' => AuditLog::query()->whereNotIn('auditable_type', $restrictedMorphTypes)->count(),
                'finance' => $this->categoryCount($restrictedMorphTypes, 'finance'),
                'account' => $this->categoryCount($restrictedMorphTypes, 'account'),
                'master_data' => $this->categoryCount($restrictedMorphTypes, 'master_data'),
                'operational' => $this->categoryCount($restrictedMorphTypes, 'operational'),
            ],
            'hasFilters' => collect($filters)->contains(fn (mixed $value): bool => $value !== null && $value !== ''),
        ]);
    }

    /**
     * @param  list<string>  $restrictedMorphTypes
     */
    private function categoryCount(array $restrictedMorphTypes, string $category): int
    {
        return AuditLog::query()
            ->whereNotIn('auditable_type', $restrictedMorphTypes)
            ->whereIn('event', $this->eventsForCategory($category))
            ->count();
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
                'payout_account.updated',
            ],
            'account' => [
                'user.created',
                'user.deleted',
                'user.updated',
            ],
            'master_data' => [
                'monthly_budget.created',
                'monthly_budget.updated',
                'expense_category.created',
                'expense_category.updated',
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
                'photo_evidence.updated',
            ],
            default => [],
        };
    }
}
