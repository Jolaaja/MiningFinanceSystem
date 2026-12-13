@extends('layouts.app')

@section('title', 'Invoice customer')
@section('heading', 'Invoice customer')

@section('content')
    <div class="page-intro page-intro-between">
        <p class="muted">Terbitkan invoice dari satu atau beberapa perjalanan yang disetujui Keuangan dan belum pernah ditagihkan.</p>
        <a class="button button-primary" href="{{ route('customer-invoices.create') }}">＋ Buat invoice</a>
    </div>

    <section class="panel">
        @if ($invoices->isEmpty())
            <div class="empty-state">
                <span>▤</span>
                <strong>Belum ada invoice customer</strong>
                <p>Invoice dapat dibuat setelah nilai pendapatan perjalanan pesanan disetujui Keuangan.</p>
                <a class="button button-primary" href="{{ route('customer-invoices.create') }}">Buat invoice pertama</a>
            </div>
        @else
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Nomor · tanggal</th>
                            <th>Pelanggan · pesanan</th>
                            <th>Jumlah perjalanan</th>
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
                                    <strong>{{ $invoice->order->customer_name }}</strong>
                                    <small>{{ $invoice->order->orderNumber() }}</small>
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
