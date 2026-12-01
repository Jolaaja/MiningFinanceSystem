@extends('layouts.app')

@section('title', 'Perawatan unit')
@section('heading', 'Jam meter &amp; perawatan')

@section('content')
    <div class="page-intro">
        <p class="muted">Unit yang memakai hour meter mengikuti interval servisnya sendiri. Jadwal jatuh tempo tidak mengubah atau menghentikan pengajuan operasional.</p>
    </div>

    <section class="panel" aria-labelledby="maintenance-schedule-heading">
        <div class="panel-heading">
            <div>
                <h3 id="maintenance-schedule-heading">Jadwal servis unit</h3>
                <p class="muted">{{ $schedules->count() }} unit menggunakan hour meter</p>
            </div>
        </div>
        @forelse ($schedules as $schedule)
            <article class="report-line">
                <div>
                    <strong>{{ $schedule['equipment']->code }} · {{ $schedule['equipment']->name }}</strong>
                    <small>
                        Meter {{ $schedule['current_meter'] === null ? 'belum dicatat' : number_format($schedule['current_meter'], 1, ',', '.').' jam' }}
                        · Interval {{ number_format((float) $schedule['equipment']->service_interval_hours, 1, ',', '.') }} jam
                    </small>
                    <small>
                        @if ($schedule['last_service_meter'] === null)
                            Belum ada servis tercatat
                        @else
                            Servis terakhir pada {{ number_format($schedule['last_service_meter'], 1, ',', '.') }} jam
                        @endif
                        @if ($schedule['next_service_meter'] !== null)
                            · Berikutnya {{ number_format($schedule['next_service_meter'], 1, ',', '.') }} jam
                        @endif
                    </small>
                </div>
                <span class="badge {{ $schedule['status'] === 'due' ? 'badge-rejected' : ($schedule['status'] === 'no_reading' ? 'badge-pending' : 'badge-approved') }}">
                    {{ $schedule['status'] === 'due' ? 'Servis jatuh tempo' : ($schedule['status'] === 'no_reading' ? 'Menunggu angka meter' : 'Dalam interval') }}
                </span>
            </article>
        @empty
            <div class="empty-state">
                <strong>Belum ada unit dengan hour meter</strong>
                <p>Aktifkan hour meter dan atur interval servis dari halaman Data unit bila sesuai dengan alat di lapangan.</p>
                <a class="button button-secondary button-small" href="{{ route('equipment.index') }}">Buka data unit</a>
            </div>
        @endforelse
    </section>

    <section class="panel form-panel" aria-labelledby="maintenance-record-heading">
        <div class="panel-heading">
            <div>
                <h3 id="maintenance-record-heading">Catat servis selesai</h3>
                <p class="muted">Masukkan pembacaan meter saat servis. Angka ini juga memperbarui catatan meter unit jika lebih tinggi.</p>
            </div>
        </div>
        @if ($equipmentOptions->isEmpty())
            <div class="alert alert-info" role="status">Tambahkan atau aktifkan hour meter pada unit terlebih dahulu.</div>
        @else
            <form method="POST" action="{{ route('maintenance.store') }}" class="form-stack">
                @csrf
                <div class="form-grid">
                    <div class="field">
                        <label for="equipment_id">Unit <span class="required">*</span></label>
                        <select id="equipment_id" name="equipment_id" required>
                            <option value="">Pilih unit</option>
                            @foreach ($equipmentOptions as $unit)
                                <option value="{{ $unit->id }}" @selected(old('equipment_id') == $unit->id)>{{ $unit->code }} · {{ $unit->name }}</option>
                            @endforeach
                        </select>
                        @error('equipment_id')<small class="field-error">{{ $message }}</small>@enderror
                    </div>
                    <div class="field">
                        <label for="serviced_at">Tanggal servis <span class="required">*</span></label>
                        <input id="serviced_at" name="serviced_at" type="date" max="{{ today()->toDateString() }}" value="{{ old('serviced_at', today()->toDateString()) }}" required>
                        @error('serviced_at')<small class="field-error">{{ $message }}</small>@enderror
                    </div>
                    <div class="field">
                        <label for="meter_reading">Hour meter saat servis <span class="required">*</span></label>
                        <input id="meter_reading" name="meter_reading" type="number" min="0" max="999999999.9" step="0.1" value="{{ old('meter_reading') }}" required>
                        @error('meter_reading')<small class="field-error">{{ $message }}</small>@enderror
                    </div>
                    <div class="field field-full">
                        <label for="description">Pekerjaan servis <span class="required">*</span></label>
                        <textarea id="description" name="description" rows="3" maxlength="2000" placeholder="Contoh: penggantian oli dan pemeriksaan filter" required>{{ old('description') }}</textarea>
                        @error('description')<small class="field-error">{{ $message }}</small>@enderror
                    </div>
                </div>
                <div class="form-actions"><button class="button button-primary" type="submit">Simpan catatan servis</button></div>
            </form>
        @endif
    </section>

    <section class="panel" aria-labelledby="maintenance-history-heading">
        <div class="panel-heading">
            <div>
                <h3 id="maintenance-history-heading">Riwayat servis</h3>
                <p class="muted">{{ number_format($records->total(), 0, ',', '.') }} catatan servis</p>
            </div>
        </div>
        @if ($records->isEmpty())
            <div class="empty-state">
                <strong>Belum ada riwayat servis</strong>
                <p>Catatan servis yang tersimpan akan muncul di sini.</p>
            </div>
        @else
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Tanggal</th><th>Unit</th><th>Hour meter</th><th>Pekerjaan</th><th>Dicatat oleh</th></tr></thead>
                    <tbody>
                    @foreach ($records as $record)
                        <tr>
                            <td>{{ $record->serviced_at->format('d M Y') }}</td>
                            <td><strong>{{ $record->equipment->code }}</strong><small>{{ $record->equipment->name }}</small></td>
                            <td>{{ number_format((float) $record->meter_reading, 1, ',', '.') }} jam</td>
                            <td>{{ $record->description }}</td>
                            <td>{{ $record->creator?->name ?? 'Pengguna dihapus' }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="pagination-wrap">{{ $records->links() }}</div>
        @endif
    </section>
@endsection
