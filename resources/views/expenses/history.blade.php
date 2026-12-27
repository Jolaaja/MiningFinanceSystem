@extends('layouts.app')

@section('title', 'Riwayat Pengeluaran')
@section('heading', 'Riwayat Pengeluaran')

@section('content')
    <div class="page-intro page-intro-between">
        <p class="muted">Lihat transaksi pengeluaran yang diproses, termasuk status persetujuan dan realisasi pembayaran.</p>
        <a class="button button-primary" href="{{ route('expenses.create') }}">＋ Ajukan pengeluaran</a>
    </div>

    <section class="stat-grid expense-summary-grid">
        <article class="stat-card">
            <div class="stat-label">Total transaksi dibayar</div>
            <div class="stat-value">Rp {{ number_format($historySummary['paid_total'], 0, ',', '.') }}</div>
            <div class="stat-note">Seluruh pengeluaran dengan pembayaran tercatat</div>
        </article>
        <article class="stat-card">
            <div class="stat-label">Jumlah transaksi dibayar</div>
            <div class="stat-value">{{ number_format($historySummary['paid_count'], 0, ',', '.') }}</div>
            <div class="stat-note">Status sudah dibayar</div>
        </article>
    </section>

    <section class="panel">
        <form method="GET" action="{{ route('expenses.history') }}" class="filter-row" role="search">
            <div class="field filter-search">
                <label for="history-search">Cari pengeluaran</label>
                <input id="history-search" name="q" type="search" value="{{ $filters['q'] ?? '' }}" maxlength="100" placeholder="Nama, kategori, atau keterangan">
            </div>
            <div class="field">
                <label for="history-date-from">Dari tanggal</label>
                <input id="history-date-from" name="date_from" type="date" value="{{ $filters['date_from'] ?? '' }}">
            </div>
            <div class="field">
                <label for="history-date-to">Sampai tanggal</label>
                <input id="history-date-to" name="date_to" type="date" value="{{ $filters['date_to'] ?? '' }}">
            </div>
            <div class="field">
                <label for="history-status">Status</label>
                <select id="history-status" name="status">
                    <option value="">Semua status</option>
                    @foreach ($statuses as $value => $label)
                        <option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="filter-actions">
                <button class="button button-primary" type="submit">Cari riwayat</button>
                @if ($hasFilters)
                    <a class="button button-quiet" href="{{ route('expenses.history') }}">Reset</a>
                @endif
            </div>
        </form>

        @if ($expenses->isEmpty())
            <div class="empty-state">
                <strong>Belum ada riwayat pengeluaran</strong>
                <p>Transaksi pengeluaran yang diajukan akan tampil di sini.</p>
            </div>
        @else
            <div class="table-wrap mobile-card-table-wrap">
                <table class="mobile-card-table expense-history-table">
                    <thead>
                        <tr><th>Pengeluaran</th><th>Tanggal</th><th>Pengaju</th><th>Status</th><th>Pembayaran</th><th></th></tr>
                    </thead>
                    <tbody>
                        @foreach ($expenses as $expense)
                            <tr>
                                <td class="mobile-card-wide">
                                    <span class="mobile-table-label">Pengeluaran</span>
                                    <strong>{{ $expense->category->name }}</strong>
                                    <small>{{ $expense->description }}</small>
                                    <small>Rp {{ number_format($expense->amount, 0, ',', '.') }}</small>
                                </td>
                                <td><span class="mobile-table-label">Tanggal</span>{{ $expense->expense_date->translatedFormat('d M Y') }}</td>
                                <td><span class="mobile-table-label">Pengaju</span>{{ $expense->submitter->name }}</td>
                                <td><span class="mobile-table-label">Status</span><span class="badge badge-{{ $expense->status }}">{{ $statuses[$expense->status] }}</span></td>
                                <td>
                                    <span class="mobile-table-label">Pembayaran</span>
                                    @if ($expense->paid_date)
                                        <span class="badge badge-approved">Sudah dibayar</span>
                                        <small>{{ $expense->paid_date->translatedFormat('d M Y') }} · {{ $expense->paymentMethodLabel() }}</small>
                                    @elseif ($expense->status === 'approved')
                                        <span class="badge badge-pending">Belum dibayar</span>
                                    @elseif ($expense->status === 'rejected')
                                        <span class="badge badge-rejected">Ditolak</span>
                                    @else
                                        <span class="muted">Menunggu persetujuan</span>
                                    @endif
                                </td>
                                <td class="mobile-card-actions">
                                    <a class="button button-secondary button-small table-actions" href="{{ route('expenses.show', $expense) }}">Lihat detail</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="pagination-wrap">{{ $expenses->links() }}</div>
        @endif
    </section>
@endsection
