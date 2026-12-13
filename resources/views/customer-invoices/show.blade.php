@extends('layouts.app')

@section('title', $invoice->invoiceNumber())
@section('heading', 'Invoice customer')

@section('content')
    <div class="page-intro page-intro-between invoice-actions">
        <p class="muted">Invoice siap dicetak atau disimpan sebagai PDF melalui dialog cetak peramban.</p>
        <div class="action-row">
            <a class="button button-secondary" href="{{ route('customer-invoices.index') }}">← Semua invoice</a>
            <button class="button button-primary" type="button" data-invoice-print>Cetak / Simpan PDF</button>
        </div>
    </div>

    <div class="invoice-payment-management">
        <details class="panel finance-feature-guide" open>
            <summary class="finance-guide-summary">
                <span>
                    <strong>Cara mengelola invoice</strong>
                    <small>Cetak invoice, periksa sisa piutang, lalu alokasikan pembayaran pesanan.</small>
                </span>
                <span aria-hidden="true">⌄</span>
            </summary>
            <div class="finance-guide-steps">
                <div>
                    <span>1</span>
                    <p><strong>Periksa total dan sisa</strong><small>Cocokkan total invoice dengan alokasi pembayaran yang tersimpan.</small></p>
                </div>
                <div>
                    <span>2</span>
                    <p><strong>Alokasikan pembayaran</strong><small>Satu pembayaran pesanan dapat dibagi ke beberapa invoice.</small></p>
                </div>
                <div>
                    <span>3</span>
                    <p><strong>Cetak atau simpan PDF</strong><small>Gunakan tombol cetak browser setelah alokasi sesuai.</small></p>
                </div>
            </div>
        </details>

        <section class="panel finance-shortcuts" aria-labelledby="invoice-detail-shortcuts-heading">
            <div class="panel-heading">
                <div>
                    <h3 id="invoice-detail-shortcuts-heading">Shortcut invoice</h3>
                    <p class="muted">Buka data pesanan atau pembayaran yang terkait invoice ini.</p>
                </div>
            </div>
            <div class="finance-shortcut-grid">
                <a class="finance-shortcut" href="{{ route('delivery-orders.show', $invoice->order) }}">
                    <span aria-hidden="true">PS</span>
                    <span><strong>Rincian pesanan</strong><small>Lihat DP dan riwayat pembayaran</small></span>
                    <span aria-hidden="true">›</span>
                </a>
                <a class="finance-shortcut" href="{{ route('customer-invoices.index') }}">
                    <span aria-hidden="true">INV</span>
                    <span><strong>Daftar invoice</strong><small>Kembali ke status semua invoice</small></span>
                    <span aria-hidden="true">›</span>
                </a>
                <a class="finance-shortcut" href="#invoice-payment-allocation">
                    <span aria-hidden="true">RP</span>
                    <span><strong>Alokasi pembayaran</strong><small>Loncat ke tabel pembayaran pesanan</small></span>
                    <span aria-hidden="true">›</span>
                </a>
            </div>
        </section>

        <section class="stat-grid" aria-label="Ringkasan pembayaran invoice">
            <article class="stat-card">
                <div class="stat-label">Total invoice</div>
                <div class="stat-value">Rp {{ number_format($invoiceTotal, 0, ',', '.') }}</div>
                <div class="stat-note">{{ $invoice->invoiceNumber() }}</div>
            </article>
            <article class="stat-card">
                <div class="stat-label">Sudah dibayar</div>
                <div class="stat-value">Rp {{ number_format($amountPaid, 0, ',', '.') }}</div>
                <div class="stat-note">Pembayaran yang dialokasikan ke invoice ini</div>
            </article>
            <article class="stat-card">
                <div class="stat-label">Sisa piutang</div>
                <div class="stat-value">Rp {{ number_format($remainingAmount, 0, ',', '.') }}</div>
                <div class="stat-note"><span class="badge {{ $invoice->paymentStatusBadgeClass() }}">{{ $invoice->paymentStatus() }}</span></div>
            </article>
        </section>

        <section class="panel invoice-payment-panel" id="invoice-payment-allocation">
            <div class="panel-heading">
                <div>
                    <h3>Alokasi pembayaran</h3>
                    <p class="muted">Pembayaran dicatat satu kali di pesanan. Keuangan dapat membagi nominalnya ke beberapa invoice; saldo yang belum dialokasikan tetap di pesanan.</p>
                </div>
            </div>

            @if ($orderPayments->isEmpty())
                <div class="empty-state">
                    <strong>Belum ada pembayaran masuk pada pesanan ini</strong>
                    <p>Catat penerimaan dari rincian pesanan, lalu alokasikan nominalnya ke invoice.</p>
                    <a class="button button-secondary" href="{{ route('delivery-orders.show', $invoice->order) }}">Buka rincian pesanan</a>
                </div>
            @else
                <div class="table-wrap">
                    <table class="invoice-payment-allocation-table">
                        <thead>
                            <tr>
                                <th>Penerimaan</th>
                                <th>Alokasi invoice ini</th>
                                <th>Atur alokasi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($orderPayments as $payment)
                                @php($allocationField = 'allocation_amount_'.$payment->id)
                                <tr>
                                    <td>
                                        <strong>{{ $payment->payment_date->translatedFormat('d M Y') }}</strong>
                                        <small>Total pembayaran: Rp {{ number_format($payment->amount, 0, ',', '.') }}</small>
                                        <small>Metode: {{ $payment->paymentMethodLabel() }}</small>
                                        @if ($payment->payment_reference)
                                            <small>{{ $payment->payment_reference }}</small>
                                        @endif
                                        <small>Dicatat {{ $payment->recorder?->name ?? 'akun yang sudah tidak aktif' }}</small>
                                        @if ($payment->payment_evidence_path)
                                            <a href="{{ route('delivery-order-payments.evidence', $payment) }}" target="_blank" rel="noopener">Lihat bukti pembayaran</a>
                                        @else
                                            <small class="evidence-note">Bukti pembayaran belum tersimpan</small>
                                        @endif
                                    </td>
                                    <td>
                                        <strong>Rp {{ number_format($payment->allocated_to_invoice, 0, ',', '.') }}</strong>
                                        <small>Belum dialokasikan: Rp {{ number_format($payment->unallocated_amount, 0, ',', '.') }}</small>
                                    </td>
                                    <td>
                                        <form method="POST" action="{{ route('customer-invoices.allocations.update', ['customerInvoice' => $invoice, 'payment' => $payment]) }}" class="invoice-allocation-form">
                                            @csrf
                                            @method('PUT')
                                            <div class="field">
                                                <label class="sr-only" for="{{ $allocationField }}">Nominal alokasi untuk pembayaran {{ $payment->payment_date->translatedFormat('d M Y') }}</label>
                                                <input
                                                    id="{{ $allocationField }}"
                                                    name="{{ $allocationField }}"
                                                    type="number"
                                                    min="0"
                                                    max="{{ $payment->max_allocatable_amount }}"
                                                    step="1"
                                                    value="{{ old($allocationField, $payment->allocated_to_invoice) }}"
                                                    @disabled($payment->max_allocatable_amount === 0 && $payment->allocated_to_invoice === 0)
                                                    required
                                                >
                                                @error($allocationField)<small class="field-error">{{ $message }}</small>@enderror
                                                <small class="form-hint">Maksimal Rp {{ number_format($payment->max_allocatable_amount, 0, ',', '.') }}. Isi 0 untuk melepas alokasi.</small>
                                            </div>
                                            <button class="button button-secondary button-small" type="submit" @disabled($payment->max_allocatable_amount === 0 && $payment->allocated_to_invoice === 0)>Simpan alokasi</button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="pagination-wrap">{{ $orderPayments->links() }}</div>
            @endif
        </section>
    </div>

    <article class="panel customer-invoice-document">
        <header class="customer-invoice-header">
            <div class="customer-invoice-company">
                <img src="{{ asset('images/nkm-mark.svg') }}" alt="" width="58" height="58">
                <div>
                    <h2>CV Nadia Karya Mandiri</h2>
                </div>
            </div>
            <div class="customer-invoice-number">
                <span>INVOICE</span>
                <strong>{{ $invoice->invoiceNumber() }}</strong>
            </div>
        </header>

        <div class="customer-invoice-rule"></div>

        <section class="customer-invoice-parties">
            <div>
                <span class="customer-invoice-label">Ditagihkan kepada</span>
                <strong>{{ $invoice->order->customer_name }}</strong>
                @if ($invoice->order->destination)
                    <span>Tujuan pengiriman: {{ $invoice->order->destination }}</span>
                @endif
            </div>
            <dl>
                <div><dt>Tanggal invoice</dt><dd>{{ $invoice->invoice_date->translatedFormat('d F Y') }}</dd></div>
                <div><dt>Nomor pesanan</dt><dd>{{ $invoice->order->orderNumber() }}</dd></div>
                <div><dt>Material</dt><dd>{{ $invoice->order->material_name }}</dd></div>
            </dl>
        </section>

        <div class="table-wrap customer-invoice-table-wrap">
            <table class="customer-invoice-table">
                <thead>
                    <tr>
                        <th>Tanggal</th>
                        <th>Rincian perjalanan</th>
                        <th>Jumlah</th>
                        <th>Tarif</th>
                        <th>Jumlah (Rp)</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($invoice->lines as $line)
                        <tr>
                            <td>{{ $line->delivery_date->translatedFormat('d M Y') }}</td>
                            <td>
                                <strong>{{ $line->vehicle_plate }}</strong>
                                @if ($line->driver_name)<small>{{ $line->driver_name }}</small>@endif
                                @if ($line->ticket_reference)<small>Tiket {{ $line->ticket_reference }}</small>@endif
                            </td>
                            <td>{{ number_format((float) $line->billable_quantity, 2, ',', '.') }} {{ $invoice->order->unitLabel() }}</td>
                            <td>Rp {{ number_format($line->unit_price, 0, ',', '.') }} / {{ $invoice->order->unitLabel() }}</td>
                            <td class="amount">Rp {{ number_format($line->amount, 0, ',', '.') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="customer-invoice-total">
            <span>Total invoice</span>
            <strong>Rp {{ number_format($invoiceTotal, 0, ',', '.') }}</strong>
        </div>

        <footer class="customer-invoice-footer">
            <p>Invoice ini diterbitkan berdasarkan perjalanan yang telah disetujui Keuangan dan tercantum di atas.</p>
            <p>Terima kasih atas kepercayaan Anda.</p>
            <span>Dibuat oleh {{ $invoice->creator?->name ?? 'akun yang sudah tidak aktif' }}</span>
        </footer>
    </article>
@endsection
