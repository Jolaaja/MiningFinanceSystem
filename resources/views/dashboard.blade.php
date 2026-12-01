@extends('layouts.app')

@section('title', 'Ringkasan')
@section('heading', 'Ringkasan operasional')

@section('content')
    <section class="welcome-row">
        <div>
            <h2>Halo, {{ auth()->user()->name }} <span class="wave">✦</span></h2>
            <p class="muted">{{ $canReview ? 'Pantau aktivitas unit dan pengeluaran perusahaan hari ini.' : 'Catat aktivitas alat dan pengeluaran operasional dengan mudah.' }}</p>
        </div>
        <div class="action-row">
            <a class="button button-secondary" href="{{ route('work-logs.create') }}">＋ Catat aktivitas</a>
            <a class="button button-primary" href="{{ route('expenses.create') }}">＋ Catat pengeluaran</a>
        </div>
    </section>

    <section class="stat-grid" aria-label="Statistik ringkasan">
        <article class="stat-card">
            <div class="stat-icon icon-green">Rp</div>
            <div class="stat-label">Pengeluaran disetujui · bulan ini</div>
            <div class="stat-value">Rp {{ number_format($approvedExpenseTotal, 0, ',', '.') }}</div>
            <div class="stat-note">Hanya transaksi yang telah disetujui</div>
        </article>
        <article class="stat-card">
            <div class="stat-icon icon-amber">◷</div>
            <div class="stat-label">Menunggu tinjauan</div>
            <div class="stat-value">{{ number_format($pendingExpenseCount + $pendingWorkLogCount, 0, ',', '.') }} <span class="stat-unit">pengajuan</span></div>
            <div class="stat-note">{{ number_format($pendingExpenseCount, 0, ',', '.') }} pengeluaran · {{ number_format($pendingWorkLogCount, 0, ',', '.') }} aktivitas alat</div>
        </article>
        <article class="stat-card">
            <div class="stat-icon icon-blue">⚙</div>
            <div class="stat-label">Unit aktif</div>
            <div class="stat-value">{{ number_format($activeEquipmentCount, 0, ',', '.') }} <span class="stat-unit">unit</span></div>
            <div class="stat-note">Alat yang tersedia untuk dicatat</div>
        </article>
        <article class="stat-card">
            <div class="stat-icon icon-purple">▤</div>
            <div class="stat-label">Aktivitas hari ini</div>
            <div class="stat-value">{{ number_format($todayWorkLogCount, 0, ',', '.') }} <span class="stat-unit">catatan</span></div>
            <div class="stat-note">Laporan aktivitas alat</div>
        </article>
    </section>

    <section class="content-grid">
        <article class="panel">
            <div class="panel-heading">
                <div><h3>Pengeluaran terbaru</h3><p class="muted">Catatan yang paling baru dikirim</p></div>
                <a class="text-link" href="{{ route('expenses.index') }}">Lihat semua →</a>
            </div>
            @if ($recentExpenses->isEmpty())
                <div class="empty-state"><span>↗</span><strong>Belum ada pengeluaran</strong><p>Pengajuan baru akan muncul di sini.</p></div>
            @else
                <div class="table-wrap">
                    <table>
                        <thead><tr><th>Tanggal &amp; keterangan</th><th>Unit</th><th>Jumlah</th><th>Status</th></tr></thead>
                        <tbody>
                        @foreach ($recentExpenses as $expense)
                            <tr>
                                <td><strong>{{ $expense->category->name }}</strong><small>{{ $expense->expense_date->format('d M Y') }} · {{ $expense->description }}</small></td>
                                <td>{{ $expense->equipment?->code ?? 'Umum' }}</td>
                                <td class="amount">Rp {{ number_format($expense->amount, 0, ',', '.') }}</td>
                                <td><span class="badge badge-{{ $expense->status }}">{{ ['pending' => 'Menunggu', 'approved' => 'Disetujui', 'rejected' => 'Ditolak'][$expense->status] }}</span></td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </article>
        <article class="panel">
            <div class="panel-heading">
                <div><h3>Aktivitas alat terbaru</h3><p class="muted">Laporan jam operasional</p></div>
                <a class="text-link" href="{{ route('work-logs.index') }}">Lihat semua →</a>
            </div>
            @if ($recentWorkLogs->isEmpty())
                <div class="empty-state"><span>◷</span><strong>Belum ada aktivitas</strong><p>Laporan operator akan muncul di sini.</p></div>
            @else
                <div class="activity-list">
                @foreach ($recentWorkLogs as $log)
                    <div class="activity-item">
                        <span class="activity-dot"></span>
                        <div><strong>{{ $log->equipment->code }} · {{ $log->equipment->name }}</strong><small>{{ $log->work_date->format('d M Y') }} {{ substr($log->start_time, 0, 5) }}–{{ $log->endDate()->format('d M Y') }} {{ substr($log->end_time, 0, 5) }} · {{ $log->durationLabel() }} · {{ $log->operator->name }}</small></div>
                        <span class="badge badge-{{ $log->status }}">{{ ['pending' => 'Menunggu', 'approved' => 'Disetujui', 'rejected' => 'Ditolak'][$log->status] }}</span>
                    </div>
                @endforeach
                </div>
            @endif
        </article>
    </section>
@endsection
