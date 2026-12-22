<?php

namespace App\Http\Controllers;

use App\Models\CustomerInvoice;
use App\Models\Delivery;
use App\Models\DeliveryOrder;
use App\Models\DeliveryOrderPayment;
use App\Models\User;
use App\Models\VehicleRate;
use App\Models\VehicleVisit;
use App\Services\AuditTrail;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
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
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            'customer' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', Rule::in(['unpaid', 'partial', 'paid'])],
            'sort' => ['nullable', Rule::in(['newest', 'oldest', 'amount_desc', 'amount_asc'])],
        ]);
        $search = trim($filters['q'] ?? '');
        $status = $filters['status'] ?? null;
        $customer = trim($filters['customer'] ?? '');
        $sort = $filters['sort'] ?? 'newest';

        $invoicesQuery = CustomerInvoice::query()
            ->with('order')
            ->withCount('lines')
            ->withExists(['lines as is_vehicle_invoice' => fn (Builder $query) => $query->whereNotNull('vehicle_visit_id')])
            ->withSum('lines', 'amount')
            ->withSum('paymentAllocations', 'amount')
            ->withSum('manualPayments', 'amount')
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $searchQuery) use ($search): void {
                    $pattern = '%'.$search.'%';
                    $searchQuery
                        ->where('customer_name', 'like', $pattern)
                        ->orWhereHas(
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
            ->when($customer !== '', fn (Builder $query) => $query->where(function (Builder $customerQuery) use ($customer): void {
                $customerQuery
                    ->where('customer_name', $customer)
                    ->orWhereHas('order', fn (Builder $orderQuery) => $orderQuery->where('customer_name', $customer));
            }))
            ->when(isset($filters['date_from']), fn (Builder $query) => $query->whereDate('invoice_date', '>=', $filters['date_from']))
            ->when(isset($filters['date_to']), fn (Builder $query) => $query->whereDate('invoice_date', '<=', $filters['date_to']))
            ->when($status !== null, fn (Builder $query) => $this->applyPaymentStatus($query, $status));

        $invoices = match ($sort) {
            'oldest' => $invoicesQuery->oldest('invoice_date')->oldest('id'),
            'amount_desc' => $invoicesQuery->orderByDesc(
                DB::raw('(SELECT COALESCE(SUM(amount), 0) FROM customer_invoice_lines WHERE customer_invoice_id = customer_invoices.id)')
            )->latest('id'),
            'amount_asc' => $invoicesQuery->orderBy(
                DB::raw('(SELECT COALESCE(SUM(amount), 0) FROM customer_invoice_lines WHERE customer_invoice_id = customer_invoices.id)')
            )->latest('id'),
            default => $invoicesQuery->latest('invoice_date')->latest('id'),
        };

        $invoices = $invoices
            ->paginate(15)
            ->withQueryString();

        $customers = CustomerInvoice::query()
            ->whereNotNull('customer_name')
            ->distinct()
            ->orderBy('customer_name')
            ->pluck('customer_name')
            ->merge(DeliveryOrder::query()->distinct()->orderBy('customer_name')->pluck('customer_name'))
            ->filter()
            ->unique()
            ->sort()
            ->values();

        $allInvoices = CustomerInvoice::query()->with('lines')->with('paymentAllocations')->with('manualPayments')->get();
        $invoiceSummary = [
            'count' => $allInvoices->count(),
            'total' => $allInvoices->sum(fn (CustomerInvoice $invoice): int => $invoice->totalAmount()),
            'paid' => $allInvoices->sum(fn (CustomerInvoice $invoice): int => $invoice->amountPaid()),
            'unpaid' => $allInvoices->sum(fn (CustomerInvoice $invoice): int => $invoice->remainingAmount()),
        ];

        return view('customer-invoices.index', [
            'invoices' => $invoices,
            'filters' => $filters,
            'customers' => $customers,
            'invoiceSummary' => $invoiceSummary,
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
                ->withSum('paymentAllocations', 'amount')
                ->withSum('manualPayments', 'amount'),
            $status,
        )->count();
    }

    private function applyPaymentStatus(Builder $query, string $status): Builder
    {
        $paidAmount = '((SELECT COALESCE(SUM(amount), 0) FROM customer_invoice_payment_allocations WHERE customer_invoice_id = customer_invoices.id)
            + (SELECT COALESCE(SUM(amount), 0) FROM customer_invoice_payments WHERE customer_invoice_id = customer_invoices.id))';

        return match ($status) {
            'unpaid' => $query->whereRaw($paidAmount.' = 0'),
            'partial' => $query->whereRaw(
                $paidAmount.' > 0
                AND '.$paidAmount.'
                    < (SELECT COALESCE(SUM(amount), 0) FROM customer_invoice_lines WHERE customer_invoice_id = customer_invoices.id)',
            ),
            'paid' => $query->whereRaw(
                '(SELECT COALESCE(SUM(amount), 0) FROM customer_invoice_lines WHERE customer_invoice_id = customer_invoices.id) > 0
                AND '.$paidAmount.'
                    >= (SELECT COALESCE(SUM(amount), 0) FROM customer_invoice_lines WHERE customer_invoice_id = customer_invoices.id)',
            ),
            default => $query,
        };
    }

    public function create(Request $request): View
    {
        $filters = $request->validate([
            'delivery_order_id' => ['nullable', 'integer', Rule::exists('delivery_orders', 'id')],
            'source' => ['nullable', Rule::in(['order', 'manual', 'vehicle'])],
            'vehicle_customer' => ['nullable', 'string', 'max:255'],
            'vehicle_transaction_date' => ['nullable', 'date', 'before_or_equal:today'],
        ]);
        $source = $filters['source'] ?? 'order';

        $vehicleCustomers = VehicleVisit::query()
            ->whereNotNull('departed_at')
            ->whereDoesntHave('customerInvoiceLine')
            ->select('customer_name')
            ->distinct()
            ->orderBy('customer_name')
            ->pluck('customer_name');
        $vehiclePreview = collect();
        $vehiclePreviewTotal = 0;
        $vehicleCustomer = trim($filters['vehicle_customer'] ?? '');
        $vehicleTransactionDate = $filters['vehicle_transaction_date'] ?? today()->toDateString();

        if ($source === 'vehicle' && $vehicleCustomer !== '' && isset($filters['vehicle_transaction_date'])) {
            $vehicleVisits = VehicleVisit::query()
                ->where('customer_name', $vehicleCustomer)
                ->whereDate('arrived_at', $vehicleTransactionDate)
                ->whereNotNull('departed_at')
                ->whereDoesntHave('customerInvoiceLine')
                ->get();

            foreach (VehicleVisit::vehicleTypes() as $type => $label) {
                $visits = $vehicleVisits->where('vehicle_type', $type);
                if ($visits->isEmpty()) {
                    continue;
                }

                $rate = VehicleRate::query()
                    ->where('customer_name', '*')
                    ->where('vehicle_type', $type)
                    ->whereDate('effective_from', '<=', $vehicleTransactionDate)
                    ->latest('effective_from')
                    ->latest('id')
                    ->first();
                if ($rate === null) {
                    continue;
                }

                $count = $visits->count();
                $amount = $count * $rate->rate;
                $vehiclePreview->push([
                    'vehicle_type' => $type,
                    'label' => $label,
                    'count' => $count,
                    'unit_rate' => $rate->rate,
                    'amount' => $amount,
                    'visits' => $visits,
                ]);
                $vehiclePreviewTotal += $amount;
            }
        }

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
            'source' => $source,
            'vehicleCustomers' => $vehicleCustomers,
            'vehicleCustomer' => $vehicleCustomer,
            'vehicleTransactionDate' => $vehicleTransactionDate,
            'vehiclePreview' => $vehiclePreview,
            'vehiclePreviewTotal' => $vehiclePreviewTotal,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $source = $request->validate([
            'source' => ['nullable', Rule::in(['order', 'manual', 'vehicle'])],
        ])['source'] ?? 'order';

        if ($source === 'manual') {
            return $this->storeManualInvoice($request);
        }

        if ($source === 'vehicle') {
            return $this->storeVehicleInvoice($request);
        }

        $validated = $request->validate([
            'delivery_order_id' => ['required', 'integer', Rule::exists('delivery_orders', 'id')],
            'invoice_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'paper_size' => ['nullable', Rule::in(CustomerInvoice::PAPER_SIZES)],
            'recipient_label' => ['nullable', Rule::in(array_keys(CustomerInvoice::RECIPIENT_LABELS))],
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
                'paper_size' => $validated['paper_size'] ?? CustomerInvoice::PAPER_SIZE_A4,
                'recipient_label' => $validated['recipient_label'] ?? CustomerInvoice::DEFAULT_RECIPIENT_LABEL,
                'customer_name' => $order->customer_name,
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
                    'paper_size' => ['old' => null, 'new' => $invoice->paper_size],
                    'recipient_label' => ['old' => null, 'new' => $invoice->recipient_label],
                    'delivery_ids' => ['old' => null, 'new' => $deliveries->modelKeys()],
                    'amount' => ['old' => null, 'new' => (int) $deliveries->sum('revenue_amount')],
                ],
            );

            return $invoice;
        });

        return redirect()->route('customer-invoices.show', $invoice)
            ->with('success', 'Invoice pelanggan berhasil dibuat.');
    }

    private function storeVehicleInvoice(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'vehicle_customer' => ['required', 'string', 'max:255'],
            'vehicle_transaction_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'due_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:vehicle_transaction_date'],
            'paper_size' => ['nullable', Rule::in(CustomerInvoice::PAPER_SIZES)],
            'recipient_label' => ['nullable', Rule::in(array_keys(CustomerInvoice::RECIPIENT_LABELS))],
        ], [
            'vehicle_customer.required' => 'Pilih pelanggan untuk invoice operasional.',
            'vehicle_transaction_date.required' => 'Pilih tanggal transaksi operasional.',
            'due_date.after_or_equal' => 'Jatuh tempo tidak boleh sebelum tanggal transaksi.',
        ]);

        $customerName = trim($validated['vehicle_customer']);
        $transactionDate = $validated['vehicle_transaction_date'];

        /** @var User $user */
        $user = $request->user();
        $invoice = DB::transaction(function () use ($validated, $customerName, $transactionDate, $user): CustomerInvoice {
            $visits = VehicleVisit::query()
                ->where('customer_name', $customerName)
                ->whereDate('arrived_at', $transactionDate)
                ->whereNotNull('departed_at')
                ->whereDoesntHave('customerInvoiceLine')
                ->lockForUpdate()
                ->get();

            if ($visits->isEmpty()) {
                throw ValidationException::withMessages([
                    'vehicle_transaction_date' => 'Tidak ada transaksi kendaraan selesai yang belum ditagihkan untuk pelanggan dan tanggal tersebut.',
                ]);
            }

            $preparedLines = [];
            $invoiceTotal = 0;
            foreach ($visits as $visit) {
                $rate = VehicleRate::query()
                    ->where('customer_name', '*')
                    ->where('vehicle_type', $visit->vehicle_type)
                    ->whereDate('effective_from', '<=', $transactionDate)
                    ->latest('effective_from')
                    ->latest('id')
                    ->lockForUpdate()
                    ->first();

                if ($rate === null) {
                    throw ValidationException::withMessages([
                        'vehicle_transaction_date' => 'Tarif '.(VehicleVisit::vehicleTypes()[$visit->vehicle_type] ?? $visit->vehicle_type).' belum tersedia pada tanggal tersebut.',
                    ]);
                }

                $invoiceTotal += $rate->rate;
                $preparedLines[] = [
                    'vehicle_visit_id' => $visit->id,
                    'delivery_date' => $visit->arrived_at->toDateString(),
                    'vehicle_plate' => $visit->plate_number,
                    'description' => (VehicleVisit::vehicleTypes()[$visit->vehicle_type] ?? $visit->vehicle_type).' · '.$visit->plate_number,
                    'billable_quantity' => 1,
                    'quantity_unit' => 'unit',
                    'unit_price' => $rate->rate,
                    'amount' => $rate->rate,
                    'ticket_reference' => $visit->visit_number,
                ];
            }

            $invoice = CustomerInvoice::query()->create([
                'delivery_order_id' => null,
                'invoice_date' => $transactionDate,
                'due_date' => $validated['due_date'] ?? Carbon::parse($transactionDate)->addDays(14)->toDateString(),
                'paper_size' => $validated['paper_size'] ?? CustomerInvoice::PAPER_SIZE_A4,
                'recipient_label' => $validated['recipient_label'] ?? CustomerInvoice::DEFAULT_RECIPIENT_LABEL,
                'customer_name' => $customerName,
                'created_by' => $user->id,
            ]);

            foreach ($preparedLines as $line) {
                $invoice->lines()->create($line);
            }

            $this->auditTrail->record(
                $user,
                'customer_invoice.created',
                $invoice,
                'Invoice pelanggan dibuat otomatis dari transaksi kendaraan DT/CD',
                [
                    'invoice_number' => ['old' => null, 'new' => $invoice->invoiceNumber()],
                    'source' => ['old' => null, 'new' => 'vehicle'],
                    'customer_name' => ['old' => null, 'new' => $customerName],
                    'vehicle_transaction_date' => ['old' => null, 'new' => $transactionDate],
                    'vehicle_visit_ids' => ['old' => null, 'new' => $visits->modelKeys()],
                    'amount' => ['old' => null, 'new' => $invoiceTotal],
                ],
            );

            return $invoice;
        });

        return redirect()->route('customer-invoices.show', $invoice)
            ->with('success', 'Invoice dari transaksi DT/CD berhasil diterbitkan.');
    }

    private function storeManualInvoice(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'invoice_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'due_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:invoice_date'],
            'paper_size' => ['nullable', Rule::in(CustomerInvoice::PAPER_SIZES)],
            'recipient_label' => ['nullable', Rule::in(array_keys(CustomerInvoice::RECIPIENT_LABELS))],
            'customer_name' => ['required', 'string', 'max:255'],
            'customer_address' => ['nullable', 'string', 'max:2000'],
            'customer_email' => ['nullable', 'email', 'max:255'],
            'customer_phone' => ['nullable', 'string', 'max:32'],
            'customer_reference' => ['nullable', 'string', 'max:100'],
            'payment_terms' => ['nullable', 'string', 'max:1000'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*' => ['required', 'array:description,quantity,unit,unit_price'],
            'items.*.description' => ['required', 'string', 'max:255'],
            'items.*.quantity' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:999999.99'],
            'items.*.unit' => ['nullable', 'string', 'max:16'],
            'items.*.unit_price' => ['required', 'integer', 'min:1', 'max:999999999'],
        ], [
            'invoice_date.required' => 'Tanggal invoice wajib diisi.',
            'invoice_date.date_format' => 'Tanggal invoice tidak valid.',
            'invoice_date.before_or_equal' => 'Tanggal invoice tidak boleh di masa depan.',
            'due_date.after_or_equal' => 'Jatuh tempo tidak boleh sebelum tanggal invoice.',
            'customer_name.required' => 'Nama pelanggan wajib diisi.',
            'customer_name.max' => 'Nama pelanggan maksimal 255 karakter.',
            'items.required' => 'Tambahkan setidaknya satu rincian barang atau jasa.',
            'items.min' => 'Tambahkan setidaknya satu rincian barang atau jasa.',
            'items.max' => 'Invoice maksimal memuat 100 rincian.',
            'items.*.description.required' => 'Uraian barang atau jasa wajib diisi.',
            'items.*.quantity.required' => 'Jumlah wajib diisi.',
            'items.*.quantity.numeric' => 'Jumlah harus berupa angka.',
            'items.*.quantity.decimal' => 'Jumlah hanya boleh memiliki maksimal dua angka desimal.',
            'items.*.quantity.min' => 'Jumlah minimal 0,01.',
            'items.*.quantity.max' => 'Jumlah melebihi batas maksimum sistem.',
            'items.*.unit_price.required' => 'Harga satuan wajib diisi.',
            'items.*.unit_price.integer' => 'Harga satuan harus berupa angka bulat.',
            'items.*.unit_price.min' => 'Harga satuan minimal Rp1.',
            'items.*.unit_price.max' => 'Harga satuan melebihi batas maksimum sistem.',
        ]);

        $preparedLines = [];
        $invoiceTotal = 0;
        foreach ($validated['items'] as $index => $item) {
            $quantityHundredths = (int) round((float) $item['quantity'] * 100);
            $unitPrice = (int) $item['unit_price'];
            $lineAmount = intdiv(($quantityHundredths * $unitPrice) + 50, 100);

            if ($lineAmount < 1) {
                throw ValidationException::withMessages([
                    "items.{$index}.unit_price" => 'Jumlah dikalikan harga satuan harus menghasilkan minimal Rp1.',
                ]);
            }

            $invoiceTotal += $lineAmount;
            if ($invoiceTotal > 999999999999) {
                throw ValidationException::withMessages([
                    'items' => 'Total invoice melebihi batas maksimum sistem, yaitu Rp999.999.999.999.',
                ]);
            }

            $preparedLines[] = [
                'description' => trim($item['description']),
                'billable_quantity' => number_format($quantityHundredths / 100, 2, '.', ''),
                'quantity_unit' => filled($item['unit'] ?? null) ? trim($item['unit']) : 'unit',
                'unit_price' => $unitPrice,
                'amount' => $lineAmount,
            ];
        }

        /** @var User $user */
        $user = $request->user();
        $invoice = DB::transaction(function () use ($validated, $preparedLines, $invoiceTotal, $user): CustomerInvoice {
            $invoice = CustomerInvoice::query()->create([
                'delivery_order_id' => null,
                'invoice_date' => $validated['invoice_date'],
                'due_date' => $validated['due_date'] ?? null,
                'paper_size' => $validated['paper_size'] ?? CustomerInvoice::PAPER_SIZE_A4,
                'recipient_label' => $validated['recipient_label'] ?? CustomerInvoice::DEFAULT_RECIPIENT_LABEL,
                'customer_name' => trim($validated['customer_name']),
                'customer_address' => filled($validated['customer_address'] ?? null)
                    ? trim($validated['customer_address'])
                    : null,
                'customer_email' => filled($validated['customer_email'] ?? null)
                    ? trim($validated['customer_email'])
                    : null,
                'customer_phone' => filled($validated['customer_phone'] ?? null)
                    ? trim($validated['customer_phone'])
                    : null,
                'customer_reference' => filled($validated['customer_reference'] ?? null)
                    ? trim($validated['customer_reference'])
                    : null,
                'payment_terms' => filled($validated['payment_terms'] ?? null)
                    ? trim($validated['payment_terms'])
                    : null,
                'notes' => filled($validated['notes'] ?? null)
                    ? trim($validated['notes'])
                    : null,
                'created_by' => $user->id,
            ]);

            foreach ($preparedLines as $line) {
                $invoice->lines()->create($line);
            }

            $this->auditTrail->record(
                $user,
                'customer_invoice.created',
                $invoice,
                'Invoice pelanggan manual dibuat',
                [
                    'invoice_number' => ['old' => null, 'new' => $invoice->invoiceNumber()],
                    'source' => ['old' => null, 'new' => 'manual'],
                    'paper_size' => ['old' => null, 'new' => $invoice->paper_size],
                    'recipient_label' => ['old' => null, 'new' => $invoice->recipient_label],
                    'customer_name' => ['old' => null, 'new' => $invoice->customer_name],
                    'line_count' => ['old' => null, 'new' => count($preparedLines)],
                    'amount' => ['old' => null, 'new' => $invoiceTotal],
                ],
            );

            return $invoice;
        });

        return redirect()->route('customer-invoices.show', $invoice)
            ->with('success', 'Invoice pelanggan manual berhasil dibuat.');
    }

    public function show(CustomerInvoice $customerInvoice): View
    {
        $invoice = $customerInvoice->load([
            'order',
            'creator',
            'lines',
            'paymentAllocations',
            'manualPayments.recorder',
        ]);
        $invoiceTotal = $invoice->totalAmount();
        $amountPaid = $invoice->amountPaid();
        $remainingAmount = $invoice->remainingAmount();
        $orderPayments = collect();
        if ($invoice->order !== null) {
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
        }

        $vehicleLineGroups = collect();
        $vehicleLines = $invoice->lines->whereNotNull('vehicle_visit_id');
        if ($vehicleLines->isNotEmpty()) {
            $vehicleLineGroups = $vehicleLines
                ->groupBy(function ($line): string {
                    return mb_substr((string) $line->description, 0, (int) mb_strpos((string) $line->description, ' ·') ?: 2);
                })
                ->map(function ($lines): array {
                    $firstLine = $lines->first();

                    return [
                        'label' => mb_substr((string) $firstLine->description, 0, (int) mb_strpos((string) $firstLine->description, ' ·') ?: 2),
                        'quantity' => $lines->count(),
                        'unit_price' => (int) $lines->first()->unit_price,
                        'amount' => (int) $lines->sum('amount'),
                        'vehicle_plates' => $lines->pluck('vehicle_plate')->filter()->implode(', '),
                        'date' => $firstLine->delivery_date,
                    ];
                });
        }

        return view('customer-invoices.show', [
            'invoice' => $invoice,
            'invoiceTotal' => $invoiceTotal,
            'amountPaid' => $amountPaid,
            'remainingAmount' => $remainingAmount,
            'orderPayments' => $orderPayments,
            'vehicleLineGroups' => $vehicleLineGroups,
        ]);
    }
}
