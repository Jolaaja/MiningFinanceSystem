@extends('layouts.app')

@section('title', 'Dokumentasi Kendaraan')
@section('heading', 'Dokumentasi Kendaraan')

@section('content')
    <section class="panel">
        <div class="panel-heading">
            <div>
                <h3>Foto dokumentasi kendaraan</h3>
                <p class="muted">Foto kendaraan yang Anda catat saat masuk dan keluar.</p>
            </div>
        </div>

        <form method="GET" action="{{ route('vehicle-documentation.index') }}" class="filter-row">
            <div class="field">
                <label for="documentation-date">Tanggal</label>
                <input id="documentation-date" name="date" type="date" max="{{ today()->toDateString() }}" value="{{ $filters['date'] ?? '' }}">
            </div>
            <div class="field">
                <label for="documentation-plate">Nomor polisi</label>
                <input id="documentation-plate" name="plate" value="{{ $filters['plate'] ?? '' }}" maxlength="32">
            </div>
            <div class="filter-actions">
                <button class="button button-primary" type="submit">Cari</button>
                <a class="button button-quiet" href="{{ route('vehicle-documentation.index') }}">Reset</a>
            </div>
        </form>

        @forelse ($visits as $visit)
            <article class="panel-subsection">
                <div class="record-heading">
                    <div>
                        <strong>{{ $visit->visit_number }} · {{ $visit->plate_number }}</strong>
                        <p class="muted">{{ $visit->customer_name }} · {{ $vehicleTypes[$visit->vehicle_type] ?? $visit->vehicle_type }} · Material: {{ $materialTypes[$visit->material_type] ?? 'Belum dicatat' }} · {{ $visit->arrived_at->format('d M Y, H:i') }}</p>
                    </div>
                    @if ($visit->departed_at)
                        <span class="badge badge-approved">Selesai</span>
                    @else
                        <span class="badge badge-pending">Belum keluar</span>
                    @endif
                </div>
                <div class="form-grid">
                    <div class="field">
                        <span class="field-label">Foto kendaraan masuk</span>
                        <img class="photo-preview" src="{{ route('vehicle-revenue.photo', [$visit, 'arrival']) }}" alt="Foto kendaraan masuk {{ $visit->plate_number }}">
                    </div>
                    @if ($visit->departure_photo_path)
                        <div class="field">
                            <span class="field-label">Foto kendaraan keluar</span>
                            <img class="photo-preview" src="{{ route('vehicle-revenue.photo', [$visit, 'departure']) }}" alt="Foto kendaraan keluar {{ $visit->plate_number }}">
                        </div>
                    @endif
                </div>
            </article>
        @empty
            <div class="empty-state">
                <strong>Belum ada dokumentasi kendaraan</strong>
                <p>Foto akan tampil setelah Anda mencatat kendaraan masuk.</p>
            </div>
        @endforelse

        <div class="pagination-wrap">{{ $visits->links() }}</div>
    </section>
@endsection
