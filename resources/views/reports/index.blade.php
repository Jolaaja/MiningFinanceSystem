@extends('layouts.app')

@section('title', 'Laporan bulanan')
@section('heading', 'Laporan keuangan')

@section('content')
    <div class="page-intro page-intro-between">
        <p class="muted">Rekap pengeluaran, status pengajuan, kategori, dan unit per bulan.</p>
        <a class="button button-primary" href="{{ route('reports.export', ['month' => $month]) }}">↓ Unduh CSV</a>
    </div>
    <section class="panel report-filter">
        <form method="GET" action="{{ route('reports.index') }}" class="filter-row">
            <label for="month">Periode laporan</label>
            <input id="month" name="month" type="month" value="{{ $month }}" required>
            <button class="button button-secondary button-small" type="submit">Tampilkan</button>
        </form>
    </section>

    <section class="stat-grid report-stats">
        <article class="stat-card">
            <div class="stat-icon icon-green">Rp</div>
            <div class="stat-label">Total disetujui</div>
            <div class="stat-value">Rp {{ number_format($approvedTotal, 0, ',', '.') }}</div>
            <div class="stat-note">Semua pengeluaran yang disetujui pada periode ini</div>
        </article>
        <article class="stat-card">
            <div class="stat-icon icon-green">✓</div>
            <div class="stat-label">Sudah dibayar</div>
            <div class="stat-value">Rp {{ number_format($paidTotal, 0, ',', '.') }}</div>
            <div class="stat-note">Pembayaran yang sudah dicatat</div>
        </article>
        <article class="stat-card">
            <div class="stat-icon icon-amber">◷</div>
            <div class="stat-label">Menunggu pembayaran</div>
            <div class="stat-value">Rp {{ number_format($unpaidApprovedTotal, 0, ',', '.') }}</div>
            <div class="stat-note">Sudah disetujui, belum dibayar</div>
        </article>
        <article class="stat-card">
            <div class="stat-icon icon-amber">◷</div>
            <div class="stat-label">Menunggu tinjauan</div>
            <div class="stat-value">{{ number_format($pendingCount, 0, ',', '.') }} <span class="stat-unit">pengajuan</span></div>
            <div class="stat-note">Belum masuk ke total disetujui</div>
        </article>
    </section>

    <section class="report-grid">
        <article class="panel">
            <div class="panel-heading"><div><h3>Pengeluaran per kategori</h3><p class="muted">Transaksi yang disetujui</p></div></div>
            @forelse ($byCategory as $item)
                <div class="report-line"><span>{{ $item->category->name }}</span><strong>Rp {{ number_format($item->total, 0, ',', '.') }}</strong></div>
            @empty
                <p class="muted">Belum ada transaksi disetujui pada periode ini.</p>
            @endforelse
        </article>
        <article class="panel">
            <div class="panel-heading"><div><h3>Pengeluaran per unit</h3><p class="muted">Biaya yang dapat dikaitkan ke alat</p></div></div>
            @forelse ($byEquipment as $item)
                <div class="report-line"><span>{{ $item->equipment?->code ?? 'Pengeluaran umum' }}</span><strong>Rp {{ number_format($item->total, 0, ',', '.') }}</strong></div>
            @empty
                <p class="muted">Belum ada transaksi disetujui pada periode ini.</p>
            @endforelse
        </article>
    </section>

    <section class="panel report-daily">
        <div class="panel-heading"><div><h3>Rekap harian</h3><p class="muted">Total transaksi yang disetujui per tanggal</p></div></div>
        @forelse ($byDay as $item)
            <div class="report-line"><span>{{ \Carbon\Carbon::parse($item->expense_date)->translatedFormat('d F Y') }}</span><strong>Rp {{ number_format($item->total, 0, ',', '.') }}</strong></div>
        @empty
            <p class="muted">Belum ada transaksi disetujui pada periode ini.</p>
        @endforelse
    </section>

    <section class="panel">
        <div class="panel-heading"><div><h3>Daftar transaksi</h3><p class="muted">Termasuk pengajuan menunggu dan ditolak</p></div></div>
        @if ($expenses->isEmpty())
            <div class="empty-state"><span>▤</span><strong>Belum ada transaksi</strong><p>Data akan muncul setelah pengeluaran dicatat.</p></div>
        @else
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Tanggal</th><th>Kategori &amp; keterangan</th><th>Unit</th><th>Pengaju</th><th>Jumlah</th><th>Persetujuan</th><th>Pembayaran</th></tr></thead>
                    <tbody>@foreach ($expenses as $expense)
                        <tr>
                            <td>{{ $expense->expense_date->format('d M Y') }}</td>
                            <td><strong>{{ $expense->category->name }}</strong><small>{{ $expense->description }}</small></td>
                            <td>{{ $expense->equipment?->code ?? 'Umum' }}</td>
                            <td>{{ $expense->submitter->name }}</td>
                            <td class="amount">Rp {{ number_format($expense->amount, 0, ',', '.') }}</td>
                            <td><span class="badge badge-{{ $expense->status }}">{{ ['pending' => 'Menunggu', 'approved' => 'Disetujui', 'rejected' => 'Ditolak'][$expense->status] }}</span></td>
                            <td>
                                @if ($expense->status === 'approved' && $expense->paid_date)
                                    <span class="badge badge-approved">Sudah dibayar</span>
                                    <small>{{ $expense->paid_date->format('d M Y') }} · {{ $expense->payer?->name ?? 'Pencatat dihapus' }}</small>
                                    @if ($expense->payment_reference)<small>Ref: {{ $expense->payment_reference }}</small>@endif
                                @elseif ($expense->status === 'approved')
                                    <span class="badge badge-pending">Belum dibayar</span>
                                @else
                                    <span class="muted">-</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach</tbody>
                </table>
            </div>
            <div class="pagination-wrap">{{ $expenses->links() }}</div>
        @endif
    </section>
@endsection
