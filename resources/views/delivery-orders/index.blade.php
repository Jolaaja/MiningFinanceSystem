@extends('layouts.app')

@section('title', 'Pesanan pasir')
@section('heading', 'Pesanan pasir')

@section('content')
    <div class="page-intro page-intro-between">
        <p class="muted">Manager Lapangan mengelola data pesanan dan perjalanan. Keuangan memverifikasi pendapatan serta mencatat pembayaran pelanggan dan buktinya.</p>
        @if ($canManageOrders)
            <a class="button button-primary" href="{{ route('delivery-orders.create') }}">＋ Catat pesanan</a>
        @endif
    </div>

    <section class="panel report-filter">
        <form method="GET" action="{{ route('delivery-orders.index') }}" class="filter-row">
            <label for="order-search">Cari pesanan</label>
            <input id="order-search" name="q" type="search" value="{{ $filters['q'] ?? '' }}" maxlength="100" placeholder="Pelanggan, pasir, atau tujuan">
            <button class="button button-secondary button-small" type="submit">Cari</button>
            @if (! empty($filters['q']))
                <a class="button button-quiet button-small" href="{{ route('delivery-orders.index') }}">Hapus penyaringan</a>
            @endif
        </form>
    </section>

    <section class="record-list" aria-label="Daftar pesanan">
        @forelse ($orders as $order)
            @php
                $billedQuantity = (float) ($order->approved_billable_quantity ?? 0);
                $reservedQuantity = (float) ($order->reserved_billable_quantity ?? 0);
                $verificationQuantity = max(0, $reservedQuantity - $billedQuantity);
                $remainingQuantity = max(0, (float) $order->ordered_quantity - $reservedQuantity);
                $depositTarget = $order->depositTarget();
                $depositPaid = (int) ($order->received_amount ?? 0) >= $depositTarget;
            @endphp
            <article class="panel delivery-order-card">
                <div class="record-heading">
                    <div>
                        <span class="eyebrow">{{ $order->orderNumber() }} · {{ $order->order_date->translatedFormat('d M Y') }}</span>
                        <h2>{{ $order->customer_name }}</h2>
                        <p class="muted">{{ $order->material_name }}@if ($order->destination) · Tujuan {{ $order->destination }}@endif</p>
                    </div>
                    <span class="badge {{ $remainingQuantity > 0 ? 'badge-pending' : 'badge-approved' }}">
                        {{ $remainingQuantity > 0 ? 'Masih berjalan' : 'Jumlah terpenuhi' }}
                    </span>
                </div>

                <div class="order-metrics">
                    <div><span>Pesanan</span><strong>{{ number_format((float) $order->ordered_quantity, 2, ',', '.') }} {{ $order->unitLabel() }}</strong></div>
                    <div><span>Ditagihkan</span><strong>{{ number_format($billedQuantity, 2, ',', '.') }} {{ $order->unitLabel() }}</strong></div>
                    <div><span>Menunggu verifikasi/perbaikan</span><strong>{{ number_format($verificationQuantity, 2, ',', '.') }} {{ $order->unitLabel() }}</strong></div>
                    <div><span>Sisa pesanan</span><strong>{{ number_format($remainingQuantity, 2, ',', '.') }} {{ $order->unitLabel() }}</strong></div>
                    @if ($canViewOrderTerms)
                        <div><span>Tarif</span><strong>Rp {{ number_format($order->unit_price, 0, ',', '.') }} / {{ $order->unitLabel() }}</strong></div>
                        <div><span>DP disepakati</span><strong>{{ $order->deposit_percentage }}% · Rp {{ number_format($depositTarget, 0, ',', '.') }}</strong></div>
                        <div><span>Status DP</span><strong>{{ $depositPaid ? 'Terpenuhi' : 'Belum terpenuhi' }}</strong></div>
                    @endif
                    @if ($canViewFinancials)
                        <div><span>Pemasukan tercatat</span><strong>Rp {{ number_format((int) ($order->approved_revenue ?? 0), 0, ',', '.') }}</strong></div>
                    @endif
                </div>

                <div class="form-actions">
                    <a class="button button-secondary button-small" href="{{ route('delivery-orders.show', $order) }}">Lihat rincian →</a>
                    @if ($remainingQuantity > 0 && $depositPaid)
                        @can('submit-deliveries')
                            <a class="button button-quiet button-small" href="{{ route('deliveries.create', ['delivery_order_id' => $order->id]) }}">＋ Catat perjalanan</a>
                        @endcan
                    @endif
                </div>
            </article>
        @empty
            <div class="panel empty-state">
                <span>▤</span>
                <strong>Belum ada pesanan</strong>
                <p>Pesanan pasir akan menjadi acuan jumlah, satuan, dan tarif untuk setiap perjalanan.</p>
                @if ($canManageOrders)
                    <a class="button button-primary" href="{{ route('delivery-orders.create') }}">Catat pesanan pertama</a>
                @endif
            </div>
        @endforelse
    </section>

    <div class="pagination-wrap">{{ $orders->links() }}</div>
@endsection
