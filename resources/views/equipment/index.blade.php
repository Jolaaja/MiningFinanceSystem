@extends('layouts.app')

@section('title', 'Data unit')
@section('heading', 'Master unit alat')

@section('content')
    <div class="page-intro page-intro-between">
        <p class="muted">Daftarkan unit agar operator dapat menautkan aktivitas dan pengeluaran. Nonaktifkan unit daripada menghapusnya agar histori tetap utuh.</p>
        <a class="button button-secondary" href="{{ route('expense-categories.index') }}">Kelola kategori biaya</a>
    </div>

    <details class="panel finance-feature-guide" open>
        <summary class="finance-guide-summary">
            <span>
                <strong>Cara memakai Master Unit</strong>
                <small>Tambah unit, pilih hour meter, lalu cek status aktif/nonaktif.</small>
            </span>
            <span aria-hidden="true">⌄</span>
        </summary>
        <div class="finance-guide-steps">
            <div>
                <span>1</span>
                <p><strong>Tambah atau import unit</strong><small>Gunakan formulir manual atau template CSV untuk banyak unit.</small></p>
            </div>
            <div>
                <span>2</span>
                <p><strong>Tentukan hour meter</strong><small>Aktifkan meter hanya untuk unit yang benar-benar mencatat jam kerja.</small></p>
            </div>
            <div>
                <span>3</span>
                <p><strong>Nonaktifkan, jangan hapus</strong><small>Riwayat aktivitas dan pengeluaran tetap terhubung ke unit lama.</small></p>
            </div>
        </div>
    </details>

    <section class="panel finance-shortcuts" aria-labelledby="equipment-shortcuts-heading">
        <div class="panel-heading">
            <div>
                <h3 id="equipment-shortcuts-heading">Shortcut unit</h3>
                <p class="muted">Saring unit berdasarkan status atau penggunaan hour meter.</p>
            </div>
        </div>
        <div class="finance-shortcut-grid finance-shortcut-grid-wide">
            @foreach ([
                'all' => ['label' => 'Semua unit', 'hint' => 'Seluruh unit terdaftar', 'icon' => 'ALL'],
                'active' => ['label' => 'Aktif', 'hint' => 'Siap dipakai', 'icon' => '✓'],
                'inactive' => ['label' => 'Nonaktif', 'hint' => 'Tidak dipakai lagi', 'icon' => '×'],
                'meter' => ['label' => 'Pakai hour meter', 'hint' => 'Unit dengan jam kerja', 'icon' => 'HM'],
            ] as $status => $item)
                <a class="finance-shortcut {{ ($filters['status'] ?? 'all') === $status ? 'active' : '' }}" href="{{ route('equipment.index', ['status' => $status === 'all' ? null : $status, 'q' => $filters['q'] ?? null]) }}">
                    <span aria-hidden="true">{{ $item['icon'] }}</span>
                    <span><strong>{{ $item['label'] }}</strong><small>{{ $item['hint'] }}</small></span>
                    <span class="finance-shortcut-count">{{ number_format($statusCounts[$status], 0, ',', '.') }}</span>
                </a>
            @endforeach
        </div>
    </section>

    <section class="panel">
        <form method="GET" action="{{ route('equipment.index') }}" class="filter-row" role="search" aria-label="Cari unit">
            @if ($filters['status'] ?? null)<input type="hidden" name="status" value="{{ $filters['status'] }}">@endif
            <div class="field filter-search">
                <label for="equipment-search">Cari unit</label>
                <input id="equipment-search" name="q" type="search" value="{{ $filters['q'] ?? '' }}" maxlength="100" placeholder="Kode, nama, atau nomor polisi">
            </div>
            <div class="filter-actions">
                <button class="button button-primary" type="submit">Cari unit</button>
                @if ($hasFilters)<a class="button button-quiet" href="{{ route('equipment.index') }}">Hapus penyaringan</a>@endif
            </div>
        </form>
    </section>

    @if ($errors->has('equipment_import'))
        <div class="alert alert-error" role="alert">{{ $errors->first('equipment_import') }}</div>
    @endif
    <section class="panel form-panel compact-panel">
        <h3>Import daftar unit dari CSV</h3>
        <p class="muted">Unduh template, isi data unit baru, lalu pratinjau sebelum menyimpan. Unit yang sudah ada tidak akan ditimpa; satu file maksimal 1 MB dan 200 baris.</p>
        <p class="form-hint">Kolom jenis memakai kode dump_truck, excavator, loader, atau other. Isi uses_hour_meter dengan 1 atau 0. Hour meter berjalan dicatat melalui aktivitas alat yang disetujui.</p>
        <div class="action-row">
            <a class="button button-secondary button-small" href="{{ route('equipment.import-template') }}">Unduh template CSV</a>
        </div>
        <form method="POST" action="{{ route('equipment.import.preview') }}" enctype="multipart/form-data" class="form-stack">
            @csrf
            <div class="field">
                <label for="equipment_csv">File CSV daftar unit <span class="required">*</span></label>
                <input id="equipment_csv" name="equipment_csv" type="file" accept=".csv,.txt,text/csv,text/plain" required>
                @error('equipment_csv')<small class="field-error">{{ $message }}</small>@enderror
            </div>
            <div class="form-actions"><button class="button button-primary" type="submit">Pratinjau import <span>→</span></button></div>
        </form>
    </section>
    <section class="panel form-panel compact-panel">
        <h3>Tambah unit</h3>
        <form method="POST" action="{{ route('equipment.store') }}" class="form-stack">
            @csrf
            <div class="form-grid">
                <div class="field"><label for="code">Kode unit <span class="required">*</span></label><input id="code" name="code" value="{{ old('code') }}" maxlength="30" placeholder="Contoh: DT-01" required></div>
                <div class="field"><label for="name">Nama unit <span class="required">*</span></label><input id="name" name="name" value="{{ old('name') }}" maxlength="120" placeholder="Contoh: Dump Truck Hino" required></div>
                <div class="field"><label for="type">Jenis alat <span class="required">*</span></label><select id="type" name="type" required>@foreach ($types as $value => $label)<option value="{{ $value }}" @selected(old('type') === $value)>{{ $label }}</option>@endforeach</select></div>
                <div class="field"><label for="plate_number">Nomor polisi <span class="optional">(opsional)</span></label><input id="plate_number" name="plate_number" value="{{ old('plate_number') }}" maxlength="30" placeholder="Contoh: KT 1234 AB"></div>
                <div class="field">
                    <label class="checkbox-label"><input type="hidden" name="uses_hour_meter" value="0"><input type="checkbox" name="uses_hour_meter" value="1" data-meter-toggle @checked(old('uses_hour_meter'))> Unit memakai hour meter</label>
                </div>
            </div>
            <div class="form-actions"><button class="button button-primary" type="submit">Simpan unit <span>→</span></button></div>
        </form>
    </section>

    <section class="panel">
        <div class="panel-heading"><div><h3>Daftar unit</h3><p class="muted">{{ $equipment->total() }} unit terdaftar</p></div></div>
        @if ($equipment->isEmpty())
            <div class="empty-state"><span>⚙</span><strong>Belum ada unit</strong><p>Tambahkan unit pertama menggunakan formulir di atas.</p></div>
        @else
            <div class="table-wrap"><table>
                <thead><tr><th>Kode unit</th><th>Nama</th><th>Jenis</th><th>Nomor polisi</th><th>Hour meter</th><th>Status</th><th>Ubah data</th></tr></thead>
                <tbody>@foreach ($equipment as $unit)
                    <tr>
                        <td><strong>{{ $unit->code }}</strong></td>
                        <td>{{ $unit->name }}</td>
                        <td>{{ $types[$unit->type] ?? 'Lainnya' }}</td>
                        <td>{{ $unit->plate_number ?? '—' }}</td>
                        <td>
                            @if ($unit->uses_hour_meter)
                                {{ $unit->current_hour_meter ?? 'Belum dicatat' }} jam
                            @else
                                <span class="muted">Tidak memakai meter</span>
                            @endif
                        </td>
                        <td><span class="badge {{ $unit->is_active ? 'badge-approved' : 'badge-rejected' }}">{{ $unit->is_active ? 'Aktif' : 'Nonaktif' }}</span></td>
                        <td>
                            <details>
                                <summary>Edit unit</summary>
                                <form method="POST" action="{{ route('equipment.update', $unit) }}" class="form-stack">
                                    @csrf
                                    @method('PATCH')
                                    <div class="field"><label for="code-{{ $unit->id }}">Kode unit</label><input id="code-{{ $unit->id }}" name="code" value="{{ $unit->code }}" maxlength="30" required></div>
                                    <div class="field"><label for="name-{{ $unit->id }}">Nama</label><input id="name-{{ $unit->id }}" name="name" value="{{ $unit->name }}" maxlength="120" required></div>
                                    <div class="field"><label for="type-{{ $unit->id }}">Jenis</label><select id="type-{{ $unit->id }}" name="type" required>@foreach ($types as $value => $label)<option value="{{ $value }}" @selected($unit->type === $value)>{{ $label }}</option>@endforeach</select></div>
                                    <div class="field"><label for="plate-{{ $unit->id }}">Nomor polisi</label><input id="plate-{{ $unit->id }}" name="plate_number" value="{{ $unit->plate_number }}" maxlength="30"></div>
                                    <div class="field"><label class="checkbox-label"><input type="hidden" name="uses_hour_meter" value="0"><input type="checkbox" name="uses_hour_meter" value="1" data-meter-toggle @checked($unit->uses_hour_meter)> Unit memakai hour meter</label></div>
                                    <div class="field"><label class="checkbox-label"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked($unit->is_active)> Unit aktif</label></div>
                                    <button class="button button-secondary button-small" type="submit">Simpan perubahan</button>
                                </form>
                            </details>
                        </td>
                    </tr>
                @endforeach</tbody>
            </table></div>
            <div class="pagination-wrap">{{ $equipment->links() }}</div>
        @endif
    </section>
@endsection
