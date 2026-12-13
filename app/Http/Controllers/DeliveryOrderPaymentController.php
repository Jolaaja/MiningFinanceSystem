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
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class DeliveryOrderPaymentController extends Controller
{
    public function __construct(private AuditTrail $auditTrail) {}

    public function store(Request $request, DeliveryOrder $deliveryOrder): RedirectResponse
    {
        $validated = $request->validate([
            'payment_date' => ['required', 'date', 'before_or_equal:today'],
            'amount' => ['required', 'integer', 'min:1', 'max:999999999999999'],
            'payment_method' => ['required', Rule::in([
                DeliveryOrderPayment::METHOD_TRANSFER,
                DeliveryOrderPayment::METHOD_CASH,
            ])],
            'payment_evidence' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ], [
            'payment_evidence.required' => 'Foto bukti pembayaran wajib diunggah.',
            'payment_method.required' => 'Pilih metode pembayaran.',
            'payment_method.in' => 'Metode pembayaran harus Transfer atau Tunai.',
        ]);

        /** @var User $user */
        $user = $request->user();
        $storedEvidencePath = null;

        try {
            DB::transaction(function () use ($deliveryOrder, $validated, $user, $request, &$storedEvidencePath): void {
                $order = DeliveryOrder::query()->lockForUpdate()->findOrFail($deliveryOrder->id);
                $recognizedValue = (int) $order->deliveries()
                    ->where('status', Delivery::STATUS_APPROVED)
                    ->sum('revenue_amount');
                $receivedAmount = (int) $order->payments()->sum('amount');
                $remainingAmount = $order->remainingCollectionAmount($recognizedValue, $receivedAmount);

                if ($validated['amount'] > $remainingAmount) {
                    throw ValidationException::withMessages([
                        'amount' => 'Pembayaran melebihi DP yang disepakati atau nilai perjalanan yang sudah disetujui Keuangan.',
                    ]);
                }

                $storedPath = $request->file('payment_evidence')->store(
                    'delivery-order-payments/'.$order->id,
                    'local',
                );
                if (! is_string($storedPath)) {
                    throw new RuntimeException('Bukti pembayaran pesanan gagal disimpan.');
                }
                $storedEvidencePath = $storedPath;

                $payment = DeliveryOrderPayment::query()->create([
                    'delivery_order_id' => $order->id,
                    'payment_date' => $validated['payment_date'],
                    'amount' => $validated['amount'],
                    'payment_method' => $validated['payment_method'],
                    'payment_evidence_path' => $storedEvidencePath,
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
                        'payment_method' => ['old' => null, 'new' => $payment->payment_method],
                        'payment_evidence_attached' => ['old' => false, 'new' => true],
                    ],
                );
            });
        } catch (\Throwable $exception) {
            if (
                $storedEvidencePath !== null
                && ! Storage::disk('local')->delete($storedEvidencePath)
            ) {
                report(new RuntimeException('Bukti pembayaran pesanan gagal dibersihkan setelah transaksi dibatalkan.'));
            }

            throw $exception;
        }

        return redirect()->route('delivery-orders.show', $deliveryOrder)
            ->with('success', 'Penerimaan pembayaran berhasil dicatat.');
    }

    public function evidence(Request $request, DeliveryOrderPayment $payment): BinaryFileResponse
    {
        $evidencePath = $payment->payment_evidence_path;
        abort_if($evidencePath === null, 404);
        abort_unless(
            $request->user()->can('manage-customer-payments')
            || $request->user()->can('view-business-reports'),
            404,
        );
        abort_unless(str_starts_with($evidencePath, 'delivery-order-payments/'.$payment->delivery_order_id.'/'), 404);

        $disk = Storage::disk('local');
        abort_unless($disk->exists($evidencePath), 404);

        return response()->file($disk->path($evidencePath), [
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
