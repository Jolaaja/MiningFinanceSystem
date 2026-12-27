@extends('layouts.app')

@section('title', 'Daftar LPJ')
@section('heading', 'Daftar LPJ')

@section('content')
    <div class="page-intro page-intro-between">
        <p class="muted">Tampilkan seluruh laporan pertanggungjawaban harian dan bulanan beserta status persetujuannya.</p>
        @if (auth()->user()->role === 'finance')
            <a class="button button-primary" href="{{ route('lpjs.create') }}">＋ Buat LPJ</a>
        @endif
    </div>

    <section class="panel finance-shortcuts">
        <div class="panel-heading"><div><h3>Status LPJ</h3><p class="muted">Ringkasan dokumen LPJ.</p></div></div>
        <div class="finance-shortcut-grid finance-shortcut-grid-wide">
            @foreach ($statuses as $status => $label)
                <a class="finance-shortcut {{ ($filters['status'] ?? '') === $status ? 'active' : '' }}" href="{{ route('lpjs.index', ['status' => $status]) }}">
                    <span aria-hidden="true">{{ strtoupper(substr($status, 0, 2)) }}</span>
                    <span><strong>{{ $label }}</strong><small>Dokumen berstatus {{ strtolower($label) }}</small></span>
                    <span class="finance-shortcut-count">{{ number_format($statusCounts[$status] ?? 0, 0, ',', '.') }}</span>
                </a>
            @endforeach
        </div>
    </section>

    <section class="panel">
        <form method="GET" action="{{ route('lpjs.index') }}" class="filter-row" role="search">
            <div class="field filter-search">
                <label for="lpj-search">Cari nomor LPJ</label>
                <input id="lpj-search" name="q" type="search" value="{{ $filters['q'] ?? '' }}" maxlength="100" placeholder="Nomor LPJ atau pembuat">
            </div>
            <div class="field">
                <label for="lpj-type">Jenis</label>
                <select id="lpj-type" name="type">
                    <option value="">Semua jenis</option>
                    @foreach ($types as $value => $label)
                        <option value="{{ $value }}" @selected(($filters['type'] ?? '') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label for="lpj-status">Status</label>
                <select id="lpj-status" name="status">
                    <option value="">Semua status</option>
                    @foreach ($statuses as $value => $label)
                        <option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label for="lpj-date-from">Dari periode</label>
                <input id="lpj-date-from" name="date_from" type="date" value="{{ $filters['date_from'] ?? '' }}">
            </div>
            <div class="field">
                <label for="lpj-date-to">Sampai periode</label>
                <input id="lpj-date-to" name="date_to" type="date" value="{{ $filters['date_to'] ?? '' }}">
            </div>
            <div class="filter-actions">
                <button class="button button-primary" type="submit">Cari LPJ</button>
                @if ($hasFilters)<a class="button button-quiet" href="{{ route('lpjs.index') }}">Reset</a>@endif
            </div>
        </form>

        @if ($lpjs->isEmpty())
            <div class="empty-state">
                <strong>Belum ada LPJ</strong>
                <p>LPJ harian atau bulanan yang dibuat akan muncul di sini.</p>
            </div>
        @else
            <div class="table-wrap mobile-card-table-wrap">
                <table class="mobile-card-table">
                    <thead><tr><th>Nomor LPJ</th><th>Jenis & periode</th><th>Dibuat oleh</th><th>Total pengeluaran</th><th>Status</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($lpjs as $lpj)
                            <tr>
                                <td class="mobile-card-wide"><span class="mobile-table-label">Nomor LPJ</span><strong>{{ $lpj->lpj_number }}</strong></td>
                                <td><span class="mobile-table-label">Periode</span>{{ $types[$lpj->lpj_type] }}<small>{{ $lpj->period_start->translatedFormat('d M Y') }} – {{ $lpj->period_end->translatedFormat('d M Y') }}</small></td>
                                <td><span class="mobile-table-label">Dibuat oleh</span>{{ $lpj->creator->name }}</td>
                                <td class="amount"><span class="mobile-table-label">Total</span>Rp {{ number_format($lpj->total_expense, 0, ',', '.') }}</td>
                                <td><span class="mobile-table-label">Status</span><span class="badge badge-{{ $lpj->status }}">{{ $statuses[$lpj->status] }}</span></td>
                                <td class="mobile-card-actions">
                                    <a class="button button-secondary button-small table-actions" href="{{ route('lpjs.show', $lpj) }}">Lihat detail</a>
                                    <a class="button button-quiet button-small table-actions" href="{{ route('lpjs.pdf', $lpj) }}" target="_blank" rel="noopener">Unduh PDF</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="pagination-wrap">{{ $lpjs->links() }}</div>
        @endif
    </section>
@endsection
