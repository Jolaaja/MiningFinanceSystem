@extends('layouts.app')

@section('title', 'Penggajian')
@section('heading', 'Penggajian bulanan')

@section('content')
    <div class="page-intro page-intro-between">
        <p class="muted">Susun gaji pokok bulanan dengan komponen tambahan atau potongan manual. Satu penggajian dapat dibuat untuk setiap karyawan per bulan. Beban gaji bruto masuk ke Selisih Usaha pada laporan bulanan berdasarkan bulan payroll.</p>
        <a class="button button-primary" href="{{ route('payrolls.create', ['month' => $month]) }}">＋ Susun penggajian</a>
    </div>

    <details class="panel finance-feature-guide" open>
        <summary class="finance-guide-summary">
            <span>
                <strong>Cara memakai Penggajian</strong>
                <small>Susun gaji, periksa komponen, lalu catat pembayaran dengan bukti.</small>
            </span>
            <span aria-hidden="true">⌄</span>
        </summary>
        <div class="finance-guide-steps">
            <div>
                <span>1</span>
                <p><strong>Pilih bulan payroll</strong><small>Periksa periode yang akan disusun dan karyawan aktif yang tersedia.</small></p>
            </div>
            <div>
                <span>2</span>
                <p><strong>Periksa komponen</strong><small>Cocokkan gaji pokok, tambahan, potongan, dan total bersih.</small></p>
            </div>
            <div>
                <span>3</span>
                <p><strong>Catat pembayaran</strong><small>Setelah dibayar, pilih metode, tanggal, dan unggah bukti. Data kemudian terkunci.</small></p>
            </div>
        </div>
    </details>

    <section class="panel finance-shortcuts" aria-labelledby="payroll-shortcuts-heading">
        <div class="panel-heading">
            <div>
                <h3 id="payroll-shortcuts-heading">Shortcut penggajian</h3>
                <p class="muted">Buka penggajian sesuai status pembayaran pada bulan terpilih.</p>
            </div>
        </div>
        <div class="finance-shortcut-grid">
            <a class="finance-shortcut {{ ($filters['status'] ?? 'all') === 'all' ? 'active' : '' }}" href="{{ route('payrolls.index', ['month' => $month]) }}">
                <span aria-hidden="true">ALL</span>
                <span><strong>Semua payroll</strong><small>Seluruh penggajian bulan ini</small></span>
                <span class="finance-shortcut-count">{{ number_format($statusCounts['all'], 0, ',', '.') }}</span>
            </a>
            <a class="finance-shortcut {{ ($filters['status'] ?? null) === 'unpaid' ? 'active' : '' }}" href="{{ route('payrolls.index', ['month' => $month, 'status' => 'unpaid']) }}">
                <span aria-hidden="true">◷</span>
                <span><strong>Belum dibayar</strong><small>Perlu dicatat pembayarannya</small></span>
                <span class="finance-shortcut-count">{{ number_format($statusCounts['unpaid'], 0, ',', '.') }}</span>
            </a>
            <a class="finance-shortcut {{ ($filters['status'] ?? null) === 'paid' ? 'active' : '' }}" href="{{ route('payrolls.index', ['month' => $month, 'status' => 'paid']) }}">
                <span aria-hidden="true">✓</span>
                <span><strong>Sudah dibayar</strong><small>Data pembayaran sudah terkunci</small></span>
                <span class="finance-shortcut-count">{{ number_format($statusCounts['paid'], 0, ',', '.') }}</span>
            </a>
            <a class="finance-shortcut" href="{{ route('employees.index') }}">
                <span aria-hidden="true">K</span>
                <span><strong>Data karyawan</strong><small>Periksa gaji pokok dan status aktif</small></span>
                <span aria-hidden="true">›</span>
            </a>
        </div>
    </section>

    <section class="panel report-filter">
        <form method="GET" action="{{ route('payrolls.index') }}" class="filter-row">
            <label for="payroll-month">Periode penggajian</label>
            <input id="payroll-month" name="month" type="month" value="{{ $month }}" required>
            @if ($filters['status'] ?? null)<input type="hidden" name="status" value="{{ $filters['status'] }}">@endif
            <button class="button button-secondary button-small" type="submit">Tampilkan</button>
        </form>
    </section>

    <section class="stat-grid report-stats" aria-label="Ringkasan penggajian bulan terpilih">
        <article class="stat-card">
            <div class="stat-icon icon-blue">Rp</div>
            <div class="stat-label">Total gaji pokok</div>
            <div class="stat-value">Rp {{ number_format($summary['base_salary_total'], 0, ',', '.') }}</div>
            <div class="stat-note">{{ number_format($summary['count'], 0, ',', '.') }} penggajian disusun</div>
        </article>
        <article class="stat-card">
            <div class="stat-icon icon-green">＋</div>
            <div class="stat-label">Penghasilan tambahan</div>
            <div class="stat-value">Rp {{ number_format($summary['earning_total'], 0, ',', '.') }}</div>
            <div class="stat-note">Tunjangan, lembur, bonus, dan komponen manual lain</div>
        </article>
        <article class="stat-card">
            <div class="stat-icon icon-amber">−</div>
            <div class="stat-label">Total potongan</div>
            <div class="stat-value">Rp {{ number_format($summary['deduction_total'], 0, ',', '.') }}</div>
            <div class="stat-note">Dimasukkan manual oleh Keuangan</div>
        </article>
        <article class="stat-card">
            <div class="stat-icon icon-purple">Σ</div>
            <div class="stat-label">Total bersih</div>
            <div class="stat-value">Rp {{ number_format($summary['net_total'], 0, ',', '.') }}</div>
            <div class="stat-note">Gaji pokok + penghasilan tambahan − potongan</div>
        </article>
        <article class="stat-card">
            <div class="stat-icon icon-green">✓</div>
            <div class="stat-label">Sudah dibayar</div>
            <div class="stat-value">Rp {{ number_format($summary['paid_total'], 0, ',', '.') }}</div>
            <div class="stat-note">{{ number_format($summary['paid_count'], 0, ',', '.') }} karyawan</div>
        </article>
        <article class="stat-card">
            <div class="stat-icon icon-amber">◷</div>
            <div class="stat-label">Belum dibayar</div>
            <div class="stat-value">Rp {{ number_format($summary['unpaid_total'], 0, ',', '.') }}</div>
            <div class="stat-note">{{ number_format($summary['unpaid_count'], 0, ',', '.') }} karyawan</div>
        </article>
    </section>

    <section class="panel" aria-labelledby="payroll-list-heading">
        <div class="panel-heading">
            <div>
                <h3 id="payroll-list-heading">Rincian penggajian</h3>
                <p class="muted">{{ \Carbon\CarbonImmutable::parse($month.'-01')->translatedFormat('F Y') }}</p>
            </div>
        </div>
        @if ($payrolls->isEmpty())
            <div class="empty-state">
                <strong>Belum ada penggajian untuk bulan ini</strong>
                <p>Buat penggajian dari data karyawan aktif untuk mulai mencatat gaji bulanan.</p>
                <a class="button button-secondary button-small" href="{{ route('payrolls.create', ['month' => $month]) }}">Susun penggajian</a>
            </div>
        @else
            <div class="table-wrap mobile-card-table-wrap">
                <table class="mobile-card-table">
                    <thead><tr><th>Karyawan</th><th>Gaji pokok</th><th>Tambahan / potongan</th><th>Total bersih</th><th>Status pembayaran</th><th>Rincian</th></tr></thead>
                    <tbody>
                    @foreach ($payrolls as $payroll)
                        <tr>
                            <td class="mobile-card-wide">
                                <span class="mobile-table-label" aria-hidden="true">Karyawan</span>
                                <strong>{{ $payroll->employee_name }}</strong>
                                <small>Gaji bulan {{ $payroll->payroll_month->translatedFormat('F Y') }}</small>
                            </td>
                            <td class="amount"><span class="mobile-table-label" aria-hidden="true">Gaji pokok</span>Rp {{ number_format($payroll->base_salary_amount, 0, ',', '.') }}</td>
                            <td>
                                <span class="mobile-table-label" aria-hidden="true">Tambahan / potongan</span>
                                <small>Tambahan Rp {{ number_format($payroll->earningTotal(), 0, ',', '.') }}</small>
                                <small>Potongan Rp {{ number_format($payroll->deductionTotal(), 0, ',', '.') }}</small>
                            </td>
                            <td class="amount"><span class="mobile-table-label" aria-hidden="true">Total bersih</span>Rp {{ number_format($payroll->netAmount(), 0, ',', '.') }}</td>
                            <td>
                                <span class="mobile-table-label" aria-hidden="true">Pembayaran</span>
                                @if ($payroll->status === \App\Models\Payroll::STATUS_PAID)
                                    <span class="badge badge-approved">Sudah dibayar</span>
                                    <small>{{ $payroll->paid_date->translatedFormat('d M Y') }} · {{ $payroll->paymentMethodLabel() }}</small>
                                @else
                                    <span class="badge badge-pending">Belum dibayar</span>
                                @endif
                            </td>
                            <td class="mobile-card-actions">
                                <span class="mobile-table-label" aria-hidden="true">Rincian</span>
                                <a class="button button-secondary button-small" href="{{ route('payrolls.show', $payroll) }}">Buka penggajian</a>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="pagination-wrap">{{ $payrolls->links() }}</div>
        @endif
    </section>
@endsection
