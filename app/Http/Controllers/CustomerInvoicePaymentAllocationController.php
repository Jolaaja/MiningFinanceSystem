<?php

namespace App\Http\Controllers;

use App\Models\CustomerInvoice;
use App\Models\DeliveryOrder;
use App\Models\DeliveryOrderPayment;
use App\Models\User;
use App\Services\AuditTrail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CustomerInvoicePaymentAllocationController extends Controller
{
    public function __construct(private AuditTrail $auditTrail) {}

    public function update(
        Request $request,
        CustomerInvoice $customerInvoice,
        DeliveryOrderPayment $payment,
    ): RedirectResponse {
        $amountField = 'allocation_amount_'.$payment->id;
        $validated = $request->validate([
            $amountField => ['required', 'integer', 'min:0', 'max:999999999999999'],
        ], [
            $amountField.'.required' => 'Masukkan nominal alokasi pembayaran.',
            $amountField.'.integer' => 'Nominal alokasi harus berupa angka bulat.',
            $amountField.'.min' => 'Nominal alokasi tidak boleh kurang dari Rp0.',
            $amountField.'.max' => 'Nominal alokasi melebihi batas maksimum sistem.',
        ]);

        /** @var User $user */
        $user = $request->user();
        $newAmount = (int) $validated[$amountField];
        $changed = DB::transaction(function () use ($customerInvoice, $payment, $user, $newAmount, $amountField): bool {
            $order = DeliveryOrder::query()
                ->lockForUpdate()
                ->findOrFail($customerInvoice->delivery_order_id);
            $invoice = CustomerInvoice::query()
                ->lockForUpdate()
                ->findOrFail($customerInvoice->id);
            $lockedPayment = DeliveryOrderPayment::query()
                ->lockForUpdate()
                ->findOrFail($payment->id);

            abort_unless((int) $lockedPayment->delivery_order_id === (int) $order->id, 404);

            $allocation = $invoice->paymentAllocations()
                ->where('delivery_order_payment_id', $lockedPayment->id)
                ->lockForUpdate()
                ->first();
            $previousAmount = (int) ($allocation?->amount ?? 0);
            $invoiceTotal = (int) $invoice->lines()->sum('amount');
            $allocatedToOtherPayments = (int) $invoice->paymentAllocations()
                ->where('delivery_order_payment_id', '!=', $lockedPayment->id)
                ->sum('amount');
            $allocatedToOtherInvoices = (int) $lockedPayment->invoiceAllocations()
                ->where('customer_invoice_id', '!=', $invoice->id)
                ->sum('amount');
            $maximumAmount = min(
                max(0, $invoiceTotal - $allocatedToOtherPayments),
                max(0, $lockedPayment->amount - $allocatedToOtherInvoices),
            );

            if ($newAmount > $maximumAmount) {
                throw ValidationException::withMessages([
                    $amountField => 'Nominal alokasi melebihi sisa invoice atau saldo pembayaran yang belum dialokasikan.',
                ]);
            }

            if ($newAmount === $previousAmount) {
                return false;
            }

            if ($newAmount === 0) {
                $allocation?->delete();
            } else {
                $invoice->paymentAllocations()->updateOrCreate(
                    ['delivery_order_payment_id' => $lockedPayment->id],
                    [
                        'amount' => $newAmount,
                        'allocated_by' => $user->id,
                    ],
                );
            }

            $this->auditTrail->record(
                $user,
                'customer_invoice.payment_allocation_updated',
                $invoice,
                'Alokasi pembayaran invoice diperbarui',
                [
                    'delivery_order_payment_id' => [
                        'old' => $previousAmount > 0 ? $lockedPayment->id : null,
                        'new' => $newAmount > 0 ? $lockedPayment->id : null,
                    ],
                    'amount' => ['old' => $previousAmount, 'new' => $newAmount],
                ],
            );

            return true;
        });

        return redirect()->route('customer-invoices.show', $customerInvoice)
            ->with(
                'success',
                $changed
                    ? 'Alokasi pembayaran invoice berhasil diperbarui.'
                    : 'Alokasi pembayaran tidak berubah.',
            );
    }
}
