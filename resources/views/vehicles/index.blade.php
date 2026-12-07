@extends('layouts.app')

@section('title', 'Data kendaraan')
@section('heading', 'Master kendaraan')

@section('content')
    <div class="page-intro">
        <p class="muted">Daftarkan kendaraan yang dapat dipilih Manager Lapangan. Nonaktifkan kendaraan daripada menghapusnya agar riwayat perjalanan tetap utuh; perubahan data kendaraan tidak mengubah snapshot perjalanan lama.</p>
    </div>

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
