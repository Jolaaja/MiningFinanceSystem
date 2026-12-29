@extends('layouts.app')

@section('title', 'Rincian Kendaraan')
@section('heading', 'Rincian Kendaraan')

@section('content')
    <section class="panel">
        <div class="panel-heading">
            <div>
                <h3>{{ $visit->visit_number }} · {{ $visit->plate_number }}</h3>
                <p class="muted">{{ $vehicleTypes[$visit->vehicle_type] ?? $visit->vehicle_type }}</p>
            </div>
            @if ($visit->departed_at)
                <span class="badge badge-approved">Selesai</span>
            @else
                <span class="badge badge-pending">Belum keluar</span>
            @endif
        </div>

        <dl class="detail-grid">
            <div><dt>Customer</dt><dd>{{ $visit->customer_name }}</dd></div>
            <div><dt>Nomor polisi</dt><dd>{{ $visit->plate_number }}</dd></div>
            <div><dt>Jenis kendaraan</dt><dd>{{ $vehicleTypes[$visit->vehicle_type] ?? $visit->vehicle_type }}</dd></div>
            <div><dt>Jenis material</dt><dd>{{ $materialTypes[$visit->material_type] ?? 'Belum dicatat' }}</dd></div>
            <div><dt>Jam masuk</dt><dd>{{ $visit->arrived_at->format('d M Y, H:i') }}</dd></div>
            <div><dt>Jam keluar</dt><dd>{{ $visit->departed_at?->format('d M Y, H:i') ?? 'Belum keluar' }}</dd></div>
            <div><dt>Dicatat oleh</dt><dd>{{ $visit->recorder->name }}</dd></div>
        </dl>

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

        <div class="form-actions">
            <a class="button button-secondary" href="{{ route('vehicle-revenue.index', ['date' => $visit->arrived_at->toDateString()]) }}#data-operasional">Kembali ke data operasional</a>
        </div>
    </section>
@endsection
