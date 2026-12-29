<?php

namespace App\Http\Controllers;

use App\Models\CustomerInvoice;
use App\Models\CustomerInvoicePayment;
use App\Models\DeliveryOrder;
use App\Models\DeliveryOrderPayment;
use App\Models\User;
use App\Services\AuditTrail;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class CustomerInvoicePaymentController extends Controller
{
    public function __construct(private AuditTrail $auditTrail) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            'customer' => ['nullable', 'string', 'max:255'],
            'method' => ['nullable', Rule::in([DeliveryOrderPayment::METHOD_TRANSFER, DeliveryOrderPayment::METHOD_CASH])],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        $paymentsQuery = CustomerInvoicePayment::query()
            ->with(['invoice', 'recorder'])
            ->when(isset($filters['date_from']), fn (Builder $query) => $query->whereDate('payment_date', '>=', $filters['date_from']))
            ->when(isset($filters['date_to']), fn (Builder $query) => $query->whereDate('payment_date', '<=', $filters['date_to']))
            ->when(isset($filters['method']), fn (Builder $query) => $query->where('payment_method', $filters['method']))
            ->when(isset($filters['customer']), fn (Builder $query) => $query->whereHas(
                'invoice',
                fn (Builder $invoiceQuery) => $invoiceQuery->where('customer_name', $filters['customer']),
            ))
            ->when(isset($filters['q']), function (Builder $query) use ($filters): void {
                $search = trim($filters['q']);
                if ($search !== '') {
                    $invoiceId = preg_match('/\AINV-(\d+)\z/i', $search, $matches) === 1
                        ? (int) $matches[1]
                        : null;
                    $query->where(function (Builder $searchQuery) use ($search, $invoiceId): void {
                        $pattern = '%'.$search.'%';
                        $searchQuery
                            ->where('payment_reference', 'like', $pattern)
                            ->orWhereHas('invoice', function (Builder $invoiceQuery) use ($pattern, $invoiceId): void {
                                $invoiceQuery
                                    ->where('customer_name', 'like', $pattern)
                                    ->orWhereRaw('CAST(id AS CHAR) LIKE ?', [$pattern]);

                                if ($invoiceId !== null) {
                                    $invoiceQuery->orWhereKey($invoiceId);
                                }
                            });
                    });
                }
            })
            ->latest('payment_date')
            ->latest('id');
        $payments = $paymentsQuery
            ->paginate(15, ['*'], 'manual_page')
            ->withQueryString();

        $orderPaymentsQuery = DeliveryOrderPayment::query()
            ->with(['order', 'recorder', 'invoiceAllocations.invoice'])
            ->when(isset($filters['date_from']), fn (Builder $query) => $query->whereDate('payment_date', '>=', $filters['date_from']))
            ->when(isset($filters['date_to']), fn (Builder $query) => $query->whereDate('payment_date', '<=', $filters['date_to']))
            ->when(isset($filters['method']), fn (Builder $query) => $query->where('payment_method', $filters['method']))
            ->when(isset($filters['customer']), fn (Builder $query) => $query->whereHas(
                'order',
                fn (Builder $orderQuery) => $orderQuery->where('customer_name', $filters['customer']),
            ))
            ->when(isset($filters['q']), function (Builder $query) use ($filters): void {
                $search = trim($filters['q']);
                if ($search !== '') {
                    $pattern = '%'.$search.'%';
                    $invoiceId = preg_match('/\AINV-(\d+)\z/i', $search, $matches) === 1
                        ? (int) $matches[1]
                        : null;

                    $query->where(function (Builder $searchQuery) use ($pattern, $invoiceId): void {
                        $searchQuery
                            ->where('payment_reference', 'like', $pattern)
                            ->orWhereRaw('CAST(id AS CHAR) LIKE ?', [$pattern])
                            ->orWhereHas('order', fn (Builder $orderQuery) => $orderQuery
                                ->where('customer_name', 'like', $pattern)
                                ->orWhereRaw('CAST(id AS CHAR) LIKE ?', [$pattern]));

                        if ($invoiceId !== null) {
                            $searchQuery->orWhereHas(
                                'invoiceAllocations.invoice',
                                fn (Builder $invoiceQuery) => $invoiceQuery->whereKey($invoiceId),
                            );
                        }
                    });
                }
            })
            ->latest('payment_date')
            ->latest('id');
        $orderPayments = $orderPaymentsQuery
            ->paginate(15, ['*'], 'order_page')
            ->withQueryString();

        $customers = CustomerInvoice::query()
            ->whereNotNull('customer_name')
            ->distinct()
            ->orderBy('customer_name')
            ->pluck('customer_name')
            ->merge(
                DeliveryOrder::query()
                    ->whereNotNull('customer_name')
                    ->distinct()
                    ->orderBy('customer_name')
                    ->pluck('customer_name'),
            )
            ->unique()
            ->sort()
            ->values();

        return view('customer-payments.index', [
            'payments' => $payments,
            'orderPayments' => $orderPayments,
            'filters' => $filters,
            'customers' => $customers,
            'paymentSummary' => [
                'count' => CustomerInvoicePayment::query()->count() + DeliveryOrderPayment::query()->count(),
                'total' => CustomerInvoicePayment::query()->sum('amount') + DeliveryOrderPayment::query()->sum('amount'),
                'transfer' => CustomerInvoicePayment::query()->where('payment_method', DeliveryOrderPayment::METHOD_TRANSFER)->sum('amount')
                    + DeliveryOrderPayment::query()->where('payment_method', DeliveryOrderPayment::METHOD_TRANSFER)->sum('amount'),
                'cash' => CustomerInvoicePayment::query()->where('payment_method', DeliveryOrderPayment::METHOD_CASH)->sum('amount')
                    + DeliveryOrderPayment::query()->where('payment_method', DeliveryOrderPayment::METHOD_CASH)->sum('amount'),
            ],
            'hasFilters' => collect($filters)->contains(fn (mixed $value): bool => $value !== null && $value !== ''),
        ]);
    }

    public function create(Request $request): View
    {
        $selectedInvoiceId = $request->integer('invoice');
        $invoices = CustomerInvoice::query()
            ->whereNull('delivery_order_id')
            ->withSum('lines', 'amount')
            ->withSum('paymentAllocations', 'amount')
            ->withSum('manualPayments', 'amount')
            ->latest('invoice_date')
            ->latest('id')
            ->get()
            ->filter(fn (CustomerInvoice $invoice): bool => $invoice->remainingAmount() > 0);

        $selectedInvoice = $selectedInvoiceId > 0
            ? $invoices->first(fn (CustomerInvoice $invoice): bool => $invoice->id === $selectedInvoiceId)
            : null;

        return view('customer-payments.create', [
            'invoices' => $invoices,
            'selectedInvoice' => $selectedInvoice,
        ]);
    }

    public function show(CustomerInvoicePayment $payment): View
    {
        $payment->load(['invoice.lines', 'recorder']);

        return view('customer-payments.show', ['payment' => $payment]);
    }

    public function storeGeneral(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'customer_invoice_id' => ['required', 'integer', Rule::exists('customer_invoices', 'id')],
            'payment_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'amount' => ['required', 'integer', 'min:1', 'max:999999999999'],
            'payment_method' => ['required', Rule::in([
                DeliveryOrderPayment::METHOD_TRANSFER,
                DeliveryOrderPayment::METHOD_CASH,
            ])],
            'payment_reference' => ['nullable', 'string', 'max:255'],
            'payment_evidence' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        $invoice = CustomerInvoice::query()->findOrFail($validated['customer_invoice_id']);

        if ($invoice->delivery_order_id !== null) {
            throw ValidationException::withMessages([
                'customer_invoice_id' => 'Invoice berbasis pesanan dialokasikan dari penerimaan pesanan.',
            ]);
        }

        $request->merge([
            'amount' => (int) $validated['amount'],
            'payment_date' => $validated['payment_date'],
            'payment_method' => $validated['payment_method'],
            'payment_reference' => $validated['payment_reference'] ?? null,
        ]);

        return $this->store($request, $invoice);
    }

    public function store(Request $request, CustomerInvoice $customerInvoice): RedirectResponse
    {
        $validated = $request->validate([
            'payment_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'amount' => ['required', 'integer', 'min:1', 'max:999999999999'],
            'payment_method' => ['required', Rule::in([
                DeliveryOrderPayment::METHOD_TRANSFER,
                DeliveryOrderPayment::METHOD_CASH,
            ])],
            'payment_reference' => ['nullable', 'string', 'max:255'],
            'payment_evidence' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ], [
            'payment_date.required' => 'Tanggal pembayaran wajib diisi.',
            'payment_date.date_format' => 'Tanggal pembayaran tidak valid.',
            'payment_date.before_or_equal' => 'Tanggal pembayaran tidak boleh di masa depan.',
            'amount.required' => 'Jumlah pembayaran wajib diisi.',
            'amount.integer' => 'Jumlah pembayaran harus berupa angka bulat.',
            'amount.min' => 'Jumlah pembayaran minimal Rp1.',
            'payment_method.required' => 'Pilih metode pembayaran.',
            'payment_method.in' => 'Metode pembayaran harus Transfer atau Tunai.',
            'payment_evidence.required' => 'Foto bukti pembayaran wajib diunggah.',
            'payment_evidence.image' => 'Bukti pembayaran harus berupa foto.',
            'payment_evidence.mimes' => 'Bukti pembayaran harus berupa JPG, PNG, atau WebP.',
            'payment_evidence.max' => 'Ukuran bukti pembayaran maksimal 5 MB.',
        ]);

        /** @var User $user */
        $user = $request->user();
        $storedEvidencePath = null;

        try {
            $payment = DB::transaction(function () use (
                $customerInvoice,
                $validated,
                $request,
                $user,
                &$storedEvidencePath,
            ): CustomerInvoicePayment {
                $invoice = CustomerInvoice::query()
                    ->lockForUpdate()
                    ->findOrFail($customerInvoice->id);

                if ($invoice->delivery_order_id !== null) {
                    abort(409, 'Pembayaran invoice berbasis pesanan harus dicatat pada pesanan lalu dialokasikan ke invoice.');
                }

                $invoiceTotal = (int) $invoice->lines()->sum('amount');
                $amountPaid = (int) $invoice->paymentAllocations()->sum('amount')
                    + (int) $invoice->manualPayments()->sum('amount');
                $remainingAmount = max(0, $invoiceTotal - $amountPaid);

                if ((int) $validated['amount'] > $remainingAmount) {
                    throw ValidationException::withMessages([
                        'amount' => 'Pembayaran melebihi sisa piutang invoice.',
                    ]);
                }

                $storedPath = $request->file('payment_evidence')->store(
                    'customer-invoice-payments/'.$invoice->id,
                    'local',
                );
                if (! is_string($storedPath)) {
                    throw new RuntimeException('Bukti pembayaran invoice gagal disimpan.');
                }
                $storedEvidencePath = $storedPath;

                $payment = $invoice->manualPayments()->create([
                    'payment_date' => $validated['payment_date'],
                    'amount' => $validated['amount'],
                    'payment_method' => $validated['payment_method'],
                    'payment_reference' => filled($validated['payment_reference'] ?? null)
                        ? trim($validated['payment_reference'])
                        : null,
                    'payment_evidence_path' => $storedEvidencePath,
                    'recorded_by' => $user->id,
                ]);

                $this->auditTrail->record(
                    $user,
                    'customer_invoice.payment_recorded',
                    $payment,
                    'Pembayaran invoice manual dicatat',
                    [
                        'customer_invoice_id' => ['old' => null, 'new' => $invoice->id],
                        'payment_date' => ['old' => null, 'new' => $payment->payment_date->toDateString()],
                        'amount' => ['old' => null, 'new' => $payment->amount],
                        'payment_method' => ['old' => null, 'new' => $payment->payment_method],
                        'payment_evidence_attached' => ['old' => false, 'new' => true],
                    ],
                );

                return $payment;
            });
        } catch (\Throwable $exception) {
            if (
                $storedEvidencePath !== null
                && ! Storage::disk('local')->delete($storedEvidencePath)
            ) {
                report(new RuntimeException('Bukti pembayaran invoice gagal dibersihkan setelah transaksi dibatalkan.'));
            }

            throw $exception;
        }

        return redirect()->route('customer-invoices.show', $customerInvoice)
            ->with('success', 'Pembayaran invoice berhasil dicatat.');
    }

    public function evidence(
        Request $request,
        CustomerInvoice $customerInvoice,
        CustomerInvoicePayment $payment,
    ): BinaryFileResponse {
        $evidencePath = $payment->payment_evidence_path;
        abort_unless((int) $payment->customer_invoice_id === (int) $customerInvoice->id, 404);
        abort_unless($request->user()->can('manage-customer-invoices'), 404);
        abort_unless(str_starts_with($evidencePath, 'customer-invoice-payments/'.$customerInvoice->id.'/'), 404);

        $disk = Storage::disk('local');
        abort_unless($disk->exists($evidencePath), 404);

        return response()->file($disk->path($evidencePath), [
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
