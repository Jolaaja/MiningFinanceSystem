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
use Illuminate\Validation\ValidationException;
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
            'status' => ['nullable', Rule::in(['all', 'deposit_pending', 'outstanding', 'completed'])],
        ]);
        $search = trim($filters['q'] ?? '');
        $status = $filters['status'] ?? 'all';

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
            ->when($status === 'deposit_pending', fn (Builder $query) => $query
                ->whereRaw(
                    '(SELECT COALESCE(SUM(amount), 0) FROM delivery_order_payments WHERE delivery_order_id = delivery_orders.id)
                        < ROUND((ordered_quantity * unit_price * deposit_percentage / 100), 0)',
                ))
            ->when($status === 'outstanding', fn (Builder $query) => $query
                ->whereRaw(
                    '(SELECT COALESCE(SUM(amount), 0) FROM delivery_order_payments WHERE delivery_order_id = delivery_orders.id)
                        < (SELECT COALESCE(SUM(revenue_amount), 0) FROM deliveries WHERE delivery_order_id = delivery_orders.id AND status = ?)',
                    [Delivery::STATUS_APPROVED],
                ))
            ->when($status === 'completed', fn (Builder $query) => $query
                ->whereRaw(
                    '(SELECT COALESCE(SUM(billable_quantity), 0) FROM deliveries
                        WHERE delivery_order_id = delivery_orders.id
                        AND status IN (?, ?, ?, ?))
                        >= ordered_quantity',
                    [
                        Delivery::STATUS_PENDING,
                        Delivery::STATUS_AWAITING_REVIEW,
                        Delivery::STATUS_APPROVED,
                        Delivery::STATUS_REJECTED,
                    ],
                ))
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
            'statusCounts' => [
                'all' => DeliveryOrder::query()->count(),
                'deposit_pending' => $this->statusCount('deposit_pending'),
                'outstanding' => $this->statusCount('outstanding'),
                'completed' => $this->statusCount('completed'),
            ],
            'hasFilters' => collect($filters)->contains(fn (mixed $value): bool => $value !== null && $value !== ''),
        ]);
    }

    private function statusCount(string $status): int
    {
        $query = DeliveryOrder::query();

        return (match ($status) {
            'deposit_pending' => $query->whereRaw(
                '(SELECT COALESCE(SUM(amount), 0) FROM delivery_order_payments WHERE delivery_order_id = delivery_orders.id)
                    < ROUND((ordered_quantity * unit_price * deposit_percentage / 100), 0)',
            ),
            'outstanding' => $query->whereRaw(
                '(SELECT COALESCE(SUM(amount), 0) FROM delivery_order_payments WHERE delivery_order_id = delivery_orders.id)
                    < (SELECT COALESCE(SUM(revenue_amount), 0) FROM deliveries WHERE delivery_order_id = delivery_orders.id AND status = ?)',
                [Delivery::STATUS_APPROVED],
            ),
            'completed' => $query->whereRaw(
                '(SELECT COALESCE(SUM(billable_quantity), 0) FROM deliveries
                    WHERE delivery_order_id = delivery_orders.id
                    AND status IN (?, ?, ?, ?))
                    >= ordered_quantity',
                [
                    Delivery::STATUS_PENDING,
                    Delivery::STATUS_AWAITING_REVIEW,
                    Delivery::STATUS_APPROVED,
                    Delivery::STATUS_REJECTED,
                ],
            ),
            default => $query,
        })->count();
    }

    public function create(): View
    {
        return view('delivery-orders.create', [
            ...$this->orderFormOptions(),
            'order' => null,
            'isEditing' => false,
        ]);
    }

    public function edit(DeliveryOrder $deliveryOrder): View|RedirectResponse
    {
        if ($this->hasLinkedActivity($deliveryOrder)) {
            return redirect()->route('delivery-orders.show', $deliveryOrder)
                ->withErrors(['order' => $this->lockedOrderMessage()]);
        }

        return view('delivery-orders.create', [
            ...$this->orderFormOptions(),
            'order' => $deliveryOrder,
            'isEditing' => true,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validateOrder($request);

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
                    'destination' => ['old' => null, 'new' => $order->destination],
                    'order_date' => ['old' => null, 'new' => $order->order_date->toDateString()],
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

    public function update(Request $request, DeliveryOrder $deliveryOrder): RedirectResponse
    {
        $validated = $this->validateOrder($request);

        /** @var User $user */
        $user = $request->user();
        $updated = DB::transaction(function () use ($deliveryOrder, $validated, $user): bool {
            $lockedOrder = DeliveryOrder::query()
                ->lockForUpdate()
                ->findOrFail($deliveryOrder->id);

            $this->ensureOrderHasNoLinkedActivity($lockedOrder);

            $previousValues = $this->orderAuditValues($lockedOrder);
            $lockedOrder->update($validated);
            $currentValues = $this->orderAuditValues($lockedOrder);
            $changes = [];

            foreach ($previousValues as $field => $previousValue) {
                if ($previousValue !== $currentValues[$field]) {
                    $changes[$field] = [
                        'old' => $previousValue,
                        'new' => $currentValues[$field],
                    ];
                }
            }

            if ($changes === []) {
                return false;
            }

            $this->auditTrail->record(
                $user,
                'delivery_order.updated',
                $lockedOrder,
                'Pesanan muatan pasir diperbarui',
                $changes,
            );

            return true;
        });

        return redirect()->route('delivery-orders.show', $deliveryOrder)
            ->with('success', $updated
                ? 'Perubahan pesanan berhasil disimpan.'
                : 'Tidak ada perubahan baru pada pesanan.');
    }

    public function destroy(Request $request, DeliveryOrder $deliveryOrder): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        DB::transaction(function () use ($deliveryOrder, $user): void {
            $lockedOrder = DeliveryOrder::query()
                ->lockForUpdate()
                ->findOrFail($deliveryOrder->id);

            $this->ensureOrderHasNoLinkedActivity($lockedOrder);
            $changes = [];

            foreach ($this->orderAuditValues($lockedOrder) as $field => $value) {
                $changes[$field] = [
                    'old' => $value,
                    'new' => null,
                ];
            }

            $this->auditTrail->record(
                $user,
                'delivery_order.deleted',
                $lockedOrder,
                'Pesanan muatan pasir dihapus',
                $changes,
            );

            $lockedOrder->delete();
        });

        return redirect()->route('delivery-orders.index')
            ->with('success', 'Pesanan berhasil dihapus.');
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
        $canManageOrder = $user->can('manage-delivery-orders');
        $orderHasLinkedActivity = $this->hasLinkedActivity($deliveryOrder);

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
            'canManageOrder' => $canManageOrder,
            'canEditOrder' => $canManageOrder && ! $orderHasLinkedActivity,
            'orderHasLinkedActivity' => $orderHasLinkedActivity,
            'canRecordPayments' => $user->can('manage-customer-payments'),
            'canStartDelivery' => $user->can('submit-deliveries')
                && $totalReceivedAmount >= $depositTargetAmount,
        ]);
    }

    /**
     * @return array{quantityUnits: array<string, string>, revenueTriggers: array<string, string>}
     */
    private function orderFormOptions(): array
    {
        return [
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
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function validateOrder(Request $request): array
    {
        return $request->validate([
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
    }

    private function hasLinkedActivity(DeliveryOrder $deliveryOrder): bool
    {
        return $deliveryOrder->deliveries()->exists()
            || $deliveryOrder->payments()->exists()
            || $deliveryOrder->customerInvoices()->exists();
    }

    private function ensureOrderHasNoLinkedActivity(DeliveryOrder $deliveryOrder): void
    {
        if ($this->hasLinkedActivity($deliveryOrder)) {
            throw ValidationException::withMessages([
                'order' => $this->lockedOrderMessage(),
            ]);
        }
    }

    private function lockedOrderMessage(): string
    {
        return 'Pesanan tidak dapat diubah atau dihapus setelah memiliki perjalanan, pembayaran, atau invoice.';
    }

    /**
     * @return array<string, int|string|null>
     */
    private function orderAuditValues(DeliveryOrder $deliveryOrder): array
    {
        return [
            'customer_name' => $deliveryOrder->customer_name,
            'material_name' => $deliveryOrder->material_name,
            'destination' => $deliveryOrder->destination,
            'order_date' => $deliveryOrder->order_date->toDateString(),
            'ordered_quantity' => (string) $deliveryOrder->ordered_quantity,
            'quantity_unit' => $deliveryOrder->quantity_unit,
            'unit_price' => (int) $deliveryOrder->unit_price,
            'deposit_percentage' => (int) $deliveryOrder->deposit_percentage,
            'revenue_trigger' => $deliveryOrder->revenue_trigger,
        ];
    }
}
