@extends('layouts.app')

@section('title', 'Buat invoice customer')
@section('heading', 'Buat invoice customer')

@section('content')
    <div class="page-intro">
        <p class="muted">Pilih pesanan, lalu tandai perjalanan yang sudah disetujui Keuangan dan belum pernah ditagihkan. Setiap perjalanan hanya dapat ditagihkan satu kali.</p>
    </div>

    <details class="panel finance-feature-guide" open>
        <summary class="finance-guide-summary">
            <span>
                <strong>Cara membuat invoice customer</strong>
                <small>Pilih pesanan, tandai perjalanan disetujui, cek pratinjau, lalu terbitkan invoice.</small>
            </span>
            <span aria-hidden="true">⌄</span>
        </summary>
        <div class="finance-guide-steps">
            <div>
                <span>1</span>
                <p><strong>Pilih pesanan</strong><small>Invoice hanya dapat dibuat dari perjalanan yang berasal dari pesanan ini.</small></p>
            </div>
            <div>
                <span>2</span>
                <p><strong>Pilih perjalanan disetujui</strong><small>Setiap perjalanan hanya dapat ditagihkan satu kali.</small></p>
            </div>
            <div>
                <span>3</span>
                <p><strong>Cek pratinjau dan terbitkan</strong><small>Total akan dihitung otomatis dari jumlah dan tarif perjalanan.</small></p>
            </div>
        </div>
    </details>

    <section class="panel finance-shortcuts" aria-labelledby="invoice-create-shortcuts-heading">
        <div class="panel-heading">
            <div>
                <h3 id="invoice-create-shortcuts-heading">Shortcut invoice</h3>
                <p class="muted">Buka data pendukung sebelum membuat atau mengirim invoice.</p>
            </div>
        </div>
        <div class="finance-shortcut-grid">
            <a class="finance-shortcut" href="{{ route('customer-invoices.index') }}">
                <span aria-hidden="true">INV</span>
                <span><strong>Daftar invoice</strong><small>Lihat status pembayaran invoice</small></span>
                <span aria-hidden="true">›</span>
            </a>
            <a class="finance-shortcut" href="{{ route('delivery-orders.index') }}">
                <span aria-hidden="true">PS</span>
                <span><strong>Pesanan & DP</strong><small>Periksa pesanan dan penerimaan</small></span>
                <span aria-hidden="true">›</span>
            </a>
            <a class="finance-shortcut" href="{{ route('deliveries.index', ['status' => 'approved']) }}">
                <span aria-hidden="true">MB</span>
                <span><strong>Perjalanan disetujui</strong><small>Lihat perjalanan yang dapat ditagihkan</small></span>
                <span aria-hidden="true">›</span>
            </a>
        </div>
    </section>

    <section class="panel form-panel">
        <form method="GET" action="{{ route('customer-invoices.create') }}" class="filter-row">
            <div class="field">
                <label for="delivery_order_id">Pesanan customer</label>
                <select id="delivery_order_id" name="delivery_order_id" required>
                    <option value="">Pilih pesanan</option>
                    @foreach ($orders as $order)
                        <option value="{{ $order->id }}" @selected((int) ($selectedOrder?->id ?? 0) === $order->id)>
                            {{ $order->orderNumber() }} · {{ $order->customer_name }} · {{ $order->material_name }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="filter-actions">
                <button class="button button-secondary" type="submit">Tampilkan perjalanan</button>
            </div>
        </form>

        @if ($orders->isEmpty())
            <div class="empty-state">
                <strong>Belum ada perjalanan yang bisa ditagihkan</strong>
                <p>Perjalanan harus selesai dan disetujui Keuangan terlebih dahulu sebelum dapat ditagihkan.</p>
            </div>
        @elseif ($selectedOrder)
            <div class="invoice-selection-heading">
                <h2>{{ $selectedOrder->customer_name }}</h2>
                <p class="muted">{{ $selectedOrder->orderNumber() }} · {{ $selectedOrder->material_name }}@if ($selectedOrder->destination) · {{ $selectedOrder->destination }}@endif</p>
            </div>

            @if ($availableDeliveries->isEmpty())
                <div class="empty-state">
                    @if ($hasApprovedDeliveries)
                        <strong>Tidak ada perjalanan yang tersisa untuk ditagihkan</strong>
                        <p>Semua perjalanan yang disetujui Keuangan dari pesanan ini sudah dimasukkan ke invoice.</p>
                    @else
                        <strong>Belum ada perjalanan yang disetujui Keuangan</strong>
                        <p>Perjalanan akan tersedia setelah Keuangan menyetujui nilai pendapatannya.</p>
                    @endif
                </div>
            @else
                <form method="POST" action="{{ route('customer-invoices.store') }}" class="form-stack" data-invoice-preview-form>
                    @csrf
                    <input type="hidden" name="delivery_order_id" value="{{ $selectedOrder->id }}">

                    <div class="field invoice-date-field">
                        <label for="invoice_date">Tanggal invoice <span class="required">*</span></label>
                        <input id="invoice_date" name="invoice_date" type="date" max="{{ today()->toDateString() }}" value="{{ old('invoice_date', today()->toDateString()) }}" required>
                        @error('invoice_date')<small class="field-error">{{ $message }}</small>@enderror
                    </div>

                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>Pilih</th>
                                    <th>Tanggal · kendaraan</th>
                                    <th>Nomor tiket</th>
                                    <th>Jumlah</th>
                                    <th>Tarif</th>
                                    <th>Nilai perjalanan</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($availableDeliveries as $delivery)
                                    <tr>
                                        <td>
                                            <input
                                                id="delivery-{{ $delivery->id }}"
                                                name="delivery_ids[]"
                                                type="checkbox"
                                                value="{{ $delivery->id }}"
                                                data-invoice-delivery
                                                data-delivery-date="{{ $delivery->delivery_date->translatedFormat('d M Y') }}"
                                                data-delivery-vehicle="{{ $delivery->vehicle_plate }}"
                                                data-delivery-driver="{{ $delivery->driver_name }}"
                                                data-delivery-ticket="{{ $delivery->ticket_reference }}"
                                                data-delivery-quantity="{{ number_format((float) $delivery->billable_quantity, 2, '.', '') }}"
                                                data-delivery-unit="{{ $selectedOrder->unitLabel() }}"
                                                data-delivery-price="{{ $delivery->unit_price }}"
                                                data-delivery-amount="{{ $delivery->revenue_amount }}"
                                                @checked(in_array((string) $delivery->id, old('delivery_ids', []), true))
                                            >
                                            <label class="sr-only" for="delivery-{{ $delivery->id }}">Pilih perjalanan {{ $delivery->delivery_date->translatedFormat('d M Y') }} · {{ $delivery->vehicle_plate }}</label>
                                        </td>
                                        <td>
                                            <strong>{{ $delivery->delivery_date->translatedFormat('d M Y') }}</strong>
                                            <small>{{ $delivery->vehicle_plate }} · {{ $delivery->driver_name }}</small>
                                        </td>
                                        <td>{{ $delivery->ticket_reference ?: '—' }}</td>
                                        <td>{{ number_format((float) $delivery->billable_quantity, 2, ',', '.') }} {{ $selectedOrder->unitLabel() }}</td>
                                        <td>Rp {{ number_format($delivery->unit_price, 0, ',', '.') }} / {{ $selectedOrder->unitLabel() }}</td>
                                        <td class="amount">Rp {{ number_format($delivery->revenue_amount, 0, ',', '.') }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    @error('delivery_ids')<small class="field-error">{{ $message }}</small>@enderror
                    @error('delivery_ids.*')<small class="field-error">{{ $message }}</small>@enderror
                    <p class="form-hint">Invoice hanya memuat perjalanan disetujui yang Anda pilih. Nilai tiap baris diambil dari jumlah tagihan dan tarif yang diverifikasi Keuangan.</p>
                    <div class="form-actions">
                        <a class="button button-quiet" href="{{ route('customer-invoices.index') }}">Batal</a>
                        <button class="button button-primary" type="submit">Terbitkan invoice</button>
                    </div>
                </form>

                <article class="panel customer-invoice-document customer-invoice-preview" data-invoice-preview aria-label="Pratinjau invoice">
                    <div class="customer-invoice-preview-heading">
                        <strong>Pratinjau langsung</strong>
                        <span>Baris dan total mengikuti perjalanan yang dipilih.</span>
                    </div>

                    <header class="customer-invoice-header">
                        <div class="customer-invoice-company">
                            <img src="{{ asset('images/nkm-mark.svg') }}" alt="" width="58" height="58">
                            <div>
                                <h2>CV Nadia Karya Mandiri</h2>
                            </div>
                        </div>
                        <div class="customer-invoice-number">
                            <span>PRATINJAU</span>
                            <strong>Belum diterbitkan</strong>
                        </div>
                    </header>

                    <div class="customer-invoice-rule"></div>

                    <section class="customer-invoice-parties">
                        <div>
                            <span class="customer-invoice-label">Ditagihkan kepada</span>
                            <strong>{{ $selectedOrder->customer_name }}</strong>
                            @if ($selectedOrder->destination)
                                <span>Tujuan pengiriman: {{ $selectedOrder->destination }}</span>
                            @endif
                        </div>
                        <dl>
                            <div><dt>Tanggal invoice</dt><dd data-invoice-preview-date>{{ today()->translatedFormat('d F Y') }}</dd></div>
                            <div><dt>Nomor pesanan</dt><dd>{{ $selectedOrder->orderNumber() }}</dd></div>
                            <div><dt>Material</dt><dd>{{ $selectedOrder->material_name }}</dd></div>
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
                            <tbody data-invoice-preview-lines>
                                <tr>
                                    <td class="invoice-preview-empty" colspan="5">Pilih perjalanan untuk melihat rincian invoice.</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div class="customer-invoice-total">
                        <span>Total invoice <small data-invoice-preview-count aria-live="polite">0 perjalanan dipilih</small></span>
                        <strong data-invoice-preview-total aria-live="polite">Rp 0</strong>
                    </div>

                    <footer class="customer-invoice-footer">
                        <p>Invoice diterbitkan berdasarkan perjalanan yang telah disetujui Keuangan dan tercantum di atas.</p>
                        <p>Terima kasih atas kepercayaan Anda.</p>
                        <span>Pratinjau ini belum memiliki nomor invoice dan belum diterbitkan.</span>
                    </footer>
                </article>
            @endif
        @endif
    </section>
@endsection
