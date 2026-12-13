@extends('layouts.app')

@section('title', 'Ringkasan penggajian')
@section('heading', 'Ringkasan penggajian')

@section('content')
    <div class="page-intro">
        <p class="muted">Ringkasan total per bulan tanpa nama karyawan atau rincian gaji individual. Beban gaji bruto masuk ke Selisih Usaha bulanan berdasarkan bulan payroll.</p>
    </div>

    <details class="panel finance-feature-guide" open>
        <summary class="finance-guide-summary">
            <span>
                <strong>Cara memakai Ringkasan Penggajian</strong>
                <small>Pilih periode lalu baca total gaji tanpa melihat rincian karyawan.</small>
            </span>
            <span aria-hidden="true">⌄</span>
        </summary>
        <div class="finance-guide-steps">
            <div>
                <span>1</span>
                <p><strong>Pilih periode</strong><small>Gunakan bulan payroll untuk melihat total periode tersebut.</small></p>
            </div>
            <div>
                <span>2</span>
                <p><strong>Baca komponen total</strong><small>Cocokkan gaji pokok, tambahan, potongan, dan total bersih.</small></p>
            </div>
            <div>
                <span>3</span>
                <p><strong>Periksa status pembayaran</strong><small>Total sudah dibayar dan belum dibayar tampil terpisah.</small></p>
            </div>
        </div>
    </details>

    <section class="panel finance-shortcuts" aria-labelledby="payroll-summary-shortcuts-heading">
        <div class="panel-heading">
            <div>
                <h3 id="payroll-summary-shortcuts-heading">Shortcut ringkasan</h3>
                <p class="muted">Akses cepat ke ringkasan periode dan laporan usaha.</p>
            </div>
        </div>
        <div class="finance-shortcut-grid">
            <a class="finance-shortcut active" href="{{ route('payrolls.summary', ['month' => $month]) }}">
                <span aria-hidden="true">GJ</span>
                <span><strong>Bulan terpilih</strong><small>{{ \Carbon\CarbonImmutable::parse($month.'-01')->translatedFormat('F Y') }}</small></span>
                <span aria-hidden="true">›</span>
            </a>
            <a class="finance-shortcut" href="{{ route('reports.index', ['period' => 'month', 'month' => $month]) }}">
                <span aria-hidden="true">LK</span>
                <span><strong>Laporan usaha</strong><small>Lihat beban gaji dan selisih usaha</small></span>
                <span aria-hidden="true">›</span>
            </a>
            <a class="finance-shortcut" href="{{ route('notifications.index') }}">
                <span aria-hidden="true">!</span>
                <span><strong>Notifikasi</strong><small>Periksa keputusan atau tindak lanjut</small></span>
                <span aria-hidden="true">›</span>
            </a>
        </div>
    </section>

    <section class="panel report-filter">
        <form method="GET" action="{{ route('payrolls.summary') }}" class="filter-row">
            <label for="summary-month">Periode</label>
            <input id="summary-month" name="month" type="month" value="{{ $month }}" required>
            <button class="button button-secondary button-small" type="submit">Tampilkan</button>
        </form>
    </section>
    <section class="stat-grid report-stats" aria-label="Ringkasan total penggajian">
        <article class="stat-card">
            <div class="stat-icon icon-blue">👥</div>
            <div class="stat-label">Penggajian tersusun</div>
            <div class="stat-value">{{ number_format($summary['count'], 0, ',', '.') }}</div>
            <div class="stat-note">Periode {{ \Carbon\CarbonImmutable::parse($month.'-01')->translatedFormat('F Y') }}</div>
        </article>
        <article class="stat-card">
            <div class="stat-icon icon-blue">Rp</div>
            <div class="stat-label">Total gaji pokok</div>
            <div class="stat-value">Rp {{ number_format($summary['base_salary_total'], 0, ',', '.') }}</div>
            <div class="stat-note">Snapshot gaji bulanan seluruh karyawan</div>
        </article>
        <article class="stat-card">
            <div class="stat-icon icon-green">＋</div>
            <div class="stat-label">Penghasilan tambahan</div>
            <div class="stat-value">Rp {{ number_format($summary['earning_total'], 0, ',', '.') }}</div>
            <div class="stat-note">Komponen manual</div>
        </article>
        <article class="stat-card">
            <div class="stat-icon icon-amber">−</div>
            <div class="stat-label">Total potongan</div>
            <div class="stat-value">Rp {{ number_format($summary['deduction_total'], 0, ',', '.') }}</div>
            <div class="stat-note">Komponen manual</div>
        </article>
        <article class="stat-card">
            <div class="stat-icon icon-purple">Σ</div>
            <div class="stat-label">Total gaji bersih</div>
            <div class="stat-value">Rp {{ number_format($summary['net_total'], 0, ',', '.') }}</div>
            <div class="stat-note">Nilai seluruh penggajian periode ini</div>
        </article>
        <article class="stat-card">
            <div class="stat-icon icon-green">✓</div>
            <div class="stat-label">Sudah dibayar</div>
            <div class="stat-value">Rp {{ number_format($summary['paid_total'], 0, ',', '.') }}</div>
            <div class="stat-note">{{ number_format($summary['paid_count'], 0, ',', '.') }} penggajian</div>
        </article>
        <article class="stat-card">
            <div class="stat-icon icon-amber">◷</div>
            <div class="stat-label">Belum dibayar</div>
            <div class="stat-value">Rp {{ number_format($summary['unpaid_total'], 0, ',', '.') }}</div>
            <div class="stat-note">{{ number_format($summary['unpaid_count'], 0, ',', '.') }} penggajian</div>
        </article>
    </section>
@endsection
