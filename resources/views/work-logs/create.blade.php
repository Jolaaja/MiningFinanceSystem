@extends('layouts.app')

@section('title', 'Catat aktivitas alat')
@section('heading', 'Catat aktivitas alat')

@section('content')
    <div class="page-intro">
        <p class="muted">
            @if ($resubmission)
                Perbaiki aktivitas yang ditolak. Pengajuan lama tetap tersimpan; kiriman ini menjadi pengajuan baru.
            @else
                Catat unit, tanggal mulai, dan jam operasi. Aktivitas akan menunggu pemeriksaan.
            @endif
        </p>
    </div>
    @if ($resubmission)
        <div class="alert alert-info" role="status">
            <strong>Alasan penolakan sebelumnya</strong>
            <p>{{ $resubmission->review_note }}</p>
        </div>
    @endif
    @if ($equipment->isEmpty())
        <div class="alert alert-error" role="alert">
            Belum ada unit aktif untuk dipilih. Minta tim keuangan menambahkan unit sebelum mencatat aktivitas.
        </div>
    @endif
    <section class="panel form-panel">
        <form method="POST" action="{{ $resubmission ? route('work-logs.resubmit.store', $resubmission) : route('work-logs.store') }}" enctype="multipart/form-data" class="form-stack" data-worklog-duration>
            @csrf
            <div class="form-grid">
                <div class="field">
                    <label for="equipment_id">Unit / alat <span class="required">*</span></label>
                    <select id="equipment_id" name="equipment_id" required>
                        <option value="">Pilih unit</option>
                        @foreach ($equipment as $unit)
                            <option value="{{ $unit->id }}" @selected(old('equipment_id', $resubmission?->equipment_id) == $unit->id)>{{ $unit->code }} — {{ $unit->name }}{{ $unit->plate_number ? ' · '.$unit->plate_number : '' }}</option>
                        @endforeach
                    </select>
                    @error('equipment_id')<small class="field-error">{{ $message }}</small>@enderror
                </div>
                <div class="field">
                    <label for="work_date">Tanggal aktivitas <span class="required">*</span></label>
                    <input id="work_date" name="work_date" type="date" max="{{ today()->toDateString() }}" value="{{ old('work_date', $resubmission?->work_date?->toDateString() ?? today()->toDateString()) }}" required>
                    <small class="form-hint">Tanggal ini adalah tanggal mulai shift.</small>
                    @error('work_date')<small class="field-error">{{ $message }}</small>@enderror
                </div>
                <div class="field">
                    <label for="start_time">Jam mulai <span class="required">*</span></label>
                    <input id="start_time" name="start_time" type="time" value="{{ old('start_time', $resubmission ? substr($resubmission->start_time, 0, 5) : '07:00') }}" required>
                    @error('start_time')<small class="field-error">{{ $message }}</small>@enderror
                </div>
                <div class="field">
                    <label for="end_time">Jam selesai <span class="required">*</span></label>
                    <input id="end_time" name="end_time" type="time" value="{{ old('end_time', $resubmission ? substr($resubmission->end_time, 0, 5) : '17:00') }}" required>
                    <small class="form-hint">Jika jam selesai lebih awal dari jam mulai, berarti selesai esok hari.</small>
                    @error('end_time')<small class="field-error">{{ $message }}</small>@enderror
                </div>
                <div class="field field-full duration-preview" id="duration-preview" role="status" aria-live="polite">
                    Contoh shift malam: 20.00–06.00 berarti 10 jam dan selesai esok hari.
                </div>
                <div class="field field-full">
                    <label for="description">Kegiatan / kendala <span class="required">*</span></label>
                    <textarea id="description" name="description" rows="4" maxlength="2000" placeholder="Contoh: mengangkut material di area utara; unit beroperasi normal." required>{{ old('description', $resubmission?->description) }}</textarea>
                    @error('description')<small class="field-error">{{ $message }}</small>@enderror
                </div>
                <div class="field field-full">
                    <label for="evidence">Foto dokumentasi <span class="optional">(opsional · JPG, PNG, WebP maks. 5 MB)</span></label>
                    <input id="evidence" name="evidence" type="file" accept="image/jpeg,image/png,image/webp">
                    @if ($hasReusableEvidence)
                        <small class="form-hint">Foto dari pengajuan sebelumnya akan dipakai jika Anda tidak mengunggah foto pengganti.</small>
                        <a class="text-link" href="{{ route('work-logs.evidence', $resubmission) }}" target="_blank" rel="noopener">Lihat foto sebelumnya</a>
                    @endif
                    @error('evidence')<small class="field-error">{{ $message }}</small>@enderror
                </div>
            </div>
            <div class="form-actions"><a class="button button-quiet" href="{{ route('work-logs.index') }}">Batal</a><button class="button button-primary" type="submit" @disabled($equipment->isEmpty())>{{ $resubmission ? 'Kirim pengajuan ulang' : 'Kirim aktivitas' }} <span>→</span></button></div>
        </form>
    </section>
@endsection
