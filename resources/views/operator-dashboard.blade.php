@extends('layouts.app')

@section('title', 'Dashboard Manager Lapangan')
@section('heading', 'Dashboard Manager Lapangan')

@section('content')
    <section class="welcome-row">
        <div class="welcome-copy">
            <div class="welcome-heading">
                <span class="welcome-mascot"><x-operator-mascot /></span>
                <h2>Halo, {{ auth()->user()->name }}</h2>
            </div>
            <p class="muted">Pantau catatan kendaraan yang Anda input dan dokumentasi foto masuk/keluar.</p>
        </div>
        <div class="dashboard-actions">
            <a class="button button-primary" href="{{ route('vehicle-visits.dump-truck.create') }}">Input Kendaraan DT</a>
            <a class="button button-secondary" href="{{ route('vehicle-visits.colt-diesel.create') }}">Input Kendaraan CD</a>
        </div>
    </section>

    <section class="panel">
        <div class="panel-heading">
            <div>
                <h3>Ringkasan kendaraan</h3>
                <p class="muted">{{ today()->translatedFormat('d F Y') }}</p>
            </div>
        </div>
        <div class="stat-grid">
            <div class="stat-card">
                <div class="stat-label">Kendaraan dicatat hari ini</div>
                <div class="stat-value">{{ number_format($todayVisitCount, 0, ',', '.') }}</div>
            </div>
            <div class="stat-card">
                <div class="stat-label">Belum dicatat keluar</div>
                <div class="stat-value">{{ number_format($openVisitCount, 0, ',', '.') }}</div>
            </div>
        </div>
    </section>

    <section class="panel">
        <div class="panel-heading">
            <div>
                <h3>Catatan terbaru</h3>
                <p class="muted">Catatan kendaraan yang Anda buat.</p>
            </div>
            <a class="button button-quiet" href="{{ route('vehicle-revenue.index') }}">Lihat riwayat</a>
        </div>
        @forelse ($recentVisits as $visit)
            <article class="record-heading">
                <div>
                    <strong>{{ $visit->visit_number }} · {{ $visit->plate_number }}</strong>
                    <p class="muted">{{ $visit->customer_name }} · {{ $vehicleTypes[$visit->vehicle_type] ?? $visit->vehicle_type }} · Material: {{ $materialTypes[$visit->material_type] ?? 'Belum dicatat' }} · {{ $visit->arrived_at->format('d M Y, H:i') }}</p>
                </div>
                @if ($visit->departed_at)
                    <span class="badge badge-approved">Selesai</span>
                @else
                    <span class="badge badge-pending">Belum keluar</span>
                @endif
            </article>
        @empty
            <div class="empty-state">
                <strong>Belum ada catatan kendaraan</strong>
                <p>Gunakan menu Input Kendaraan DT atau CD untuk memulai.</p>
            </div>
        @endforelse
    </section>
@endsection
