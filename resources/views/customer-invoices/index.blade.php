@extends('layouts.app')

@section('title', 'Invoice customer')
@section('heading', 'Invoice customer')

@section('content')
    <div class="page-intro page-intro-between">
        <p class="muted">Terbitkan invoice dari perjalanan pesanan atau buat invoice manual untuk tagihan lainnya.</p>
        <a class="button button-primary" href="{{ route('customer-invoices.create') }}">＋ Buat invoice</a>
    </div>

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

    <section class="panel">
        <form method="GET" action="{{ route('customer-invoices.index') }}" class="filter-row" role="search" aria-label="Cari dan saring invoice customer">
            @if ($filters['status'] ?? null)<input type="hidden" name="status" value="{{ $filters['status'] }}">@endif
            <div class="field filter-search">
                <label for="invoice-search">Cari invoice</label>
                <input id="invoice-search" name="q" type="search" value="{{ $filters['q'] ?? '' }}" maxlength="100" placeholder="Nomor INV, pelanggan, atau material">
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
            <div class="table-wrap">
                <table>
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
                                <td>
                                    <strong>{{ $invoice->invoiceNumber() }}</strong>
                                    <small>{{ $invoice->invoice_date->translatedFormat('d M Y') }}</small>
                                </td>
                                <td>
                                    <strong>{{ $invoice->customer_name ?? $invoice->order?->customer_name ?? 'Pelanggan' }}</strong>
                                    @if ($invoice->order)
                                        <small>{{ $invoice->order->orderNumber() }}</small>
                                    @else
                                        <small>Invoice manual</small>
                                    @endif
                                </td>
                                <td>{{ number_format($invoice->lines_count ?? 0, 0, ',', '.') }}</td>
                                <td class="amount">Rp {{ number_format($invoice->totalAmount(), 0, ',', '.') }}</td>
                                <td class="amount">Rp {{ number_format($invoice->amountPaid(), 0, ',', '.') }}</td>
                                <td class="amount">Rp {{ number_format($invoice->remainingAmount(), 0, ',', '.') }}</td>
                                <td><span class="badge {{ $invoice->paymentStatusBadgeClass() }}">{{ $invoice->paymentStatus() }}</span></td>
                                <td>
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
