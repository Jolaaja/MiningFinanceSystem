@extends('layouts.app')

@section('title', 'Input kendaraan '.$vehicleTypes[$selectedVehicleType])
@section('heading', 'Input kendaraan '.$vehicleTypes[$selectedVehicleType])

@section('content')
    <div class="page-intro">
        <p class="muted">Catat kendaraan {{ strtolower($vehicleTypes[$selectedVehicleType]) }} saat masuk dan lengkapi foto keluar sebelum meninggalkan lokasi. Jam dan nomor catatan dibuat otomatis.</p>
    </div>

    @if (! $hasEntryRates)
        <section class="panel empty-state">
            <span aria-hidden="true">!</span>
            <strong>Tarif customer belum disiapkan</strong>
            <p>Minta Keuangan menambahkan customer dan tarif DT/CD sebelum kendaraan dicatat.</p>
        </section>
    @else
        <section class="panel form-panel">
            <div class="panel-heading">
                <div>
                    <h3>Input {{ $vehicleTypes[$selectedVehicleType] }} masuk</h3>
                    <p class="muted">Pastikan nomor polisi terlihat jelas pada foto.</p>
                </div>
            </div>
            @error('vehicle_type')
                <p class="alert alert-error">{{ $message }}</p>
            @enderror
            <form method="POST" action="{{ route($selectedVehicleType === \App\Models\VehicleVisit::VEHICLE_DUMP_TRUCK ? 'vehicle-visits.dump-truck.store' : 'vehicle-visits.colt-diesel.store') }}" enctype="multipart/form-data" class="form-stack">
                @csrf
                <div class="form-grid">
                    <div class="field">
                        <span class="field-label">Tanggal</span>
                        <label class="sr-only" for="operational_date">Tanggal operasional</label>
                        <input id="operational_date" name="operational_date" type="date" max="{{ today()->toDateString() }}" value="{{ old('operational_date', today()->toDateString()) }}" required>
                        <small class="form-hint">Jam masuk tetap dicatat otomatis saat formulir disimpan.</small>
                        @error('operational_date')<small class="field-error">{{ $message }}</small>@enderror
                    </div>
                    <div class="field">
                        <span class="field-label">Nomor catatan</span>
                        <strong>Dibuat otomatis setelah disimpan</strong>
                    </div>
                    <div class="field">
                        <label for="customer_name">Customer <span class="required">*</span></label>
                        <input id="customer_name" name="customer_name" value="{{ old('customer_name') }}" maxlength="255" list="vehicle-customers" placeholder="Masukkan nama customer" required>
                        <datalist id="vehicle-customers">
                            @foreach ($customers as $customer)
                                <option value="{{ $customer }}">
                            @endforeach
                        </datalist>
                        @error('customer_name')<small class="field-error">{{ $message }}</small>@enderror
                    </div>
                    <div class="field field-full">
                        <label for="material_type">Jenis material <span class="required">*</span></label>
                        <select id="material_type" name="material_type" required>
                            <option value="">Pilih jenis material</option>
                            @foreach ($materialTypes as $value => $label)
                                <option value="{{ $value }}" @selected(old('material_type') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        @error('material_type')<small class="field-error">{{ $message }}</small>@enderror
                    </div>
                    <div class="field field-full">
                        <label for="plate_number">Nomor polisi <span class="required">*</span></label>
                        <input id="plate_number" name="plate_number" value="{{ old('plate_number') }}" maxlength="32" placeholder="Contoh: B 1234 XX" autocomplete="off" autocapitalize="characters" spellcheck="false" required>
                        @error('plate_number')<small class="field-error">{{ $message }}</small>@enderror
                    </div>
                    <div class="field field-full">
                        <label for="arrival_photo">Foto kendaraan masuk <span class="required">*</span></label>
                        <input id="arrival_photo" name="arrival_photo" type="file" accept="image/jpeg,image/png,image/webp" capture="environment" required>
                        <small class="form-hint">Ambil foto langsung saat kendaraan tiba. JPG, PNG, atau WebP; maksimal 5 MB.</small>
                        @error('arrival_photo')<small class="field-error">{{ $message }}</small>@enderror
                    </div>
                </div>
                <div class="form-actions"><button class="button button-primary" type="submit">Simpan {{ $vehicleTypes[$selectedVehicleType] }} masuk</button></div>
            </form>
        </section>
    @endif

    <section class="panel">
        <div class="panel-heading">
            <div>
                <h3>Kendaraan yang belum dicatat keluar</h3>
                <p class="muted">Hanya catatan yang Anda mulai dan belum selesai.</p>
            </div>
        </div>
        @forelse ($openVisits as $visit)
            <article class="vehicle-visit-open-card">
                <div class="record-heading">
                    <div>
                        <h3>{{ $visit->visit_number }} · {{ $visit->plate_number }}</h3>
                        <p class="muted">{{ $visit->customer_name }} · {{ $vehicleTypes[$visit->vehicle_type] ?? $visit->vehicle_type }} · Masuk {{ $visit->arrived_at->format('H:i') }}</p>
                    </div>
                    <span class="badge badge-pending">Menunggu keluar</span>
                </div>
                <form method="POST" action="{{ route('vehicle-visits.depart', $visit) }}" enctype="multipart/form-data" class="form-stack">
                    @csrf
                    @method('PUT')
                    <div class="field">
                        <label for="departure-photo-{{ $visit->id }}">Foto kendaraan keluar <span class="required">*</span></label>
                        <input id="departure-photo-{{ $visit->id }}" name="departure_photo" type="file" accept="image/jpeg,image/png,image/webp" capture="environment" required>
                        <small class="form-hint">Waktu keluar akan dicatat otomatis ketika formulir disimpan.</small>
                        @error('departure_photo')<small class="field-error">{{ $message }}</small>@enderror
                    </div>
                    <div class="form-actions"><button class="button button-secondary" type="submit">Catat kendaraan keluar</button></div>
                </form>
            </article>
        @empty
            <div class="empty-state"><strong>Tidak ada kendaraan yang menunggu dicatat keluar</strong><p>Catatan masuk baru akan muncul di bagian ini.</p></div>
        @endforelse
    </section>
@endsection
