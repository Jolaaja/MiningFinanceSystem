@extends('layouts.app')

@section('title', 'Rincian pesanan')
@section('heading', 'Rincian pesanan')

@section('content')
    <div class="page-intro page-intro-between">
        <div>
            <p class="eyebrow">{{ $order->orderNumber() }}</p>
            <h2>{{ $order->customer_name }}</h2>
            <p class="muted">{{ $order->material_name }} · {{ $order->order_date->translatedFormat('d M Y') }}@if ($order->destination) · {{ $order->destination }}@endif</p>
        </div>
        <div class="action-row">
            <a class="button button-secondary" href="{{ route('delivery-orders.index') }}">← Semua pesanan</a>
            @if ($remainingQuantity > 0 && $canStartDelivery)
                @can('submit-deliveries')
                    <a class="button button-primary" href="{{ route('deliveries.create', ['delivery_order_id' => $order->id]) }}">＋ Catat perjalanan</a>
                @endcan
            @endif
        </div>
    </div>

    <section class="stat-grid" aria-label="Ringkasan pesanan">
        <article class="stat-card">
            <div class="stat-label">Jumlah pesanan</div>
            <div class="stat-value">{{ number_format((float) $order->ordered_quantity, 2, ',', '.') }} <span class="stat-unit">{{ $order->unitLabel() }}</span></div>
            <div class="stat-note">Batas sesuai kesepakatan</div>
        </article>
        <article class="stat-card">
            <div class="stat-label">Jumlah ditagihkan</div>
            <div class="stat-value">{{ number_format($approvedQuantity, 2, ',', '.') }} <span class="stat-unit">{{ $order->unitLabel() }}</span></div>
            <div class="stat-note">Dari perjalanan yang diselesaikan</div>
        </article>
        <article class="stat-card">
            <div class="stat-label">Sisa pesanan</div>
            <div class="stat-value">{{ number_format($remainingQuantity, 2, ',', '.') }} <span class="stat-unit">{{ $order->unitLabel() }}</span></div>
            <div class="stat-note">Belum masuk jumlah yang ditagihkan</div>
        </article>
        @if ($canViewFinancials)
            <article class="stat-card">
                <div class="stat-label">Nilai perjalanan selesai</div>
                <div class="stat-value">Rp {{ number_format($approvedRevenue, 0, ',', '.') }}</div>
                <div class="stat-note">Diterima Rp {{ number_format($receivedAmount, 0, ',', '.') }} · masih dapat ditagih Rp {{ number_format($outstandingAmount, 0, ',', '.') }}</div>
                <div class="stat-note">DP {{ $order->deposit_percentage }}% · target Rp {{ number_format($depositTargetAmount, 0, ',', '.') }} · {{ $depositBalanceAmount > 0 ? 'kurang Rp '.number_format($depositBalanceAmount, 0, ',', '.') : 'terpenuhi' }}</div>
            </article>
        @endif
    </section>

    @unless ($canViewFinancials)
        <p class="form-hint">Status DP: {{ $canStartDelivery ? 'terpenuhi' : 'belum terpenuhi' }}. Keuangan mengelola nominal harga dan pembayaran.</p>
    @endunless

    <section class="panel">
        <div class="panel-heading">
            <div>
                <h3>Perjalanan kendaraan</h3>
                <p class="muted">Jumlah muat dan bongkar per perjalanan.</p>
            </div>
        </div>
        @if ($deliveries->isEmpty())
            <div class="empty-state"><strong>Belum ada perjalanan</strong><p>Catatan kendaraan untuk pesanan ini akan muncul di sini.</p></div>
        @else
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Tanggal &amp; kendaraan</th><th>Sopir</th><th>Muat</th><th>Bongkar</th><th>Status</th>@if ($canViewFinancials)<th>Pemasukan</th>@endif</tr></thead>
                    <tbody>
                    @foreach ($deliveries as $delivery)
                        <tr>
                            <td><strong>{{ $delivery->delivery_date->format('d M Y') }} · {{ $delivery->vehicle_plate }}</strong><small>{{ $delivery->ticket_reference ? 'Tiket '.$delivery->ticket_reference : 'Tanpa nomor tiket' }}</small></td>
                            <td>{{ $delivery->driver_name }}<small>Dicatat {{ $delivery->submitter?->name ?? 'akun dihapus' }}</small></td>
                            <td>{{ number_format((float) $delivery->loaded_quantity, 2, ',', '.') }} {{ $order->unitLabel() }}</td>
                            <td>{{ number_format((float) $delivery->unloaded_quantity, 2, ',', '.') }} {{ $order->unitLabel() }}</td>
                            <td><span class="badge badge-{{ $delivery->status }}">{{ ['in_progress' => 'Dalam perjalanan', 'pending' => 'Menunggu penyelesaian', 'approved' => 'Selesai', 'rejected' => 'Perlu diperbaiki'][$delivery->status] }}</span>@if ($delivery->review_note)<small class="review-note">{{ $delivery->review_note }}</small>@endif</td>
                            @if ($canViewFinancials)
                                <td class="amount">{{ $delivery->status === 'approved' ? 'Rp '.number_format($delivery->revenue_amount, 0, ',', '.') : '-' }}</td>
                            @endif
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="pagination-wrap">{{ $deliveries->links() }}</div>
        @endif
    </section>

    @if ($canViewFinancials)
        <section class="panel">
            <div class="panel-heading">
                <div><h3>Penerimaan pembayaran</h3><p class="muted">Nilai perjalanan dan uang yang benar-benar diterima dicatat terpisah. DP dapat dicatat sebelum perjalanan dimulai.</p></div>
            </div>
            @if ($canStartDelivery && $receivedAmount > $approvedRevenue)
                <p class="form-hint">Uang muka yang belum tertutup nilai perjalanan: Rp {{ number_format($receivedAmount - $approvedRevenue, 0, ',', '.') }}. Uang muka bukan nilai penjualan sampai perjalanan selesai.</p>
            @elseif (! $canStartDelivery && $canRecordPayments && $depositBalanceAmount > 0)
                <p class="evidence-note">Catat DP sebesar Rp {{ number_format($depositBalanceAmount, 0, ',', '.') }} beserta foto bukti sebelum memulai perjalanan.</p>
            @endif
            @if ($canRecordPayments && $outstandingAmount > 0)
                <form method="POST" action="{{ route('delivery-order-payments.store', $order) }}" enctype="multipart/form-data" class="form-stack payment-entry-form">
                    @csrf
                    <div class="form-grid">
                        <div class="field">
                            <label for="payment_date">Tanggal diterima <span class="required">*</span></label>
                            <input id="payment_date" name="payment_date" type="date" max="{{ today()->toDateString() }}" value="{{ old('payment_date', today()->toDateString()) }}" required>
                            @error('payment_date')<small class="field-error">{{ $message }}</small>@enderror
                        </div>
                        <div class="field">
                            <label for="amount">Jumlah diterima (Rp) <span class="required">*</span></label>
                            <input id="amount" name="amount" type="number" min="1" max="{{ $outstandingAmount }}" step="1" value="{{ old('amount') }}" required>
                            @error('amount')<small class="field-error">{{ $message }}</small>@enderror
                        </div>
                        <div class="field field-full evidence-upload-field">
                            <label for="payment_evidence">Foto bukti pembayaran <span class="required">* wajib</span></label>
                            <input id="payment_evidence" name="payment_evidence" type="file" accept="image/jpeg,image/png,image/webp" capture="environment" required>
                            <small class="form-hint">Unggah bukti transfer atau foto kuitansi/serah-terima tunai · maks. 5 MB.</small>
                            @error('payment_evidence')<small class="field-error">{{ $message }}</small>@enderror
                        </div>
                    </div>
                    <div class="form-actions"><button class="button button-primary" type="submit">Catat uang masuk</button></div>
                </form>
            @endif
            @if ($payments->isEmpty())
                <p class="muted">Belum ada pembayaran masuk yang dicatat.</p>
            @else
                <div class="table-wrap">
                    <table>
                        <thead><tr><th>Tanggal</th><th>Jumlah</th><th>Bukti</th><th>Dicatat oleh</th></tr></thead>
                        <tbody>
                        @foreach ($payments as $payment)
                            <tr>
                                <td>{{ $payment->payment_date->format('d M Y') }}</td>
                                <td class="amount">Rp {{ number_format($payment->amount, 0, ',', '.') }}</td>
                                <td>
                                    @if ($payment->payment_evidence_path)
                                        <x-photo-evidence :record="$payment" type="delivery_order_payment" label="pembayaran pesanan" />
                                    @else
                                        <span class="evidence-note">Transaksi lama · bukti belum tersimpan</span>
                                    @endif
                                </td>
                                <td>{{ $payment->recorder?->name ?? 'Akun dihapus' }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="pagination-wrap">{{ $payments->links() }}</div>
            @endif
        </section>
    @endif
@endsection
