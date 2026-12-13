<?php

namespace App\Http\Controllers;

use App\Models\CustomerInvoice;
use App\Models\Delivery;
use App\Models\DeliveryOrder;
use App\Models\DeliveryOrderPayment;
use App\Models\User;
use App\Services\AuditTrail;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CustomerInvoiceController extends Controller
{
    public function __construct(private AuditTrail $auditTrail) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['unpaid', 'partial', 'paid'])],
        ]);
        $search = trim($filters['q'] ?? '');
        $status = $filters['status'] ?? null;
        $invoices = CustomerInvoice::query()
            ->with('order')
            ->withCount('lines')
            ->withSum('lines', 'amount')
            ->withSum('paymentAllocations', 'amount')
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $searchQuery) use ($search): void {
                    $pattern = '%'.$search.'%';
                    $searchQuery
                        ->whereHas(
                            'order',
                            fn (Builder $orderQuery) => $orderQuery
                                ->where('customer_name', 'like', $pattern)
                                ->orWhere('material_name', 'like', $pattern),
                        );

                    if (preg_match('/^INV-(\d+)$/i', $search, $matches) === 1) {
                        $searchQuery->orWhere('id', (int) $matches[1]);
                    }
                });
            })
            ->when($status !== null, fn (Builder $query) => $this->applyPaymentStatus($query, $status))
            ->latest('invoice_date')
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return view('customer-invoices.index', [
            'invoices' => $invoices,
            'filters' => $filters,
            'statusCounts' => [
                'all' => CustomerInvoice::query()->count(),
                'unpaid' => $this->statusCount('unpaid'),
                'partial' => $this->statusCount('partial'),
                'paid' => $this->statusCount('paid'),
            ],
            'hasFilters' => collect($filters)->contains(fn (mixed $value): bool => $value !== null && $value !== ''),
        ]);
    }

    private function statusCount(string $status): int
    {
        return $this->applyPaymentStatus(
            CustomerInvoice::query()
                ->withSum('lines', 'amount')
                ->withSum('paymentAllocations', 'amount'),
            $status,
        )->count();
    }

    private function applyPaymentStatus(Builder $query, string $status): Builder
    {
        return match ($status) {
            'unpaid' => $query->whereRaw(
                '(SELECT COALESCE(SUM(amount), 0) FROM customer_invoice_payment_allocations WHERE customer_invoice_id = customer_invoices.id) = 0',
            ),
            'partial' => $query->whereRaw(
                '(SELECT COALESCE(SUM(amount), 0) FROM customer_invoice_payment_allocations WHERE customer_invoice_id = customer_invoices.id) > 0
                AND (SELECT COALESCE(SUM(amount), 0) FROM customer_invoice_payment_allocations WHERE customer_invoice_id = customer_invoices.id)
                    < (SELECT COALESCE(SUM(amount), 0) FROM customer_invoice_lines WHERE customer_invoice_id = customer_invoices.id)',
            ),
            'paid' => $query->whereRaw(
                '(SELECT COALESCE(SUM(amount), 0) FROM customer_invoice_lines WHERE customer_invoice_id = customer_invoices.id) > 0
                AND (SELECT COALESCE(SUM(amount), 0) FROM customer_invoice_payment_allocations WHERE customer_invoice_id = customer_invoices.id)
                    >= (SELECT COALESCE(SUM(amount), 0) FROM customer_invoice_lines WHERE customer_invoice_id = customer_invoices.id)',
            ),
            default => $query,
        };
    }

    public function create(Request $request): View
    {
        $filters = $request->validate([
            'delivery_order_id' => ['nullable', 'integer', Rule::exists('delivery_orders', 'id')],
        ]);

        $orders = DeliveryOrder::query()
            ->whereHas('deliveries', fn (Builder $query) => $query
                ->where('status', Delivery::STATUS_APPROVED)
                ->whereDoesntHave('customerInvoiceLine'))
            ->latest('order_date')
            ->latest('id')
            ->get();

        $selectedOrder = null;
        $availableDeliveries = collect();
        $hasApprovedDeliveries = false;

        if (isset($filters['delivery_order_id'])) {
            $selectedOrder = DeliveryOrder::query()->findOrFail($filters['delivery_order_id']);
            $approvedDeliveries = $selectedOrder->deliveries()
                ->where('status', Delivery::STATUS_APPROVED);
            $hasApprovedDeliveries = (clone $approvedDeliveries)->exists();
            $availableDeliveries = $approvedDeliveries
                ->whereDoesntHave('customerInvoiceLine')
                ->oldest('delivery_date')
                ->oldest('id')
                ->get();
        }

        return view('customer-invoices.create', [
            'orders' => $orders,
            'selectedOrder' => $selectedOrder,
            'availableDeliveries' => $availableDeliveries,
            'hasApprovedDeliveries' => $hasApprovedDeliveries,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'delivery_order_id' => ['required', 'integer', Rule::exists('delivery_orders', 'id')],
            'invoice_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'delivery_ids' => ['required', 'array', 'min:1', 'max:100'],
            'delivery_ids.*' => ['required', 'integer', 'distinct:strict', Rule::exists('deliveries', 'id')],
        ], [
            'delivery_ids.required' => 'Pilih setidaknya satu perjalanan yang sudah disetujui Keuangan untuk ditagihkan.',
            'delivery_ids.min' => 'Pilih setidaknya satu perjalanan yang sudah disetujui Keuangan untuk ditagihkan.',
            'delivery_ids.*.distinct' => 'Perjalanan yang sama tidak dapat dipilih lebih dari sekali.',
        ]);

        /** @var User $user */
        $user = $request->user();
        $invoice = DB::transaction(function () use ($validated, $user): CustomerInvoice {
            $order = DeliveryOrder::query()
                ->lockForUpdate()
                ->findOrFail($validated['delivery_order_id']);
            $deliveryIds = array_map('intval', $validated['delivery_ids']);
            $deliveries = Delivery::query()
                ->where('delivery_order_id', $order->id)
                ->whereIn('id', $deliveryIds)
                ->where('status', Delivery::STATUS_APPROVED)
                ->whereDoesntHave('customerInvoiceLine')
                ->lockForUpdate()
                ->oldest('delivery_date')
                ->oldest('id')
                ->get();

            if ($deliveries->count() !== count($deliveryIds)) {
                throw ValidationException::withMessages([
                    'delivery_ids' => 'Perjalanan harus sudah disetujui Keuangan, berasal dari pesanan yang dipilih, dan belum pernah ditagihkan.',
                ]);
            }

            $invoice = $order->customerInvoices()->create([
                'invoice_date' => $validated['invoice_date'],
                'created_by' => $user->id,
            ]);

            foreach ($deliveries as $delivery) {
                $invoice->lines()->create([
                    'delivery_id' => $delivery->id,
                    'delivery_date' => $delivery->delivery_date,
                    'vehicle_plate' => $delivery->vehicle_plate,
                    'driver_name' => $delivery->driver_name,
                    'billable_quantity' => $delivery->billable_quantity,
                    'quantity_unit' => $delivery->quantity_unit,
                    'unit_price' => $delivery->unit_price,
                    'amount' => $delivery->revenue_amount,
                    'ticket_reference' => $delivery->ticket_reference,
                ]);
            }

            $this->auditTrail->record(
                $user,
                'customer_invoice.created',
                $invoice,
                'Invoice pelanggan dibuat dari perjalanan yang disetujui Keuangan',
                [
                    'invoice_number' => ['old' => null, 'new' => $invoice->invoiceNumber()],
                    'delivery_order_id' => ['old' => null, 'new' => $order->id],
                    'delivery_ids' => ['old' => null, 'new' => $deliveries->modelKeys()],
                    'amount' => ['old' => null, 'new' => (int) $deliveries->sum('revenue_amount')],
                ],
            );

            return $invoice;
        });

        return redirect()->route('customer-invoices.show', $invoice)
            ->with('success', 'Invoice pelanggan berhasil dibuat.');
    }

    public function show(CustomerInvoice $customerInvoice): View
    {
        $invoice = $customerInvoice->load(['order', 'creator', 'lines', 'paymentAllocations']);
        $invoiceTotal = $invoice->totalAmount();
        $amountPaid = $invoice->amountPaid();
        $remainingAmount = $invoice->remainingAmount();
        $orderPayments = $invoice->order->payments()
            ->with('recorder')
            ->withSum('invoiceAllocations', 'amount')
            ->with(['invoiceAllocations' => fn ($query) => $query->where('customer_invoice_id', $invoice->id)])
            ->oldest('payment_date')
            ->oldest('id')
            ->paginate(10);

        $orderPayments->getCollection()->transform(function (DeliveryOrderPayment $payment) use (
            $invoiceTotal,
            $amountPaid,
        ): DeliveryOrderPayment {
            $allocatedToInvoice = (int) ($payment->invoiceAllocations->first()?->amount ?? 0);
            $totalAllocated = (int) ($payment->invoice_allocations_sum_amount ?? 0);
            $allocatedToOtherInvoices = $totalAllocated - $allocatedToInvoice;
            $allocatedToOtherPayments = $amountPaid - $allocatedToInvoice;
            $payment->setAttribute('allocated_to_invoice', $allocatedToInvoice);
            $payment->setAttribute('unallocated_amount', max(0, $payment->amount - $totalAllocated));
            $payment->setAttribute('max_allocatable_amount', min(
                max(0, $invoiceTotal - $allocatedToOtherPayments),
                max(0, $payment->amount - $allocatedToOtherInvoices),
            ));

            return $payment;
        });

        return view('customer-invoices.show', [
            'invoice' => $invoice,
            'invoiceTotal' => $invoiceTotal,
            'amountPaid' => $amountPaid,
            'remainingAmount' => $remainingAmount,
            'orderPayments' => $orderPayments,
        ]);
    }
}
