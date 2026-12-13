<?php

namespace App\Http\Controllers;

use App\Models\CustomerInvoice;
use App\Models\CustomerInvoicePayment;
use App\Models\DeliveryOrderPayment;
use App\Models\User;
use App\Services\AuditTrail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class CustomerInvoicePaymentController extends Controller
{
    public function __construct(private AuditTrail $auditTrail) {}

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
