<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Delivery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\View\View;

class AuditLogController extends Controller
{
    public function index(): View
    {
        $deliveryMorphType = (new Delivery)->getMorphClass();

        return view('audit-logs.index', [
            'logs' => AuditLog::query()
                ->where(function (Builder $query) use ($deliveryMorphType): void {
                    $query
                        ->where('auditable_type', '!=', $deliveryMorphType)
                        ->orWhereNotExists(function (QueryBuilder $subquery): void {
                            $subquery->selectRaw('1')
                                ->from('deliveries')
                                ->whereColumn('deliveries.id', 'audit_logs.auditable_id')
                                ->where('deliveries.status', Delivery::STATUS_IN_PROGRESS);
                        });
                })
                ->with('actor')
                ->latest('id')
                ->paginate(25),
        ]);
    }
}
