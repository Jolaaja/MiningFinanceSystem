<?php

namespace App\Http\Controllers;

use App\Models\Delivery;
use App\Models\DeliveryOrder;
use App\Models\User;
use App\Services\AuditTrail;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class DeliveryOrderController extends Controller
{
    public function __construct(private AuditTrail $auditTrail) {}

    public function index(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
        ]);
        $search = trim($filters['q'] ?? '');

        $orders = DeliveryOrder::query()
            ->withSum([
                'deliveries as approved_billable_quantity' => fn (Builder $query) => $query
                    ->where('status', Delivery::STATUS_APPROVED),
            ], 'billable_quantity')
            ->withSum([
                'deliveries as approved_revenue' => fn (Builder $query) => $query
                    ->where('status', Delivery::STATUS_APPROVED),
            ], 'revenue_amount')
            ->withSum([
                'deliveries as reserved_billable_quantity' => fn (Builder $query) => $query
                    ->whereIn('status', Delivery::STATUSES_RESERVING_QUANTITY),
            ], 'billable_quantity')
            ->withSum('payments as received_amount', 'amount')
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $searchQuery) use ($search): void {
                    $pattern = '%'.$search.'%';
                    $searchQuery
                        ->where('customer_name', 'like', $pattern)
                        ->orWhere('material_name', 'like', $pattern)
                        ->orWhere('destination', 'like', $pattern);
                });
            })
            ->latest('order_date')
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return view('delivery-orders.index', [
            'orders' => $orders,
            'filters' => $filters,
            'canManageOrders' => $user->can('manage-delivery-orders'),
            'canViewFinancials' => $user->can('manage-customer-payments'),
            'canViewOrderTerms' => $user->canViewDeliveryOrders(),
        ]);
    }

    public function create(): View
    {
        return view('delivery-orders.create', [
            'quantityUnits' => [
                DeliveryOrder::UNIT_TON => 'Ton',
                DeliveryOrder::UNIT_CUBIC_METER => 'Meter kubik (m³)',
                DeliveryOrder::UNIT_TRIP => 'Ritase / perjalanan',
            ],
            'revenueTriggers' => [
                DeliveryOrder::BILLING_ACCEPTED_UNLOAD => 'Setelah bongkar diterima',
                DeliveryOrder::BILLING_LOADED_DISPATCH => 'Saat muatan keluar',
                DeliveryOrder::BILLING_MANUAL => 'Dikonfirmasi manual oleh Manager Lapangan',
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'customer_name' => ['required', 'string', 'max:255'],
            'material_name' => ['required', 'string', 'max:255'],
            'destination' => ['nullable', 'string', 'max:255'],
            'order_date' => ['required', 'date'],
            'ordered_quantity' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:999999.99'],
            'quantity_unit' => [
                'required',
                Rule::in([
                    DeliveryOrder::UNIT_TON,
                    DeliveryOrder::UNIT_CUBIC_METER,
                    DeliveryOrder::UNIT_TRIP,
                ]),
            ],
            'unit_price' => ['required', 'integer', 'min:1', 'max:999999999'],
            'deposit_percentage' => ['required', 'integer', 'between:0,100'],
            'revenue_trigger' => [
                'required',
                Rule::in([
                    DeliveryOrder::BILLING_ACCEPTED_UNLOAD,
                    DeliveryOrder::BILLING_LOADED_DISPATCH,
                    DeliveryOrder::BILLING_MANUAL,
                ]),
            ],
        ]);

        /** @var User $user */
        $user = $request->user();
        $order = DB::transaction(function () use ($validated, $user): DeliveryOrder {
            $order = DeliveryOrder::query()->create([
                ...$validated,
                'created_by' => $user->id,
            ]);

            $this->auditTrail->record(
                $user,
                'delivery_order.created',
                $order,
                'Pesanan muatan pasir dibuat',
                [
                    'customer_name' => ['old' => null, 'new' => $order->customer_name],
                    'material_name' => ['old' => null, 'new' => $order->material_name],
                    'ordered_quantity' => ['old' => null, 'new' => $order->ordered_quantity],
                    'quantity_unit' => ['old' => null, 'new' => $order->quantity_unit],
                    'unit_price' => ['old' => null, 'new' => $order->unit_price],
                    'deposit_percentage' => ['old' => null, 'new' => $order->deposit_percentage],
                    'revenue_trigger' => ['old' => null, 'new' => $order->revenue_trigger],
                ],
            );

            return $order;
        });

        return redirect()->route('delivery-orders.show', $order)
            ->with('success', 'Pesanan berhasil dicatat. Catat setiap perjalanan pada menu Muat & bongkar.');
    }

    public function show(DeliveryOrder $deliveryOrder, Request $request): View
    {
        /** @var User $user */
        $user = $request->user();
        $canViewFinancials = $user->can('manage-customer-payments');
        $canViewOrderTerms = $user->canViewDeliveryOrders();
        $approvedDeliveries = $deliveryOrder->deliveries()->where('status', Delivery::STATUS_APPROVED);
        $approvedQuantity = (float) (clone $approvedDeliveries)->sum('billable_quantity');
        $approvedRevenue = (int) (clone $approvedDeliveries)->sum('revenue_amount');
        $reservedQuantity = (float) $deliveryOrder->deliveries()
            ->whereIn('status', Delivery::STATUSES_RESERVING_QUANTITY)
            ->sum('billable_quantity');
        $verificationDeliveries = $deliveryOrder->deliveries()
            ->whereIn('status', [Delivery::STATUS_AWAITING_REVIEW, Delivery::STATUS_REJECTED]);
        $verificationQuantity = (float) (clone $verificationDeliveries)->sum('billable_quantity');
        $verificationRevenue = (int) (clone $verificationDeliveries)->sum('revenue_amount');
        $totalReceivedAmount = (int) $deliveryOrder->payments()->sum('amount');
        $receivedAmount = $canViewFinancials ? $totalReceivedAmount : null;
        $depositTargetAmount = $deliveryOrder->depositTarget();
        $depositBalanceAmount = $canViewFinancials
            ? max(0, $depositTargetAmount - $receivedAmount)
            : null;
        $collectionDueAmount = $canViewFinancials
            ? $deliveryOrder->remainingCollectionAmount($approvedRevenue, $receivedAmount)
            : null;

        return view('delivery-orders.show', [
            'order' => $deliveryOrder->load('creator'),
            'deliveries' => $deliveryOrder->deliveries()
                ->when(
                    $user->canReviewFinance(),
                    fn (Builder $query) => $query->where('status', '!=', Delivery::STATUS_IN_PROGRESS),
                )
                ->with(['submitter', 'reviewer'])
                ->latest('delivery_date')
                ->latest('id')
                ->paginate(10, ['*'], 'deliveries_page')
                ->withQueryString(),
            'payments' => $canViewFinancials
                ? $deliveryOrder->payments()
                    ->with(['recorder', 'photoEvidences.lastUploader'])
                    ->latest('payment_date')
                    ->latest('id')
                    ->paginate(10, ['*'], 'payments_page')
                    ->withQueryString()
                : collect(),
            'approvedQuantity' => $approvedQuantity,
            'verificationQuantity' => $verificationQuantity,
            'remainingQuantity' => max(0, (float) $deliveryOrder->ordered_quantity - $reservedQuantity),
            'approvedRevenue' => $canViewFinancials ? $approvedRevenue : null,
            'verificationRevenue' => $canViewFinancials ? $verificationRevenue : null,
            'receivedAmount' => $receivedAmount,
            'depositTargetAmount' => $depositTargetAmount,
            'depositBalanceAmount' => $depositBalanceAmount,
            'outstandingAmount' => $collectionDueAmount,
            'canViewFinancials' => $canViewFinancials,
            'canViewOrderTerms' => $canViewOrderTerms,
            'canRecordPayments' => $user->can('manage-customer-payments'),
            'canStartDelivery' => $user->can('submit-deliveries')
                && $totalReceivedAmount >= $depositTargetAmount,
        ]);
    }
}
