@extends('layouts.app')

@section('title', 'Kategori biaya')
@section('heading', 'Kategori pengeluaran')

@section('content')
    <div class="page-intro page-intro-between">
        <p class="muted">Kelola pilihan kategori pengeluaran. Kategori yang sudah dipakai tidak dihapus; nonaktifkan agar tidak muncul pada pengajuan baru.</p>
        <a class="button button-secondary" href="{{ route('equipment.index') }}">Kelola data unit</a>
    </div>

    <details class="panel finance-feature-guide" open>
        <summary class="finance-guide-summary">
            <span>
                <strong>Cara memakai Kategori Biaya</strong>
                <small>Kelola nama kategori untuk pengeluaran dan dana, lalu nonaktifkan jika tidak lagi digunakan.</small>
            </span>
            <span aria-hidden="true">⌄</span>
        </summary>
        <div class="finance-guide-steps">
            <div>
                <span>1</span>
                <p><strong>Tambah kategori</strong><small>Gunakan nama singkat yang mudah dikenali pengguna.</small></p>
            </div>
            <div>
                <span>2</span>
                <p><strong>Cari atau saring</strong><small>Gunakan shortcut aktif/nonaktif dan pencarian nama kategori.</small></p>
            </div>
            <div>
                <span>3</span>
                <p><strong>Nonaktifkan, jangan hapus</strong><small>Histori transaksi dan anggaran tetap terhubung ke kategori lama.</small></p>
            </div>
        </div>
    </details>

    <section class="panel finance-shortcuts" aria-labelledby="category-shortcuts-heading">
        <div class="panel-heading">
            <div>
                <h3 id="category-shortcuts-heading">Shortcut kategori</h3>
                <p class="muted">Saring kategori berdasarkan status aktif.</p>
            </div>
        </div>
        <div class="finance-shortcut-grid">
            @foreach ([
                'all' => ['label' => 'Semua', 'hint' => 'Seluruh kategori', 'icon' => 'ALL'],
                'active' => ['label' => 'Aktif', 'hint' => 'Bisa dipilih transaksi baru', 'icon' => '✓'],
                'inactive' => ['label' => 'Nonaktif', 'hint' => 'Tidak dipakai pengajuan baru', 'icon' => '×'],
            ] as $status => $item)
                <a class="finance-shortcut {{ ($filters['status'] ?? 'all') === $status ? 'active' : '' }}" href="{{ route('expense-categories.index', ['status' => $status === 'all' ? null : $status, 'q' => $filters['q'] ?? null]) }}">
                    <span aria-hidden="true">{{ $item['icon'] }}</span>
                    <span><strong>{{ $item['label'] }}</strong><small>{{ $item['hint'] }}</small></span>
                    <span class="finance-shortcut-count">{{ number_format($statusCounts[$status], 0, ',', '.') }}</span>
                </a>
            @endforeach
        </div>
    </section>

    <section class="panel">
        <form method="GET" action="{{ route('expense-categories.index') }}" class="filter-row" role="search" aria-label="Cari kategori biaya">
            @if ($filters['status'] ?? null)<input type="hidden" name="status" value="{{ $filters['status'] }}">@endif
            <div class="field filter-search">
                <label for="category-search">Cari kategori</label>
                <input id="category-search" name="q" type="search" value="{{ $filters['q'] ?? '' }}" maxlength="100" placeholder="Nama kategori">
            </div>
            <div class="filter-actions">
                <button class="button button-primary" type="submit">Cari kategori</button>
                @if ($hasFilters)<a class="button button-quiet" href="{{ route('expense-categories.index') }}">Hapus penyaringan</a>@endif
            </div>
        </form>
    </section>

    <section class="panel form-panel compact-panel" aria-labelledby="create-category-heading">
        <div class="panel-heading">
            <div>
                <h3 id="create-category-heading">Tambah kategori</h3>
                <p class="muted">Gunakan nama yang mudah dikenali operator dan tim keuangan.</p>
            </div>
        </div>
        <form method="POST" action="{{ route('expense-categories.store') }}" class="form-stack">
            @csrf
            <div class="field">
                <label for="name">Nama kategori <span class="required">*</span></label>
                <input id="name" name="name" value="{{ old('name') }}" maxlength="255" required>
                @error('name')<small class="field-error">{{ $message }}</small>@enderror
            </div>
            <div class="form-actions"><button class="button button-primary" type="submit">Simpan kategori</button></div>
        </form>
    </section>

    <section class="panel" aria-labelledby="category-list-heading">
        <div class="panel-heading">
            <div>
                <h3 id="category-list-heading">Kategori terdaftar</h3>
                <p class="muted">{{ $categories->total() }} kategori · histori transaksi tetap terhubung</p>
            </div>
        </div>

        @forelse ($categories as $category)
            <article class="panel user-record">
                <div class="user-record-heading">
                    <div class="user-record-identity">
                        <h3>{{ $category->name }}</h3>
                        <p>{{ number_format($category->expenses_count, 0, ',', '.') }} transaksi terkait</p>
                    </div>
                    <span class="badge {{ $category->is_active ? 'badge-approved' : 'badge-rejected' }}">
                        {{ $category->is_active ? 'Aktif' : 'Nonaktif' }}
                    </span>
                </div>
                @if ($category->expenses_count > 0)
                    <p class="form-hint">Mengubah nama kategori juga mengubah label kategori pada laporan histori. Perubahan tetap tercatat di riwayat aktivitas.</p>
                @endif
                <form method="POST" action="{{ route('expense-categories.update', $category) }}" class="user-update-form">
                    @csrf
                    @method('PATCH')
                    <div class="field">
                        <label for="category-name-{{ $category->id }}">Nama kategori</label>
                        <input id="category-name-{{ $category->id }}" name="name" value="{{ $category->name }}" maxlength="255" required>
                    </div>
                    <div class="field">
                        <span class="field-label">Status kategori</span>
                        <label class="checkbox-label">
                            <input type="hidden" name="is_active" value="0">
                            <input type="checkbox" name="is_active" value="1" @checked($category->is_active)>
                            Kategori aktif untuk pengajuan baru
                        </label>
                    </div>
                    <div class="user-update-action">
                        <button class="button button-secondary" type="submit">Simpan perubahan</button>
                    </div>
                </form>
            </article>
        @empty
            <div class="empty-state">
                <strong>Belum ada kategori biaya</strong>
                <p>Tambahkan kategori yang digunakan untuk mengelompokkan pengeluaran.</p>
            </div>
        @endforelse

        <div class="pagination-wrap">{{ $categories->links() }}</div>
    </section>
@endsection
