@extends('layouts.app')

@section('title', 'Pembayaran Pelanggan')
@section('heading', 'Pembayaran Pelanggan')

@section('content')
    <div class="page-intro page-intro-between">
        <p class="muted">Catat penerimaan, periksa bukti, dan pantau riwayat pembayaran invoice.</p>
        <a class="button button-primary" href="{{ route('customer-payments.create') }}">＋ Catat pembayaran</a>
    </div>

    <section class="stat-grid" aria-label="Ringkasan pembayaran">
        <article class="stat-card">
            <div class="stat-label">Jumlah transaksi</div>
            <div class="stat-value">{{ number_format($paymentSummary['count'], 0, ',', '.') }}</div>
            <div class="stat-note">Pembayaran manual tercatat</div>
        </article>
        <article class="stat-card">
            <div class="stat-label">Total diterima</div>
            <div class="stat-value">Rp {{ number_format($paymentSummary['total'], 0, ',', '.') }}</div>
            <div class="stat-note">Transfer + tunai</div>
        </article>
        <article class="stat-card">
            <div class="stat-label">Transfer / Tunai</div>
            <div class="stat-value">Rp {{ number_format($paymentSummary['transfer'], 0, ',', '.') }}</div>
            <div class="stat-note">Tunai Rp {{ number_format($paymentSummary['cash'], 0, ',', '.') }}</div>
        </article>
    </section>

    <section class="panel">
        <form method="GET" action="{{ route('customer-payments.index') }}" class="filter-row" role="search">
            <div class="field filter-search">
                <label for="payment-search">Cari pembayaran</label>
                <input id="payment-search" name="q" type="search" value="{{ $filters['q'] ?? '' }}" maxlength="100" placeholder="Nomor invoice, pelanggan, atau referensi">
            </div>
            <div class="field">
                <label for="payment-date-from">Dari tanggal</label>
                <input id="payment-date-from" name="date_from" type="date" value="{{ $filters['date_from'] ?? '' }}">
            </div>
            <div class="field">
                <label for="payment-date-to">Sampai tanggal</label>
                <input id="payment-date-to" name="date_to" type="date" value="{{ $filters['date_to'] ?? '' }}">
            </div>
            <div class="field">
                <label for="payment-customer">Pelanggan</label>
                <select id="payment-customer" name="customer">
                    <option value="">Semua pelanggan</option>
                    @foreach ($customers as $customer)
                        <option value="{{ $customer }}" @selected(($filters['customer'] ?? '') === $customer)>{{ $customer }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label for="payment-method">Metode</label>
                <select id="payment-method" name="method">
                    <option value="">Semua metode</option>
                    <option value="transfer" @selected(($filters['method'] ?? '') === 'transfer')>Transfer</option>
                    <option value="cash" @selected(($filters['method'] ?? '') === 'cash')>Tunai</option>
                </select>
            </div>
            <div class="filter-actions">
                <button class="button button-primary" type="submit">Cari pembayaran</button>
                @if ($hasFilters)
                    <a class="button button-quiet" href="{{ route('customer-payments.index') }}">Reset</a>
                @endif
            </div>
        </form>
    </section>

    <section class="panel">
        @if ($payments->isEmpty() && $orderPayments->isEmpty())
            <div class="empty-state">
                <strong>Belum ada pembayaran</strong>
                <p>Pembayaran invoice manual dan penerimaan pesanan akan tampil di sini.</p>
                <a class="button button-primary" href="{{ route('customer-payments.create') }}">Catat pembayaran pertama</a>
            </div>
        @endif

        @if ($payments->isNotEmpty())
            <div class="panel-heading">
                <div><h3>Pembayaran invoice manual</h3><p class="muted">Pembayaran yang dicatat langsung pada invoice non-pesanan.</p></div>
            </div>
            <div class="table-wrap mobile-card-table-wrap">
                <table class="mobile-card-table payment-list-table">
                    <thead>
                        <tr>
                            <th>Nomor transaksi</th>
                            <th>Invoice</th>
                            <th>Pelanggan</th>
                            <th>Tanggal</th>
                            <th>Metode</th>
                            <th>Jumlah</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($payments as $payment)
                            <tr>
                                <td class="mobile-card-wide"><span class="mobile-table-label">Nomor transaksi</span><strong>PMT-{{ str_pad((string) $payment->id, 6, '0', STR_PAD_LEFT) }}</strong></td>
                                <td><span class="mobile-table-label">Invoice</span>{{ $payment->invoice->invoiceNumber() }}</td>
                                <td><span class="mobile-table-label">Pelanggan</span>{{ $payment->invoice->customer_name ?? 'Pelanggan' }}</td>
                                <td><span class="mobile-table-label">Tanggal</span>{{ $payment->payment_date->translatedFormat('d M Y') }}</td>
                                <td><span class="mobile-table-label">Metode</span>{{ $payment->paymentMethodLabel() }}</td>
                                <td class="amount"><span class="mobile-table-label">Jumlah</span>Rp {{ number_format($payment->amount, 0, ',', '.') }}</td>
                                <td class="mobile-card-actions"><a class="button button-secondary button-small table-actions" href="{{ route('customer-payments.show', $payment) }}">Detail</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="pagination-wrap">{{ $payments->links() }}</div>
        @endif

        @if ($orderPayments->isNotEmpty())
            <div class="panel-heading">
                <div><h3>Penerimaan dari pesanan</h3><p class="muted">Pembayaran pesanan tetap dicatat di pesanan, termasuk alokasinya ke invoice.</p></div>
            </div>
            <div class="table-wrap mobile-card-table-wrap">
                <table class="mobile-card-table payment-list-table">
                    <thead>
                        <tr>
                            <th>Nomor transaksi</th>
                            <th>Pesanan / invoice</th>
                            <th>Pelanggan</th>
                            <th>Tanggal</th>
                            <th>Metode</th>
                            <th>Jumlah</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($orderPayments as $payment)
                            <tr>
                                <td class="mobile-card-wide"><span class="mobile-table-label">Nomor transaksi</span><strong>PS-{{ str_pad((string) $payment->id, 6, '0', STR_PAD_LEFT) }}</strong></td>
                                <td>
                                    <span class="mobile-table-label">Pesanan / invoice</span>
                                    <a class="text-link" href="{{ route('delivery-orders.show', $payment->order) }}">{{ $payment->order->orderNumber() }}</a>
                                    @foreach ($payment->invoiceAllocations as $allocation)
                                        <small>{{ $allocation->invoice->invoiceNumber() }} · Rp {{ number_format($allocation->amount, 0, ',', '.') }}</small>
                                    @endforeach
                                </td>
                                <td><span class="mobile-table-label">Pelanggan</span>{{ $payment->order->customer_name }}</td>
                                <td><span class="mobile-table-label">Tanggal</span>{{ $payment->payment_date->translatedFormat('d M Y') }}</td>
                                <td><span class="mobile-table-label">Metode</span>{{ $payment->paymentMethodLabel() }}</td>
                                <td class="amount"><span class="mobile-table-label">Jumlah</span>Rp {{ number_format($payment->amount, 0, ',', '.') }}</td>
                                <td class="mobile-card-actions"><a class="button button-secondary button-small table-actions" href="{{ route('delivery-orders.show', $payment->order) }}">Detail</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="pagination-wrap">{{ $orderPayments->links() }}</div>
        @endif
    </section>
@endsection
