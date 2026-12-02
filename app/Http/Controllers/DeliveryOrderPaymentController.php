<?php

namespace App\Http\Controllers;

use App\Models\Delivery;
use App\Models\DeliveryOrder;
use App\Models\DeliveryOrderPayment;
use App\Models\User;
use App\Services\AuditTrail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DeliveryOrderPaymentController extends Controller
{
    public function __construct(private AuditTrail $auditTrail) {}

    public function store(Request $request, DeliveryOrder $deliveryOrder): RedirectResponse
    {
        $validated = $request->validate([
            'payment_date' => ['required', 'date', 'before_or_equal:today'],
            'amount' => ['required', 'integer', 'min:1', 'max:999999999999999'],
            'payment_reference' => ['nullable', 'string', 'max:255'],
        ]);

        /** @var User $user */
        $user = $request->user();
        DB::transaction(function () use ($deliveryOrder, $validated, $user): void {
            $order = DeliveryOrder::query()->lockForUpdate()->findOrFail($deliveryOrder->id);
            $approvedRevenue = (int) $order->deliveries()
                ->where('status', Delivery::STATUS_APPROVED)
                ->sum('revenue_amount');
            $receivedAmount = (int) $order->payments()->sum('amount');
            $remainingAmount = max(0, $approvedRevenue - $receivedAmount);

            if ($validated['amount'] > $remainingAmount) {
                throw ValidationException::withMessages([
                    'amount' => 'Pembayaran tidak boleh melebihi sisa tagihan pesanan.',
                ]);
            }

            $payment = DeliveryOrderPayment::query()->create([
                'delivery_order_id' => $order->id,
                'payment_date' => $validated['payment_date'],
                'amount' => $validated['amount'],
                'payment_reference' => filled($validated['payment_reference'] ?? null)
                    ? trim($validated['payment_reference'])
                    : null,
                'recorded_by' => $user->id,
            ]);

            $this->auditTrail->record(
                $user,
                'delivery_order.payment_recorded',
                $payment,
                'Penerimaan pembayaran pesanan dicatat',
                [
                    'delivery_order_id' => ['old' => null, 'new' => $order->id],
                    'payment_date' => ['old' => null, 'new' => $payment->payment_date->toDateString()],
                    'amount' => ['old' => null, 'new' => $payment->amount],
                    'payment_reference' => ['old' => null, 'new' => $payment->payment_reference],
                ],
            );
        });

        return redirect()->route('delivery-orders.show', $deliveryOrder)
            ->with('success', 'Penerimaan pembayaran berhasil dicatat.');
    }
}
