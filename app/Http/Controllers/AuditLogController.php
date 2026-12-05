<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Delivery;
use App\Models\DeliveryOrder;
use App\Models\DeliveryOrderPayment;
use Illuminate\View\View;

class AuditLogController extends Controller
{
    public function index(): View
    {
        $restrictedMorphTypes = [
            (new Delivery)->getMorphClass(),
            (new DeliveryOrder)->getMorphClass(),
            (new DeliveryOrderPayment)->getMorphClass(),
        ];

        return view('audit-logs.index', [
            'logs' => AuditLog::query()
                ->whereNotIn('auditable_type', $restrictedMorphTypes)
                ->with('actor')
                ->latest('id')
                ->paginate(25),
        ]);
    }
}
