@extends('layouts.app')

@section('title', 'Riwayat Pesanan Unit')
@section('heading', 'Riwayat Pesanan Unit')

@section('content')
    <section class="panel">
        <div class="panel-heading">
            <div>
                <h3>Riwayat kendaraan yang Anda catat</h3>
                <p class="muted">Riwayat ini hanya menampilkan catatan milik akun Anda.</p>
            </div>
        </div>

        <form method="GET" action="{{ route('vehicle-revenue.index') }}" class="filter-row">
            <div class="field">
                <label for="history-date">Tanggal</label>
                <input id="history-date" name="date" type="date" max="{{ today()->toDateString() }}" value="{{ $filters['date'] ?? '' }}">
            </div>
            <div class="field">
                <label for="history-customer">Customer</label>
                <input id="history-customer" name="customer" value="{{ $filters['customer'] ?? '' }}" maxlength="255">
            </div>
            <div class="field">
                <label for="history-type">Jenis kendaraan</label>
                <select id="history-type" name="vehicle_type">
                    <option value="">Semua jenis</option>
                    @foreach ($vehicleTypes as $value => $label)
                        <option value="{{ $value }}" @selected(($filters['vehicle_type'] ?? '') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label for="history-plate">Nomor polisi</label>
                <input id="history-plate" name="plate" value="{{ $filters['plate'] ?? '' }}" maxlength="32">
            </div>
            <div class="filter-actions">
                <button class="button button-primary" type="submit">Cari</button>
                <a class="button button-quiet" href="{{ route('vehicle-revenue.index') }}">Reset</a>
            </div>
        </form>

        @forelse ($visits as $visit)
            <article class="record-heading">
                <div>
                    <strong>{{ $visit->visit_number }} · {{ $visit->plate_number }}</strong>
                    <p class="muted">{{ $visit->customer_name }} · {{ $vehicleTypes[$visit->vehicle_type] ?? $visit->vehicle_type }} · Material: {{ $materialTypes[$visit->material_type] ?? 'Belum dicatat' }} · Masuk {{ $visit->arrived_at->format('d M Y, H:i') }} · Keluar {{ $visit->departed_at?->format('d M Y, H:i') ?? 'Belum keluar' }}</p>
                </div>
                <a class="button button-secondary" href="{{ route('vehicle-documentation.index', ['date' => $visit->arrived_at->toDateString(), 'plate' => $visit->plate_number]) }}">Lihat dokumentasi</a>
            </article>
        @empty
            <div class="empty-state">
                <strong>Tidak ada riwayat yang cocok</strong>
                <p>Catatan kendaraan yang Anda input akan tampil di sini.</p>
            </div>
        @endforelse

        <div class="pagination-wrap">{{ $visits->links() }}</div>
    </section>
@endsection
