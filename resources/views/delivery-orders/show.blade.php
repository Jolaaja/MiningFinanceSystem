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

        <details class="panel finance-feature-guide" open>
            <summary class="finance-guide-summary">
                <span>
                    <strong>Cara membaca rincian pesanan</strong>
                    <small>Pisahkan jumlah pesanan, pendapatan disetujui, uang diterima, dan sisa piutang.</small>
                </span>
                <span aria-hidden="true">⌄</span>
            </summary>
            <div class="finance-guide-steps">
                <div>
                    <span>1</span>
                    <p><strong>Periksa DP dan jumlah</strong><small>Bandingkan target DP, uang diterima, dan sisa pesanan.</small></p>
                </div>
                <div>
                    <span>2</span>
                    <p><strong>Periksa perjalanan</strong><small>Cocokkan muat, bongkar, status, dan pendapatan terverifikasi.</small></p>
                </div>
                <div>
                    <span>3</span>
                    <p><strong>Lanjutkan tindakan</strong><small>Catat perjalanan atau pembayaran sesuai peran dan status pesanan.</small></p>
                </div>
            </div>
        </details>

        <section class="panel finance-shortcuts" aria-labelledby="order-detail-shortcuts-heading">
            <div class="panel-heading">
                <div>
                    <h3 id="order-detail-shortcuts-heading">Shortcut pesanan</h3>
                    <p class="muted">Loncat ke tindakan yang relevan pada pesanan ini.</p>
                </div>
            </div>
            <div class="finance-shortcut-grid">
                @if ($remainingQuantity > 0 && $canStartDelivery)
                    @can('submit-deliveries')
                        <a class="finance-shortcut" href="{{ route('deliveries.create', ['delivery_order_id' => $order->id]) }}">
                            <span aria-hidden="true">MB</span>
                            <span><strong>Catat perjalanan</strong><small>Mulai muat-bongkar untuk pesanan ini</small></span>
                            <span aria-hidden="true">›</span>
                        </a>
                    @endcan
                @endif
                @if ($canRecordPayments && $outstandingAmount > 0)
                    <div id="payment-entry"></div>
                    <a class="finance-shortcut" href="#payment-entry">
                        <span aria-hidden="true">RP</span>
                        <span><strong>Catat pembayaran</strong><small>Masuk ke form penerimaan uang</small></span>
                        <span aria-hidden="true">›</span>
                    </a>
                @endif
                <a class="finance-shortcut" href="{{ route('deliveries.index', ['q' => $order->customer_name]) }}">
                    <span aria-hidden="true">MJ</span>
                    <span><strong>Lihat perjalanan</strong><small>Cari catatan pelanggan ini</small></span>
                    <span aria-hidden="true">›</span>
                </a>
                <a class="finance-shortcut" href="{{ route('delivery-orders.index') }}">
                    <span aria-hidden="true">PS</span>
                    <span><strong>Daftar pesanan</strong><small>Kembali ke semua pesanan</small></span>
                    <span aria-hidden="true">›</span>
                </a>
            </div>
        </section>
        <div class="action-row">
            <a class="button button-secondary" href="{{ route('delivery-orders.index') }}">← Semua pesanan</a>
            @if ($canManageOrder)
                @if ($canEditOrder)
                    <a class="button button-secondary" href="{{ route('delivery-orders.edit', $order) }}">Ubah pesanan</a>
                    <form method="POST" action="{{ route('delivery-orders.destroy', $order) }}" onsubmit="return confirm('Hapus pesanan ini? Tindakan ini tidak dapat dibatalkan.')">
                        @csrf
                        @method('DELETE')
                        <button class="button button-danger" type="submit">Hapus pesanan</button>
                    </form>
                @elseif ($orderHasLinkedActivity)
                    <p class="form-hint">Pesanan terkunci karena sudah memiliki perjalanan, pembayaran, atau invoice. Hubungi Keuangan untuk koreksi agar riwayat tetap utuh.</p>
                @endif
            @endif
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
            <div class="stat-note">Dari perjalanan yang disetujui Keuangan</div>
        </article>
        <article class="stat-card">
            <div class="stat-label">Menunggu verifikasi/perbaikan</div>
            <div class="stat-value">{{ number_format($verificationQuantity, 2, ',', '.') }} <span class="stat-unit">{{ $order->unitLabel() }}</span></div>
            <div class="stat-note">@if ($canViewFinancials) Rp {{ number_format($verificationRevenue, 0, ',', '.') }} nilai belum disetujui @else Belum masuk jumlah yang ditagihkan @endif</div>
        </article>
        <article class="stat-card">
            <div class="stat-label">Sisa pesanan</div>
            <div class="stat-value">{{ number_format($remainingQuantity, 2, ',', '.') }} <span class="stat-unit">{{ $order->unitLabel() }}</span></div>
            <div class="stat-note">Tersedia untuk perjalanan baru</div>
        </article>
        @if ($canViewOrderTerms)
            <article class="stat-card">
                <div class="stat-label">Tarif pesanan</div>
                <div class="stat-value">Rp {{ number_format($order->unit_price, 0, ',', '.') }} <span class="stat-unit">/ {{ $order->unitLabel() }}</span></div>
                <div class="stat-note">DP disepakati {{ $order->deposit_percentage }}% · Rp {{ number_format($depositTargetAmount, 0, ',', '.') }}</div>
                @unless ($canViewFinancials)
                    <div class="stat-note">Status DP: {{ $canStartDelivery ? 'terpenuhi' : 'belum terpenuhi' }}</div>
                @endunless
            </article>
        @endif
        @if ($canViewFinancials)
            <article class="stat-card">
                <div class="stat-label">Pendapatan perjalanan disetujui</div>
                <div class="stat-value">Rp {{ number_format($approvedRevenue, 0, ',', '.') }}</div>
                <div class="stat-note">Diterima Rp {{ number_format($receivedAmount, 0, ',', '.') }} · masih dapat ditagih Rp {{ number_format($outstandingAmount, 0, ',', '.') }}</div>
                <div class="stat-note">DP {{ $order->deposit_percentage }}% · target Rp {{ number_format($depositTargetAmount, 0, ',', '.') }} · {{ $depositBalanceAmount > 0 ? 'kurang Rp '.number_format($depositBalanceAmount, 0, ',', '.') : 'terpenuhi' }}</div>
            </article>
        @endif
    </section>

    @unless ($canViewFinancials)
        <p class="form-hint">Keuangan mencatat penerimaan pembayaran beserta metode dan bukti. Rincian pembayaran tidak ditampilkan di akun Manager Lapangan.</p>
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
                            <td><span class="badge {{ $delivery->statusBadgeClass() }}">{{ $delivery->statusLabel() }}</span>@if ($delivery->review_note)<small class="review-note">{{ $delivery->review_note }}</small>@endif</td>
                            @if ($canViewFinancials)
                                <td class="amount">{{ $delivery->status === \App\Models\Delivery::STATUS_APPROVED ? 'Rp '.number_format($delivery->revenue_amount, 0, ',', '.') : '-' }}</td>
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
                <div><h3>Penerimaan pembayaran</h3>                <p class="muted">Nilai perjalanan dan uang yang benar-benar diterima dicatat terpisah. Keuangan mencatat DP atau pembayaran beserta metode dan bukti pembayarannya.</p></div>
            </div>
            @if ($canStartDelivery && $receivedAmount > $approvedRevenue)
                <p class="form-hint">Uang muka yang belum tertutup nilai perjalanan disetujui: Rp {{ number_format($receivedAmount - $approvedRevenue, 0, ',', '.') }}. Uang muka bukan nilai penjualan sampai pendapatan perjalanan disetujui Keuangan.</p>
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
                        <div class="field">
                            <label for="payment_method">Metode pembayaran <span class="required">*</span></label>
                            <select id="payment_method" name="payment_method" required>
                                <option value="">Pilih metode pembayaran</option>
                                <option value="transfer" @selected(old('payment_method') === 'transfer')>Transfer</option>
                                <option value="cash" @selected(old('payment_method') === 'cash')>Tunai</option>
                            </select>
                            @error('payment_method')<small class="field-error">{{ $message }}</small>@enderror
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
                        <thead><tr><th>Tanggal</th><th>Jumlah</th><th>Metode</th><th>Bukti</th><th>Dicatat oleh</th></tr></thead>
                        <tbody>
                        @foreach ($payments as $payment)
                            <tr>
                                <td>{{ $payment->payment_date->format('d M Y') }}</td>
                                <td class="amount">Rp {{ number_format($payment->amount, 0, ',', '.') }}</td>
                                <td>{{ $payment->paymentMethodLabel() }}</td>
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
