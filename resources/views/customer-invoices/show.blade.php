@extends('layouts.app')

@section('title', $invoice->invoiceNumber())
@section('heading', 'Invoice customer')

@section('content')
    <style>
        @@page {
            size: {{ $invoice->paperSizeCssName() }} portrait;
            margin: 14mm;
        }
    </style>
    <div class="page-intro page-intro-between invoice-actions">
        <p class="muted">Ukuran cetak: {{ $invoice->paperSizeLabel() }}. Invoice siap dicetak atau disimpan sebagai PDF melalui dialog cetak peramban.</p>
        <div class="action-row">
            <a class="button button-secondary" href="{{ route('customer-invoices.index') }}">← Semua invoice</a>
        <button class="button button-primary" type="button" data-invoice-print>Download PDF / Cetak</button>
        </div>
    </div>

    <div class="invoice-payment-management">
        <details class="panel finance-feature-guide" open>
            <summary class="finance-guide-summary">
                <span>
                    <strong>Cara mengelola invoice</strong>
                        <small>Cetak invoice, periksa sisa piutang, lalu catat pembayaran atau alokasikan penerimaan pesanan.</small>
                </span>
                <span aria-hidden="true">⌄</span>
            </summary>
            <div class="finance-guide-steps">
                <div>
                    <span>1</span>
                    <p><strong>Periksa total dan sisa</strong><small>Cocokkan total invoice, pembayaran yang tercatat, dan sisa piutang.</small></p>
                </div>
                <div>
                    <span>2</span>
                    <p><strong>Catat pembayaran</strong><small>Pembayaran manual dicatat langsung; pembayaran pesanan dialokasikan dari penerimaan pesanan.</small></p>
                </div>
                <div>
                    <span>3</span>
                    <p><strong>Cetak atau simpan PDF</strong><small>Gunakan tombol cetak browser setelah rincian dan status pembayaran sesuai.</small></p>
                </div>
            </div>
        </details>

        <section class="panel finance-shortcuts" aria-labelledby="invoice-detail-shortcuts-heading">
            <div class="panel-heading">
                <div>
                    <h3 id="invoice-detail-shortcuts-heading">Shortcut invoice</h3>
                    <p class="muted">Buka sumber invoice atau status pembayaran.</p>
                </div>
            </div>
            <div class="finance-shortcut-grid">
                @if ($invoice->order)
                    <a class="finance-shortcut" href="{{ route('delivery-orders.show', $invoice->order) }}">
                        <span aria-hidden="true">PS</span>
                        <span><strong>Rincian pesanan</strong><small>Lihat DP dan riwayat pembayaran</small></span>
                        <span aria-hidden="true">›</span>
                    </a>
                @endif
                <a class="finance-shortcut" href="{{ route('customer-invoices.index') }}">
                    <span aria-hidden="true">INV</span>
                    <span><strong>Daftar invoice</strong><small>Kembali ke status semua invoice</small></span>
                    <span aria-hidden="true">›</span>
                </a>
                <a class="finance-shortcut" href="#invoice-payment-allocation">
                    <span aria-hidden="true">RP</span>
                    <span><strong>{{ $invoice->order ? 'Alokasi pembayaran' : 'Pembayaran invoice' }}</strong><small>{{ $invoice->order ? 'Loncat ke tabel penerimaan pesanan' : 'Catat atau periksa pembayaran langsung' }}</small></span>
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
                <div class="stat-note">{{ $invoice->order ? 'Pembayaran yang dialokasikan ke invoice ini' : 'Pembayaran invoice yang dicatat langsung' }}</div>
            </article>
            <article class="stat-card">
                <div class="stat-label">Sisa piutang</div>
                <div class="stat-value">Rp {{ number_format($remainingAmount, 0, ',', '.') }}</div>
                <div class="stat-note"><span class="badge {{ $invoice->paymentStatusBadgeClass() }}">{{ $invoice->paymentStatus() }}</span></div>
            </article>
        </section>

        <section class="panel invoice-payment-panel" id="invoice-payment-allocation">
            @if ($invoice->order)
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
                                            <a href="{{ route('delivery-order-payments.evidence', $payment) }}" data-evidence-preview data-evidence-label="bukti pembayaran pelanggan">Lihat bukti pembayaran</a>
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
            @else
                <div class="panel-heading">
                    <div>
                        <h3>Catat pembayaran invoice</h3>
                        <p class="muted">Pembayaran manual langsung mengurangi sisa piutang. Unggah bukti transfer atau penerimaan tunai.</p>
                    </div>
                </div>
                @if ($remainingAmount > 0)
                    <form method="POST" action="{{ route('customer-invoices.payments.store', $invoice) }}" enctype="multipart/form-data" class="form-stack">
                        @csrf
                        <div class="form-grid">
                            <div class="field">
                                <label for="payment_date">Tanggal pembayaran <span class="required">*</span></label>
                                <input id="payment_date" name="payment_date" type="date" max="{{ today()->toDateString() }}" value="{{ old('payment_date', today()->toDateString()) }}" required>
                                @error('payment_date')<small class="field-error">{{ $message }}</small>@enderror
                            </div>
                            <div class="field">
                                <label for="manual_payment_amount">Jumlah diterima (Rp) <span class="required">*</span></label>
                                <input id="manual_payment_amount" name="amount" type="number" min="1" max="{{ $remainingAmount }}" step="1" value="{{ old('amount') }}" inputmode="numeric" required>
                                <small class="form-hint">Sisa piutang: Rp {{ number_format($remainingAmount, 0, ',', '.') }}</small>
                                @error('amount')<small class="field-error">{{ $message }}</small>@enderror
                            </div>
                            <div class="field">
                                <label for="payment_method">Metode pembayaran <span class="required">*</span></label>
                                <select id="payment_method" name="payment_method" required>
                                    <option value="">Pilih metode</option>
                                    <option value="transfer" @selected(old('payment_method') === 'transfer')>Transfer</option>
                                    <option value="cash" @selected(old('payment_method') === 'cash')>Tunai</option>
                                </select>
                                @error('payment_method')<small class="field-error">{{ $message }}</small>@enderror
                            </div>
                            <div class="field">
                                <label for="payment_reference">Referensi pembayaran <span class="optional">(opsional)</span></label>
                                <input id="payment_reference" name="payment_reference" value="{{ old('payment_reference') }}" maxlength="255">
                                @error('payment_reference')<small class="field-error">{{ $message }}</small>@enderror
                            </div>
                            <div class="field field-full evidence-upload-field">
                                <label for="payment_evidence">Foto bukti pembayaran <span class="required">* wajib</span></label>
                                <input id="payment_evidence" name="payment_evidence" type="file" accept="image/jpeg,image/png,image/webp" capture="environment" required>
                                <small class="form-hint">Bukti disimpan privat dan hanya dapat dilihat oleh Keuangan.</small>
                                @error('payment_evidence')<small class="field-error">{{ $message }}</small>@enderror
                            </div>
                        </div>
                        <div class="form-actions">
                            <button class="button button-primary" type="submit">Catat pembayaran</button>
                        </div>
                    </form>
                @else
                    <div class="empty-state"><strong>Invoice sudah lunas</strong><p>Tidak ada sisa piutang untuk dicatat.</p></div>
                @endif

                <h3 class="manual-invoice-payment-history-heading">Riwayat pembayaran langsung</h3>
                @if ($invoice->manualPayments->isEmpty())
                    <div class="empty-state"><strong>Belum ada pembayaran tercatat</strong><p>Gunakan formulir di atas setelah pelanggan membayar.</p></div>
                @else
                    <div class="table-wrap">
                        <table>
                            <thead><tr><th>Tanggal</th><th>Metode · referensi</th><th>Pencatat · bukti</th><th>Jumlah</th></tr></thead>
                            <tbody>
                                @foreach ($invoice->manualPayments as $payment)
                                    <tr>
                                        <td>{{ $payment->payment_date->translatedFormat('d M Y') }}</td>
                                        <td>{{ $payment->paymentMethodLabel() }}<small>{{ $payment->payment_reference ?: '—' }}</small></td>
                                        <td>
                                            <small>{{ $payment->recorder?->name ?? 'Pencatat tidak tersedia' }}</small>
                                            <a href="{{ route('customer-invoices.payments.evidence', [$invoice, $payment]) }}" data-evidence-preview data-evidence-label="bukti pembayaran invoice">Lihat bukti pembayaran</a>
                                        </td>
                                        <td class="amount">Rp {{ number_format($payment->amount, 0, ',', '.') }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            @endif
        </section>
    </div>

    <article class="panel customer-invoice-document" data-paper-size="{{ $invoice->paper_size }}">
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
                <span class="customer-invoice-label">{{ $invoice->recipientLabel() }}</span>
                <strong>{{ $invoice->customer_name ?? $invoice->order?->customer_name ?? 'Pelanggan' }}</strong>
                @if ($invoice->customer_address)
                    <span>{{ $invoice->customer_address }}</span>
                @elseif ($invoice->order?->destination)
                    <span>Tujuan pengiriman: {{ $invoice->order->destination }}</span>
                @endif
                @if ($invoice->customer_email)
                    <span>Email: {{ $invoice->customer_email }}</span>
                @endif
                @if ($invoice->customer_phone)
                    <span>Telepon: {{ $invoice->customer_phone }}</span>
                @endif
            </div>
            <dl>
                <div><dt>Tanggal invoice</dt><dd>{{ $invoice->invoice_date->translatedFormat('d F Y') }}</dd></div>
                @if ($invoice->due_date)
                    <div><dt>Jatuh tempo</dt><dd>{{ $invoice->due_date->translatedFormat('d F Y') }}</dd></div>
                @endif
                @if ($invoice->order)
                    <div><dt>Nomor pesanan</dt><dd>{{ $invoice->order->orderNumber() }}</dd></div>
                    <div><dt>Material</dt><dd>{{ $invoice->order->material_name }}</dd></div>
                @else
                    <div><dt>Sumber invoice</dt><dd>{{ $vehicleLineGroups->isNotEmpty() ? 'DT/CD operasional' : 'Manual / lainnya' }}</dd></div>
                    @if ($invoice->customer_reference)
                        <div><dt>Referensi</dt><dd>{{ $invoice->customer_reference }}</dd></div>
                    @endif
                @endif
            </dl>
        </section>

        <div class="table-wrap customer-invoice-table-wrap">
            <table class="customer-invoice-table">
                <thead>
                    <tr>
                        <th>Tanggal</th>
                        <th>{{ $invoice->order ? 'Rincian perjalanan' : 'Rincian barang / jasa' }}</th>
                        <th>Jumlah</th>
                        <th>{{ $invoice->order ? 'Tarif' : 'Harga satuan' }}</th>
                        <th>Jumlah (Rp)</th>
                    </tr>
                </thead>
                <tbody>
                    @if ($vehicleLineGroups->isNotEmpty())
                        @foreach ($vehicleLineGroups as $vehicleGroup)
                            <tr>
                                <td>{{ $vehicleGroup['date']?->translatedFormat('d M Y') ?? '—' }}</td>
                                <td>
                                    <strong>{{ $vehicleGroup['label'] }}</strong>
                                    @if ($vehicleGroup['vehicle_plates'])<small>{{ $vehicleGroup['vehicle_plates'] }}</small>@endif
                                </td>
                                <td>{{ $vehicleGroup['quantity'] }} unit</td>
                                <td>Rp {{ number_format($vehicleGroup['unit_price'], 0, ',', '.') }} / unit</td>
                                <td class="amount">Rp {{ number_format($vehicleGroup['amount'], 0, ',', '.') }}</td>
                            </tr>
                        @endforeach
                    @else
                        @foreach ($invoice->lines as $line)
                            <tr>
                                <td>{{ $line->delivery_date?->translatedFormat('d M Y') ?? '—' }}</td>
                                <td>
                                    <strong>{{ $line->description ?? $line->vehicle_plate }}</strong>
                                    @if ($line->description && $line->vehicle_plate)
                                        <small>{{ $line->vehicle_plate }}</small>
                                    @endif
                                    @if ($line->driver_name)<small>{{ $line->driver_name }}</small>@endif
                                    @if ($line->ticket_reference)<small>Tiket {{ $line->ticket_reference }}</small>@endif
                                </td>
                                <td>{{ number_format((float) $line->billable_quantity, 2, ',', '.') }} {{ $line->quantity_unit }}</td>
                                <td>Rp {{ number_format($line->unit_price, 0, ',', '.') }} / {{ $line->quantity_unit }}</td>
                                <td class="amount">Rp {{ number_format($line->amount, 0, ',', '.') }}</td>
                            </tr>
                        @endforeach
                    @endif
                </tbody>
            </table>
        </div>

        <div class="customer-invoice-total">
            <span>Total invoice</span>
            <strong>Rp {{ number_format($invoiceTotal, 0, ',', '.') }}</strong>
        </div>

        @if ($invoice->payment_terms || $invoice->notes)
            <section class="customer-invoice-notes">
                @if ($invoice->payment_terms)
                    <div>
                        <strong>Syarat pembayaran</strong>
                        <p>{{ $invoice->payment_terms }}</p>
                    </div>
                @endif
                @if ($invoice->notes)
                    <div>
                        <strong>Catatan</strong>
                        <p>{{ $invoice->notes }}</p>
                    </div>
                @endif
            </section>
        @endif

        <footer class="customer-invoice-footer">
            <p>
                @if ($invoice->order)
                    Invoice ini diterbitkan berdasarkan perjalanan yang telah disetujui Keuangan.
                @else
                    Invoice ini diterbitkan untuk barang atau jasa sesuai rincian di atas.
                @endif
            </p>
            <p>Terima kasih atas kepercayaan Anda.</p>
            <span>Dibuat oleh {{ $invoice->creator?->name ?? 'akun yang sudah tidak aktif' }}</span>
        </footer>
    </article>
@endsection
