<?php

namespace App\Http\Controllers;

use App\Models\Delivery;
use App\Models\DeliveryOrder;
use App\Models\User;
use App\Notifications\SubmissionNotification;
use App\Services\AuditTrail;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class DeliveryController extends Controller
{
    public function __construct(private AuditTrail $auditTrail) {}

    public function index(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in([
                Delivery::STATUS_PENDING,
                Delivery::STATUS_APPROVED,
                Delivery::STATUS_REJECTED,
            ])],
        ]);
        $search = trim($filters['q'] ?? '');
        $canViewAll = $user->canViewAllOperations();

        $deliveries = Delivery::query()
            ->with(['order', 'submitter', 'reviewer'])
            ->when(! $canViewAll, fn (Builder $query) => $query->where('submitted_by', $user->id))
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status))
            ->when($search !== '', function (Builder $query) use ($search): void {
                $pattern = '%'.$search.'%';
                $query->where(function (Builder $searchQuery) use ($pattern): void {
                    $searchQuery
                        ->where('vehicle_plate', 'like', $pattern)
                        ->orWhere('ticket_reference', 'like', $pattern)
                        ->orWhereHas('order', function (Builder $orderQuery) use ($pattern): void {
                            $orderQuery
                                ->where('customer_name', 'like', $pattern)
                                ->orWhere('material_name', 'like', $pattern);
                        });
                });
            })
            ->latest('delivery_date')
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return view('deliveries.index', [
            'deliveries' => $deliveries,
            'filters' => $filters,
            'canReview' => $user->canReviewFinance(),
            'canViewAll' => $canViewAll,
        ]);
    }

    public function create(): View
    {
        $orders = DeliveryOrder::query()
            ->withSum([
                'deliveries as approved_deliveries_sum_billable_quantity' => fn (Builder $query) => $query
                    ->where('status', Delivery::STATUS_APPROVED),
            ], 'billable_quantity')
            ->whereRaw(
                'ordered_quantity > COALESCE((SELECT SUM(deliveries.billable_quantity) FROM deliveries WHERE deliveries.delivery_order_id = delivery_orders.id AND deliveries.status = ?), 0)',
                [Delivery::STATUS_APPROVED],
            )
            ->latest('order_date')
            ->latest('id')
            ->get();

        return view('deliveries.create', [
            'orders' => $orders,
            'quantityUnits' => [
                DeliveryOrder::UNIT_TON => 'ton',
                DeliveryOrder::UNIT_CUBIC_METER => 'm³',
                DeliveryOrder::UNIT_TRIP => 'ritase',
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'delivery_order_id' => ['required', 'integer', Rule::exists('delivery_orders', 'id')],
            'delivery_date' => ['required', 'date', 'before_or_equal:today'],
            'vehicle_plate' => ['required', 'string', 'max:32'],
            'driver_name' => ['required', 'string', 'max:255'],
            'loaded_quantity' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:999999.99'],
            'unloaded_quantity' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:999999.99'],
            'ticket_reference' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        /** @var User $user */
        $user = $request->user();
        DB::transaction(function () use ($validated, $user): void {
            $order = DeliveryOrder::query()->lockForUpdate()->findOrFail($validated['delivery_order_id']);
            $approvedQuantity = $order->deliveries()
                ->where('status', Delivery::STATUS_APPROVED)
                ->sum('billable_quantity');

            if ($this->quantityInHundredths($approvedQuantity) >= $this->quantityInHundredths($order->ordered_quantity)) {
                throw ValidationException::withMessages([
                    'delivery_order_id' => 'Pesanan ini sudah mencapai jumlah yang dipesan.',
                ]);
            }

            $loadedQuantity = $order->quantity_unit === DeliveryOrder::UNIT_TRIP
                ? 1
                : $validated['loaded_quantity'];
            $unloadedQuantity = $order->quantity_unit === DeliveryOrder::UNIT_TRIP
                ? 1
                : $validated['unloaded_quantity'];
            $delivery = Delivery::query()->create([
                'delivery_order_id' => $order->id,
                'submitted_by' => $user->id,
                'delivery_date' => $validated['delivery_date'],
                'vehicle_plate' => mb_strtoupper(trim($validated['vehicle_plate'])),
                'driver_name' => trim($validated['driver_name']),
                'loaded_quantity' => $loadedQuantity,
                'unloaded_quantity' => $unloadedQuantity,
                'quantity_unit' => $order->quantity_unit,
                'revenue_trigger' => $order->revenue_trigger,
                'unit_price' => $order->unit_price,
                'ticket_reference' => filled($validated['ticket_reference'] ?? null)
                    ? trim($validated['ticket_reference'])
                    : null,
                'note' => filled($validated['note'] ?? null)
                    ? trim($validated['note'])
                    : null,
                'status' => Delivery::STATUS_PENDING,
            ]);

            $this->auditTrail->record(
                $user,
                'delivery.submitted',
                $delivery,
                'Catatan muat-bongkar dikirim',
                [
                    'delivery_order_id' => ['old' => null, 'new' => $order->id],
                    'delivery_date' => ['old' => null, 'new' => $delivery->delivery_date->toDateString()],
                    'vehicle_plate' => ['old' => null, 'new' => $delivery->vehicle_plate],
                    'driver_name' => ['old' => null, 'new' => $delivery->driver_name],
                    'loaded_quantity' => ['old' => null, 'new' => $delivery->loaded_quantity],
                    'unloaded_quantity' => ['old' => null, 'new' => $delivery->unloaded_quantity],
                    'quantity_unit' => ['old' => null, 'new' => $delivery->quantity_unit],
                    'ticket_reference' => ['old' => null, 'new' => $delivery->ticket_reference],
                    'note' => ['old' => null, 'new' => $delivery->note],
                ],
            );

            $financeUsers = User::query()
                ->whereIn('role', ['admin', 'finance'])
                ->where('is_active', true)
                ->get();

            Notification::send(
                $financeUsers,
                SubmissionNotification::deliverySubmitted($delivery->load('order'), $user->name),
            );
        });

        return redirect()->route('deliveries.index')
            ->with('success', 'Catatan muat-bongkar dikirim ke Tete untuk diperiksa.');
    }

    public function review(Request $request, Delivery $delivery): RedirectResponse
    {
        $status = $request->input('status');
        $requiresManualQuantity = $status === Delivery::STATUS_APPROVED
            && $delivery->revenue_trigger === DeliveryOrder::BILLING_MANUAL;
        $validated = $request->validate([
            'status' => ['required', Rule::in([Delivery::STATUS_APPROVED, Delivery::STATUS_REJECTED])],
            'review_note' => [
                'nullable',
                'string',
                'max:1000',
                Rule::requiredIf($status === Delivery::STATUS_REJECTED),
            ],
            'billable_quantity' => [
                Rule::requiredIf($requiresManualQuantity),
                'nullable',
                'numeric',
                'decimal:0,2',
                'min:0.01',
                'max:'.$delivery->unloaded_quantity,
            ],
        ]);

        /** @var User $reviewer */
        $reviewer = $request->user();
        DB::transaction(function () use ($delivery, $validated, $reviewer): void {
            $lockedDelivery = Delivery::query()->lockForUpdate()->findOrFail($delivery->id);

            if ($lockedDelivery->status !== Delivery::STATUS_PENDING) {
                abort(409, 'Catatan muat-bongkar ini sudah pernah ditinjau.');
            }

            $billableQuantity = null;
            $revenueAmount = 0;

            if ($validated['status'] === Delivery::STATUS_APPROVED) {
                $order = DeliveryOrder::query()->lockForUpdate()->findOrFail($lockedDelivery->delivery_order_id);
                $billableQuantity = match ($lockedDelivery->revenue_trigger) {
                    DeliveryOrder::BILLING_LOADED_DISPATCH => $lockedDelivery->loaded_quantity,
                    DeliveryOrder::BILLING_MANUAL => $validated['billable_quantity'],
                    default => $lockedDelivery->unloaded_quantity,
                };
                $alreadyBilledQuantity = $order->deliveries()
                    ->where('status', Delivery::STATUS_APPROVED)
                    ->sum('billable_quantity');
                $newBilledHundredths = $this->quantityInHundredths($alreadyBilledQuantity)
                    + $this->quantityInHundredths($billableQuantity);

                if ($newBilledHundredths > $this->quantityInHundredths($order->ordered_quantity)) {
                    throw ValidationException::withMessages([
                        'billable_quantity' => 'Jumlah yang ditagihkan melebihi sisa pesanan.',
                    ]);
                }

                $revenueAmount = intdiv(
                    $this->quantityInHundredths($billableQuantity) * $lockedDelivery->unit_price + 50,
                    100,
                );
            }

            $previousStatus = $lockedDelivery->status;
            $lockedDelivery->update([
                'status' => $validated['status'],
                'billable_quantity' => $billableQuantity,
                'revenue_amount' => $revenueAmount,
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => now(),
                'review_note' => filled($validated['review_note'] ?? null)
                    ? trim($validated['review_note'])
                    : null,
            ]);
            $this->auditTrail->record(
                $reviewer,
                'delivery.reviewed',
                $lockedDelivery,
                'Catatan muat-bongkar '.($lockedDelivery->status === Delivery::STATUS_APPROVED ? 'disetujui' : 'ditolak'),
                [
                    'status' => ['old' => $previousStatus, 'new' => $lockedDelivery->status],
                    'billable_quantity' => ['old' => null, 'new' => $lockedDelivery->billable_quantity],
                    'revenue_amount' => ['old' => 0, 'new' => $lockedDelivery->revenue_amount],
                    'review_note' => ['old' => null, 'new' => $lockedDelivery->review_note],
                ],
            );

            $lockedDelivery->load('submitter');
            $lockedDelivery->submitter?->notify(SubmissionNotification::deliveryReviewed($lockedDelivery));
        });

        return redirect()->route('deliveries.index')
            ->with('success', $validated['status'] === Delivery::STATUS_APPROVED
                ? 'Catatan disetujui dan nilai pemasukan diperbarui.'
                : 'Catatan ditolak. Pengirim akan menerima alasan perbaikan.');
    }

    private function quantityInHundredths(string|int|float|null $quantity): int
    {
        if ($quantity === null) {
            return 0;
        }

        return (int) str_replace('.', '', number_format((float) $quantity, 2, '.', ''));
    }
}
