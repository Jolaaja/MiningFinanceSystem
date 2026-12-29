@extends('layouts.app')

@section('title', 'Buat LPJ')
@section('heading', 'Buat LPJ')

@section('content')
    <div class="page-intro">
        <p class="muted">Pilih LPJ harian atau bulanan. Sistem mengambil pengeluaran disetujui beserta bukti transaksi secara otomatis.</p>
    </div>

    <section class="panel form-panel">
        <div class="panel-heading">
            <div><h3>BUAT LPJ NKM</h3><p class="muted">Tidak perlu memasukkan ulang nominal atau mengunggah ulang bukti.</p></div>
        </div>

        <form method="GET" action="{{ route('lpjs.create') }}" class="form-stack">
            <fieldset class="lpj-type-fieldset">
                <legend>Jenis LPJ</legend>
                <label><input type="radio" name="lpj_type" value="daily" @checked($type === 'daily')> Harian</label>
                <label><input type="radio" name="lpj_type" value="monthly" @checked($type === 'monthly')> Bulanan</label>
            </fieldset>
            <div class="form-grid">
                @if ($type === 'daily')
                    <div class="field">
                        <label for="lpj-date">Pilih tanggal</label>
                        <input id="lpj-date" name="date" type="date" max="{{ today()->toDateString() }}" value="{{ $date }}">
                        @error('date')<small class="field-error">{{ $message }}</small>@enderror
                    </div>
                @else
                    <div class="field">
                        <label for="lpj-month">Pilih bulan</label>
                        <input id="lpj-month" name="month" type="month" max="{{ now()->format('Y-m') }}" value="{{ $month }}">
                        @error('month')<small class="field-error">{{ $message }}</small>@enderror
                    </div>
                @endif
            </div>
            <div class="form-actions">
                <button class="button button-primary" type="submit">Buat Preview LPJ</button>
            </div>
        </form>

        @if ($expenses->isEmpty())
            <div class="empty-state">
                <strong>Tidak ada pengeluaran pada periode ini</strong>
                <p>Pilih tanggal atau bulan lain yang memiliki pengeluaran disetujui.</p>
            </div>
        @else
            <section class="lpj-preview-card" aria-live="polite">
                <div class="lpj-preview-heading">
                    <div><strong>NKM</strong><h3>LAPORAN PERTANGGUNGJAWABAN</h3></div>
                    <span class="badge badge-pending">{{ $type === 'daily' ? 'Harian' : 'Bulanan' }}</span>
                </div>
                <p class="lpj-preview-period">
                    {{ $type === 'daily'
                        ? $periodStart->translatedFormat('d F Y')
                        : $periodStart->translatedFormat('F Y') }}
                </p>
                <h4>Rincian Pengeluaran</h4>
                <div class="table-wrap">
                    <table>
                        <thead><tr><th>No.</th><th>Keterangan</th><th>Nominal</th></tr></thead>
                        <tbody>
                            @foreach ($expenseGroups as $index => $group)
                                <tr><td>{{ $index + 1 }}</td><td>{{ $group['category'] }}<small>{{ $group['count'] }} transaksi</small></td><td>Rp {{ number_format($group['total'], 0, ',', '.') }}</td></tr>
                            @endforeach
                            <tr><th colspan="2">Total Pengeluaran</th><th>Rp {{ number_format($totalExpense, 0, ',', '.') }}</th></tr>
                        </tbody>
                    </table>
                </div>
                <h4>Rincian Transaksi</h4>
                <div class="table-wrap">
                    <table>
                        <thead><tr><th>No.</th><th>Tanggal</th><th>Kategori &amp; keterangan</th><th>Nominal</th></tr></thead>
                        <tbody>
                            @foreach ($expenses as $index => $expense)
                                <tr>
                                    <td>{{ $index + 1 }}</td>
                                    <td>{{ $expense->expense_date->translatedFormat('d M Y') }}</td>
                                    <td>{{ $expense->category->name }}<small>{{ $expense->description }}</small></td>
                                    <td>Rp {{ number_format($expense->amount, 0, ',', '.') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="lpj-evidence-summary">
                    <strong>Bukti transaksi</strong>
                    <span>{{ $expenses->sum(fn ($expense) => (int) filled($expense->evidence_path) + (int) filled($expense->payment_evidence_path)) }} lampiran tersedia</span>
                </div>
            </section>

            <form method="POST" action="{{ route('lpjs.store') }}" class="form-stack">
                @csrf
                <input type="hidden" name="lpj_type" value="{{ $type }}">
                @if ($type === 'daily')
                    <input type="hidden" name="date" value="{{ $periodStart->toDateString() }}">
                @else
                    <input type="hidden" name="month" value="{{ $periodStart->format('Y-m') }}">
                @endif
                @error('lpj_type')<small class="field-error">{{ $message }}</small>@enderror
                <div class="form-actions">
                    <button class="button button-primary" type="submit">Simpan Draft &amp; Lihat Preview</button>
                </div>
            </form>
        @endif
    </section>
@endsection
