@extends('layouts.app')

@section('title', 'Ringkasan penggajian')
@section('heading', 'Ringkasan penggajian')

@section('content')
    <div class="page-intro">
        <p class="muted">Ringkasan total per bulan tanpa nama karyawan atau rincian gaji individual. Beban gaji bruto masuk ke Selisih Usaha bulanan berdasarkan bulan payroll.</p>
    </div>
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
