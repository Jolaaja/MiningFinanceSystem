@extends('layouts.app')

@section('title', 'Anggaran bulanan')
@section('heading', 'Anggaran bulanan')

@section('content')
    <div class="page-intro">
        <p class="muted">Atur batas per kategori dan bulan. Realisasi hanya menghitung pengeluaran yang sudah disetujui; peringatan tidak menghentikan pengajuan.</p>
    </div>

    <details class="panel finance-feature-guide" open>
        <summary class="finance-guide-summary">
            <span>
                <strong>Cara memakai Anggaran</strong>
                <small>Atur batas bulanan, pilih status, lalu pantau realisasi pengeluaran disetujui.</small>
            </span>
            <span aria-hidden="true">⌄</span>
        </summary>
        <div class="finance-guide-steps">
            <div>
                <span>1</span>
                <p><strong>Pilih bulan</strong><small>Tentukan periode yang akan diperbarui atau diperiksa.</small></p>
            </div>
            <div>
                <span>2</span>
                <p><strong>Atur batas kategori</strong><small>Satu kategori per bulan akan diperbarui bila anggarannya sudah ada.</small></p>
            </div>
            <div>
                <span>3</span>
                <p><strong>Pantau status</strong><small>Warning 80%, batas tercapai 100%, atau terlampaui di atas 100%.</small></p>
            </div>
        </div>
    </details>

    <section class="panel finance-shortcuts" aria-labelledby="budget-shortcuts-heading">
        <div class="panel-heading">
            <div>
                <h3 id="budget-shortcuts-heading">Shortcut anggaran</h3>
                <p class="muted">Tampilkan kategori berdasarkan status realisasi bulan terpilih.</p>
            </div>
        </div>
        <div class="finance-shortcut-grid finance-shortcut-grid-wide">
            @foreach ([
                'all' => ['label' => 'Semua', 'hint' => 'Seluruh anggaran bulan', 'icon' => 'ALL'],
                'on_track' => ['label' => 'Dalam batas', 'hint' => 'Belum mendekati limit', 'icon' => '✓'],
                'warning' => ['label' => 'Mendekati batas', 'hint' => 'Sudah mencapai 80%', 'icon' => '80'],
                'limit_reached' => ['label' => 'Batas tercapai', 'hint' => 'Realisasi mencapai 100%', 'icon' => '100'],
                'exceeded' => ['label' => 'Terlampaui', 'hint' => 'Realisasi di atas batas', 'icon' => '!'],
            ] as $status => $item)
                @php
                    $count = $status === 'all'
                        ? $allBudgetStatuses->count()
                        : $allBudgetStatuses->where('status', $status)->count();
                @endphp
                <a class="finance-shortcut {{ $statusFilter === $status ? 'active' : '' }}" href="{{ route('budgets.index', ['month' => $month, 'status' => $status === 'all' ? null : $status]) }}">
                    <span aria-hidden="true">{{ $item['icon'] }}</span>
                    <span><strong>{{ $item['label'] }}</strong><small>{{ $item['hint'] }}</small></span>
                    <span class="finance-shortcut-count">{{ number_format($count, 0, ',', '.') }}</span>
                </a>
            @endforeach
        </div>
    </section>

    <section class="panel form-panel compact-panel" aria-labelledby="budget-form-heading">
        <div class="panel-heading">
            <div>
                <h3 id="budget-form-heading">Atur anggaran kategori</h3>
                <p class="muted">Menyimpan kategori dan bulan yang sama akan memperbarui anggaran yang ada.</p>
            </div>
        </div>
        @if ($categories->isEmpty())
            <div class="alert alert-info" role="status">Belum ada kategori aktif untuk dianggarkan. Tambahkan atau aktifkan kategori biaya terlebih dahulu.</div>
        @else
            <form method="POST" action="{{ route('budgets.store') }}" class="form-stack">
                @csrf
                <div class="form-grid">
                    <div class="field">
                        <label for="expense_category_id">Kategori <span class="required">*</span></label>
                        <select id="expense_category_id" name="expense_category_id" required>
                            <option value="">Pilih kategori</option>
                            @foreach ($categories as $category)
                                <option value="{{ $category->id }}" @selected(old('expense_category_id') == $category->id)>{{ $category->name }}</option>
                            @endforeach
                        </select>
                        @error('expense_category_id')<small class="field-error">{{ $message }}</small>@enderror
                    </div>
                    <div class="field">
                        <label for="budget_month">Bulan anggaran <span class="required">*</span></label>
                        <input id="budget_month" name="budget_month" type="month" value="{{ old('budget_month', $month) }}" required>
                        @error('budget_month')<small class="field-error">{{ $message }}</small>@enderror
                    </div>
                    <div class="field">
                        <label for="amount">Batas anggaran (Rp) <span class="required">*</span></label>
                        <input id="amount" name="amount" type="number" min="1" step="1" value="{{ old('amount') }}" placeholder="Contoh: 5000000" required>
                        @error('amount')<small class="field-error">{{ $message }}</small>@enderror
                    </div>
                </div>
                <div class="form-actions"><button class="button button-primary" type="submit">Simpan anggaran</button></div>
            </form>
        @endif
    </section>

    <section class="panel" aria-labelledby="budget-status-heading">
        <div class="panel-heading">
            <div>
                <h3 id="budget-status-heading">Realisasi per kategori</h3>
                <p class="muted">{{ \Carbon\CarbonImmutable::parse($month.'-01')->translatedFormat('F Y') }}</p>
            </div>
            <form method="GET" action="{{ route('budgets.index') }}" class="filter-row">
                <label for="month">Pilih bulan</label>
                <input id="month" name="month" type="month" value="{{ $month }}" required>
                @if ($statusFilter !== 'all')<input type="hidden" name="status" value="{{ $statusFilter }}">@endif
                <button class="button button-secondary button-small" type="submit">Tampilkan</button>
            </form>
        </div>

        @forelse ($budgetStatuses as $status)
            <article class="report-line">
                <div>
                    <strong>{{ $status['budget']->category->name }}</strong>
                    <small>Rp {{ number_format($status['actual'], 0, ',', '.') }} dari Rp {{ number_format($status['budget']->amount, 0, ',', '.') }}</small>
                    <progress value="{{ min(100, $status['percentage']) }}" max="100" aria-label="Anggaran {{ $status['budget']->category->name }} terpakai {{ $status['percentage'] }} persen"></progress>
                </div>
                <div>
                    <strong>{{ $status['percentage'] }}%</strong>
                    <span class="badge {{ $status['status'] === 'exceeded' ? 'badge-rejected' : (in_array($status['status'], ['warning', 'limit_reached'], true) ? 'badge-pending' : 'badge-approved') }}">
                        {{ $status['status'] === 'exceeded' ? 'Terlampaui' : ($status['status'] === 'limit_reached' ? 'Batas tercapai' : ($status['status'] === 'warning' ? 'Mendekati batas' : 'Dalam batas')) }}
                    </span>
                </div>
            </article>
        @empty
            <div class="empty-state">
                <strong>Belum ada anggaran untuk bulan ini</strong>
                <p>Pilih kategori dan batas anggaran untuk mulai memantau realisasi.</p>
            </div>
        @endforelse
    </section>
@endsection
