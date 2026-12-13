@extends('layouts.app')

@section('title', 'Data kendaraan')
@section('heading', 'Master kendaraan')

@section('content')
    <div class="page-intro">
        <p class="muted">Daftarkan kendaraan yang dapat dipilih Manager Lapangan. Nonaktifkan kendaraan daripada menghapusnya agar riwayat perjalanan tetap utuh; perubahan data kendaraan tidak mengubah snapshot perjalanan lama.</p>
    </div>

    <details class="panel finance-feature-guide" open>
        <summary class="finance-guide-summary">
            <span>
                <strong>Cara memakai Master Kendaraan</strong>
                <small>Tambahkan kendaraan, cek status, lalu nonaktifkan jika tidak lagi dipakai.</small>
            </span>
            <span aria-hidden="true">⌄</span>
        </summary>
        <div class="finance-guide-steps">
            <div>
                <span>1</span>
                <p><strong>Tambah kendaraan</strong><small>Pilih jenis dan isi nomor polisi yang belum terdaftar.</small></p>
            </div>
            <div>
                <span>2</span>
                <p><strong>Gunakan shortcut status</strong><small>Cari kendaraan aktif atau nonaktif dengan cepat.</small></p>
            </div>
            <div>
                <span>3</span>
                <p><strong>Nonaktifkan, jangan hapus</strong><small>Riwayat perjalanan lama tetap tersimpan saat kendaraan dinonaktifkan.</small></p>
            </div>
        </div>
    </details>

    <section class="panel finance-shortcuts" aria-labelledby="vehicle-shortcuts-heading">
        <div class="panel-heading">
            <div>
                <h3 id="vehicle-shortcuts-heading">Shortcut kendaraan</h3>
                <p class="muted">Saring kendaraan berdasarkan status aktif.</p>
            </div>
        </div>
        <div class="finance-shortcut-grid">
            @foreach ([
                'all' => ['label' => 'Semua', 'hint' => 'Seluruh kendaraan', 'icon' => 'ALL'],
                'active' => ['label' => 'Aktif', 'hint' => 'Siap dipakai', 'icon' => '✓'],
                'inactive' => ['label' => 'Nonaktif', 'hint' => 'Tidak dipakai lagi', 'icon' => '×'],
            ] as $status => $item)
                <a class="finance-shortcut {{ ($filters['status'] ?? 'all') === $status ? 'active' : '' }}" href="{{ route('vehicles.index', ['status' => $status === 'all' ? null : $status, 'q' => $filters['q'] ?? null]) }}">
                    <span aria-hidden="true">{{ $item['icon'] }}</span>
                    <span><strong>{{ $item['label'] }}</strong><small>{{ $item['hint'] }}</small></span>
                    <span class="finance-shortcut-count">{{ number_format($statusCounts[$status], 0, ',', '.') }}</span>
                </a>
            @endforeach
        </div>
    </section>

    <section class="panel">
        <form method="GET" action="{{ route('vehicles.index') }}" class="filter-row" role="search" aria-label="Cari kendaraan">
            @if ($filters['status'] ?? null)<input type="hidden" name="status" value="{{ $filters['status'] }}">@endif
            <div class="field filter-search">
                <label for="vehicle-search">Cari nomor polisi</label>
                <input id="vehicle-search" name="q" type="search" value="{{ $filters['q'] ?? '' }}" maxlength="100" placeholder="Contoh: KT 1234 AB">
            </div>
            <div class="filter-actions">
                <button class="button button-primary" type="submit">Cari kendaraan</button>
                @if ($hasFilters)<a class="button button-quiet" href="{{ route('vehicles.index') }}">Hapus penyaringan</a>@endif
            </div>
        </form>
    </section>

    <section class="panel form-panel compact-panel">
        <h3>Tambah kendaraan</h3>
        <form method="POST" action="{{ route('vehicles.store') }}" class="form-stack">
            @csrf
            <div class="form-grid">
                <div class="field">
                    <label for="vehicle_type">Jenis kendaraan <span class="required">*</span></label>
                    <select id="vehicle_type" name="vehicle_type" required>
                        <option value="">Pilih jenis kendaraan</option>
                        @foreach ($vehicleTypes as $value => $label)
                            <option value="{{ $value }}" @selected(old('vehicle_type') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('vehicle_type')<small class="field-error">{{ $message }}</small>@enderror
                </div>
                <div class="field">
                    <label for="plate_number">Nomor polisi <span class="required">*</span></label>
                    <input id="plate_number" name="plate_number" value="{{ old('plate_number') }}" maxlength="32" placeholder="Contoh: KT 1234 AB" autocomplete="off" autocapitalize="characters" spellcheck="false" required>
                    @error('plate_number')<small class="field-error">{{ $message }}</small>@enderror
                </div>
            </div>
            <div class="form-actions"><button class="button button-primary" type="submit">Simpan kendaraan <span>→</span></button></div>
        </form>
    </section>

    <section class="panel">
        <div class="panel-heading">
            <div><h3>Daftar kendaraan</h3><p class="muted">{{ $vehicles->total() }} kendaraan terdaftar</p></div>
        </div>
        @if ($vehicles->isEmpty())
            <div class="empty-state"><span>🚚</span><strong>Belum ada kendaraan</strong><p>Tambahkan kendaraan pertama menggunakan formulir di atas.</p></div>
        @else
            <div class="table-wrap"><table>
                <thead><tr><th>Jenis kendaraan</th><th>Nomor polisi</th><th>Status</th><th>Ubah data</th></tr></thead>
                <tbody>
                    @foreach ($vehicles as $vehicle)
                        <tr>
                            <td>{{ $vehicleTypes[$vehicle->vehicle_type] ?? 'Jenis tidak valid' }}</td>
                            <td><strong>{{ $vehicle->plate_number }}</strong></td>
                            <td><span class="badge {{ $vehicle->is_active ? 'badge-approved' : 'badge-rejected' }}">{{ $vehicle->is_active ? 'Aktif' : 'Nonaktif' }}</span></td>
                            <td>
                                <details>
                                    <summary>Edit kendaraan</summary>
                                    <form method="POST" action="{{ route('vehicles.update', $vehicle) }}" class="form-stack">
                                        @csrf
                                        @method('PATCH')
                                        <div class="field">
                                            <label for="vehicle-type-{{ $vehicle->id }}">Jenis kendaraan</label>
                                            <select id="vehicle-type-{{ $vehicle->id }}" name="vehicle_type" required>
                                                @foreach ($vehicleTypes as $value => $label)
                                                    <option value="{{ $value }}" @selected($vehicle->vehicle_type === $value)>{{ $label }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="field">
                                            <label for="plate-number-{{ $vehicle->id }}">Nomor polisi</label>
                                            <input id="plate-number-{{ $vehicle->id }}" name="plate_number" value="{{ $vehicle->plate_number }}" maxlength="32" autocomplete="off" autocapitalize="characters" spellcheck="false" required>
                                        </div>
                                        <div class="field">
                                            <label class="checkbox-label"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked($vehicle->is_active)> Kendaraan aktif</label>
                                        </div>
                                        <button class="button button-secondary button-small" type="submit">Simpan perubahan</button>
                                    </form>
                                </details>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
            <div class="pagination-wrap">{{ $vehicles->links() }}</div>
        @endif
    </section>
@endsection
