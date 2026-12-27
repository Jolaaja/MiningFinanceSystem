@extends('layouts.app')

@section('title', 'Invoice customer')
@section('heading', 'Invoice customer')

@section('content')
    <div class="page-intro page-intro-between">
        <p class="muted">Terbitkan invoice dari perjalanan pesanan atau buat invoice manual untuk tagihan lainnya.</p>
        <div class="filter-actions">
            <a class="button button-secondary" href="{{ route('vehicle-revenue.index') }}">Rekap pemasukan kendaraan harian</a>
            <a class="button button-primary" href="{{ route('customer-invoices.create') }}">Buat invoice</a>
        </div>
    </div>

    <section class="panel" aria-labelledby="vehicle-revenue-shortcut-heading">
        <div class="panel-heading">
            <div>
                <h3 id="vehicle-revenue-shortcut-heading">Pemasukan dari operasional kendaraan</h3>
                <p class="muted">Buka rekap harian DT/CD dari catatan Pengawas, atur tarif berlaku, lalu periksa rincian kendaraan dan fotonya.</p>
            </div>
            <a class="button button-secondary" href="{{ route('vehicle-revenue.index') }}">Buka rekap harian</a>
        </div>
    </section>

    <details class="panel finance-feature-guide" open>
        <summary class="finance-guide-summary">
            <span>
                <strong>Cara memakai Pemasukan</strong>
                <small>Buat invoice dari pesanan atau masukkan rincian tagihan lainnya secara manual.</small>
            </span>
            <span aria-hidden="true">⌄</span>
        </summary>
        <div class="finance-guide-steps">
            <div>
                <span>1</span>
                <p><strong>Pilih sumber invoice</strong><small>Gunakan pesanan untuk perjalanan, atau mode manual untuk tagihan lain.</small></p>
            </div>
            <div>
                <span>2</span>
                <p><strong>Rinci barang / jasa</strong><small>Invoice manual menghitung total otomatis dari jumlah dan harga satuan.</small></p>
            </div>
            <div>
                <span>3</span>
                <p><strong>Cetak dan alokasikan pembayaran</strong><small>Buka invoice untuk mencetak, melihat sisa, atau mengalokasikan pembayaran pelanggan.</small></p>
            </div>
        </div>
    </details>

    <section class="panel finance-shortcuts" aria-labelledby="invoice-shortcuts-heading">
        <div class="panel-heading">
            <div>
                <h3 id="invoice-shortcuts-heading">Shortcut invoice</h3>
                <p class="muted">Saring invoice berdasarkan status pembayaran.</p>
            </div>
        </div>
        <div class="finance-shortcut-grid">
            <a class="finance-shortcut {{ ($filters['status'] ?? null) === null ? 'active' : '' }}" href="{{ route('customer-invoices.index', ['q' => $filters['q'] ?? null]) }}">
                <span aria-hidden="true">ALL</span>
                <span><strong>Semua invoice</strong><small>Seluruh invoice customer</small></span>
                <span class="finance-shortcut-count">{{ number_format($statusCounts['all'], 0, ',', '.') }}</span>
            </a>
            <a class="finance-shortcut {{ ($filters['status'] ?? null) === 'unpaid' ? 'active' : '' }}" href="{{ route('customer-invoices.index', ['status' => 'unpaid', 'q' => $filters['q'] ?? null]) }}">
                <span aria-hidden="true">0%</span>
                <span><strong>Belum dibayar</strong><small>Belum ada alokasi pembayaran</small></span>
                <span class="finance-shortcut-count">{{ number_format($statusCounts['unpaid'], 0, ',', '.') }}</span>
            </a>
            <a class="finance-shortcut {{ ($filters['status'] ?? null) === 'partial' ? 'active' : '' }}" href="{{ route('customer-invoices.index', ['status' => 'partial', 'q' => $filters['q'] ?? null]) }}">
                <span aria-hidden="true">½</span>
                <span><strong>Dibayar sebagian</strong><small>Sudah ada pembayaran, belum lunas</small></span>
                <span class="finance-shortcut-count">{{ number_format($statusCounts['partial'], 0, ',', '.') }}</span>
            </a>
            <a class="finance-shortcut {{ ($filters['status'] ?? null) === 'paid' ? 'active' : '' }}" href="{{ route('customer-invoices.index', ['status' => 'paid', 'q' => $filters['q'] ?? null]) }}">
                <span aria-hidden="true">✓</span>
                <span><strong>Lunas</strong><small>Alokasi memenuhi total invoice</small></span>
                <span class="finance-shortcut-count">{{ number_format($statusCounts['paid'], 0, ',', '.') }}</span>
            </a>
        </div>
    </section>

    <section class="stat-grid" aria-label="Ringkasan invoice">
        <article class="stat-card">
            <div class="stat-label">Total invoice</div>
            <div class="stat-value">{{ number_format($invoiceSummary['count'], 0, ',', '.') }}</div>
            <div class="stat-note">Rp {{ number_format($invoiceSummary['total'], 0, ',', '.') }}</div>
        </article>
        <article class="stat-card">
            <div class="stat-label">Sudah lunas / dibayar</div>
            <div class="stat-value">Rp {{ number_format($invoiceSummary['paid'], 0, ',', '.') }}</div>
            <div class="stat-note">Seluruh pembayaran tercatat</div>
        </article>
        <article class="stat-card">
            <div class="stat-label">Belum lunas</div>
            <div class="stat-value">Rp {{ number_format($invoiceSummary['unpaid'], 0, ',', '.') }}</div>
            <div class="stat-note">Sisa seluruh invoice</div>
        </article>
    </section>

    <section class="panel">
        <form method="GET" action="{{ route('customer-invoices.index') }}" class="filter-row" role="search" aria-label="Cari dan saring invoice customer">
            <div class="field filter-search">
                <label for="invoice-search">Cari invoice</label>
                <input id="invoice-search" name="q" type="search" value="{{ $filters['q'] ?? '' }}" maxlength="100" placeholder="Nomor INV, pelanggan, atau material">
            </div>
            <div class="field">
                <label for="invoice-date-from">Dari tanggal</label>
                <input id="invoice-date-from" name="date_from" type="date" value="{{ $filters['date_from'] ?? '' }}">
            </div>
            <div class="field">
                <label for="invoice-date-to">Sampai tanggal</label>
                <input id="invoice-date-to" name="date_to" type="date" value="{{ $filters['date_to'] ?? '' }}">
            </div>
            <div class="field">
                <label for="invoice-customer">Pelanggan</label>
                <select id="invoice-customer" name="customer">
                    <option value="">Semua pelanggan</option>
                    @foreach ($customers as $customer)
                        <option value="{{ $customer }}" @selected(($filters['customer'] ?? '') === $customer)>{{ $customer }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label for="invoice-status">Status pembayaran</label>
                <select id="invoice-status" name="status">
                    <option value="">Semua status</option>
                    <option value="unpaid" @selected(($filters['status'] ?? '') === 'unpaid')>Belum lunas</option>
                    <option value="partial" @selected(($filters['status'] ?? '') === 'partial')>Dibayar sebagian</option>
                    <option value="paid" @selected(($filters['status'] ?? '') === 'paid')>Lunas</option>
                </select>
            </div>
            <div class="field">
                <label for="invoice-sort">Urutkan</label>
                <select id="invoice-sort" name="sort">
                    <option value="newest" @selected(($filters['sort'] ?? 'newest') === 'newest')>Terbaru</option>
                    <option value="oldest" @selected(($filters['sort'] ?? '') === 'oldest')>Terlama</option>
                    <option value="amount_desc" @selected(($filters['sort'] ?? '') === 'amount_desc')>Total terbesar</option>
                    <option value="amount_asc" @selected(($filters['sort'] ?? '') === 'amount_asc')>Total terkecil</option>
                </select>
            </div>
            <div class="filter-actions">
                <button class="button button-primary" type="submit">Cari invoice</button>
                @if ($hasFilters)
                    <a class="button button-quiet" href="{{ route('customer-invoices.index') }}">Hapus penyaringan</a>
                @endif
            </div>
        </form>
    </section>

    <section class="panel">
        @if ($invoices->isEmpty())
            <div class="empty-state">
                <span>▤</span>
                <strong>Belum ada invoice customer</strong>
                <p>Buat invoice dari perjalanan yang disetujui Keuangan atau terbitkan invoice manual untuk tagihan lain.</p>
                <a class="button button-primary" href="{{ route('customer-invoices.create') }}">Buat invoice pertama</a>
            </div>
        @else
            <div class="table-wrap mobile-card-table-wrap">
                <table class="mobile-card-table invoice-list-table">
                    <thead>
                        <tr>
                            <th>Nomor · tanggal</th>
                            <th>Pelanggan · sumber</th>
                            <th>Jumlah rincian</th>
                            <th>Total invoice</th>
                            <th>Terbayar</th>
                            <th>Sisa piutang</th>
                            <th>Status</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($invoices as $invoice)
                            <tr>
                                <td class="mobile-card-wide">
                                    <span class="mobile-table-label">Nomor invoice</span>
                                    <strong>{{ $invoice->invoiceNumber() }}</strong>
                                    <small>{{ $invoice->invoice_date->translatedFormat('d M Y') }}</small>
                                </td>
                                <td>
                                    <span class="mobile-table-label">Pelanggan</span>
                                    <strong>{{ $invoice->customer_name ?? $invoice->order?->customer_name ?? 'Pelanggan' }}</strong>
                                    @if ($invoice->order)
                                        <small>{{ $invoice->order->orderNumber() }}</small>
                                    @elseif ($invoice->is_vehicle_invoice)
                                        <small>DT/CD operasional</small>
                                    @else
                                        <small>Invoice manual</small>
                                    @endif
                                </td>
                                <td><span class="mobile-table-label">Rincian</span>{{ number_format($invoice->lines_count ?? 0, 0, ',', '.') }}</td>
                                <td class="amount"><span class="mobile-table-label">Total invoice</span>Rp {{ number_format($invoice->totalAmount(), 0, ',', '.') }}</td>
                                <td class="amount"><span class="mobile-table-label">Terbayar</span>Rp {{ number_format($invoice->amountPaid(), 0, ',', '.') }}</td>
                                <td class="amount"><span class="mobile-table-label">Sisa</span>Rp {{ number_format($invoice->remainingAmount(), 0, ',', '.') }}</td>
                                <td><span class="mobile-table-label">Status</span><span class="badge {{ $invoice->paymentStatusBadgeClass() }}">{{ $invoice->paymentStatus() }}</span></td>
                                <td class="mobile-card-actions">
                                    <a class="button button-secondary button-small" href="{{ route('customer-invoices.show', $invoice) }}">Lihat / cetak</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="pagination-wrap">{{ $invoices->links() }}</div>
        @endif
    </section>
@endsection
