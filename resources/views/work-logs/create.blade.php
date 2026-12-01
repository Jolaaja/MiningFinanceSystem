@extends('layouts.app')

@section('title', 'Catat aktivitas alat')
@section('heading', 'Catat aktivitas alat')

@section('content')
    <div class="page-intro"><p class="muted">Masukkan unit dan jam operasional. Laporan akan menunggu tinjauan keuangan.</p></div>
    <section class="panel form-panel">
        <form method="POST" action="{{ route('work-logs.store') }}" enctype="multipart/form-data" class="form-stack">
            @csrf
            <div class="form-grid">
                <div class="field">
                    <label for="equipment_id">Unit / alat <span class="required">*</span></label>
                    <select id="equipment_id" name="equipment_id" required>
                        <option value="">Pilih unit</option>
                        @foreach ($equipment as $unit)
                            <option value="{{ $unit->id }}" @selected(old('equipment_id') == $unit->id)>{{ $unit->code }} — {{ $unit->name }}{{ $unit->plate_number ? ' · '.$unit->plate_number : '' }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="field">
                    <label for="work_date">Tanggal aktivitas <span class="required">*</span></label>
                    <input id="work_date" name="work_date" type="date" max="{{ today()->toDateString() }}" value="{{ old('work_date', today()->toDateString()) }}" required>
                </div>
                <div class="field">
                    <label for="start_time">Jam mulai <span class="required">*</span></label>
                    <input id="start_time" name="start_time" type="time" value="{{ old('start_time', '07:00') }}" required>
                </div>
                <div class="field">
                    <label for="end_time">Jam selesai <span class="required">*</span></label>
                    <input id="end_time" name="end_time" type="time" value="{{ old('end_time', '17:00') }}" required>
                </div>
                <div class="field field-full">
                    <label for="description">Kegiatan / kendala <span class="required">*</span></label>
                    <textarea id="description" name="description" rows="4" maxlength="2000" placeholder="Tuliskan pekerjaan, lokasi, atau kendala alat..." required>{{ old('description') }}</textarea>
                </div>
                <div class="field field-full">
                    <label for="evidence">Foto dokumentasi <span class="optional">(opsional · JPG, PNG, WebP maks. 5 MB)</span></label>
                    <input id="evidence" name="evidence" type="file" accept="image/jpeg,image/png,image/webp">
                </div>
            </div>
            <div class="form-actions"><a class="button button-quiet" href="{{ route('work-logs.index') }}">Batal</a><button class="button button-primary" type="submit">Kirim aktivitas <span>→</span></button></div>
        </form>
    </section>
@endsection
