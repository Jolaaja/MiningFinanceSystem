@extends('layouts.app')

@section('title', $editing ? 'Ubah aktivitas alat' : 'Catat aktivitas alat')
@section('heading', $editing ? 'Ubah aktivitas alat' : 'Catat aktivitas alat')

@section('content')
    <div class="page-intro">
        <p class="muted">
            @if ($editing)
                Perbarui aktivitas yang masih menunggu pemeriksaan. Setelah dikirim, tim keuangan akan menerima pemberitahuan.
            @elseif ($resubmission)
                Perbaiki aktivitas yang ditolak. Pengajuan lama tetap tersimpan; kiriman ini menjadi pengajuan baru.
            @elseif ($isFieldManager && ! $editing)
                Pilih unit dan catat kegiatannya, lalu mulai aktivitas. Tanggal dan jam mulai akan dicatat otomatis oleh server. Saat pekerjaan selesai, pilih Selesaikan shift.
            @elseif ($isFieldManager)
                Catat aktivitas pada hari pelaksanaan. Tanggal ditetapkan otomatis oleh server; catatan hari sebelumnya tidak dapat dibuat atau diubah.
            @else
                Catat unit, tanggal mulai, dan jam operasi. Aktivitas akan menunggu pemeriksaan.
            @endif
        </p>
    </div>

    <details class="panel finance-feature-guide" open>
        <summary class="finance-guide-summary">
            <span>
                <strong>Cara mencatat aktivitas alat</strong>
                <small>Pilih unit, catat jam meter bila diminta, lalu jelaskan kegiatan.</small>
            </span>
            <span aria-hidden="true">⌄</span>
        </summary>
        <div class="finance-guide-steps">
            <div>
                <span>1</span>
                <p><strong>Pilih unit aktif</strong><small>Pastikan unit dan hour meter sesuai kondisi alat.</small></p>
            </div>
            <div>
                <span>2</span>
                <p><strong>Mulai shift</strong><small>Tanggal dan jam mulai dicatat otomatis oleh server.</small></p>
            </div>
            <div>
                <span>3</span>
                <p><strong>Selesaikan dan unggah bukti</strong><small>Catat jam selesai, hour meter akhir, dan foto dokumentasi.</small></p>
            </div>
        </div>
    </details>

    <section class="panel finance-shortcuts" aria-labelledby="worklog-create-shortcuts-heading">
        <div class="panel-heading">
            <div>
                <h3 id="worklog-create-shortcuts-heading">Shortcut aktivitas</h3>
                <p class="muted">Buka data pendukung atau lanjutkan aktivitas yang sedang berjalan.</p>
            </div>
        </div>
        <div class="finance-shortcut-grid">
            <a class="finance-shortcut" href="{{ route('equipment.index') }}">
                <span aria-hidden="true">UN</span>
                <span><strong>Data unit</strong><small>Periksa unit dan hour meter</small></span>
                <span aria-hidden="true">›</span>
            </a>
            <a class="finance-shortcut" href="{{ route('work-logs.index', ['status' => 'in_progress']) }}">
                <span aria-hidden="true">⏱</span>
                <span><strong>Shift berjalan</strong><small>Lanjutkan aktivitas yang belum selesai</small></span>
                <span aria-hidden="true">›</span>
            </a>
            <a class="finance-shortcut" href="{{ route('work-logs.index') }}">
                <span aria-hidden="true">AA</span>
                <span><strong>Riwayat aktivitas</strong><small>Lihat semua catatan alat</small></span>
                <span aria-hidden="true">›</span>
            </a>
        </div>
    </section>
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
        <form method="POST" action="{{ $editing ? route('work-logs.update', $editing) : ($resubmission ? route('work-logs.resubmit.store', $resubmission) : route('work-logs.store')) }}" enctype="multipart/form-data" class="form-stack" @if (! ($isFieldManager && ! $editing && ! $resubmission)) data-worklog-duration @endif>
            @csrf
            @if ($editing) @method('PUT') @endif
            <div class="form-grid">
                <div class="field">
                    <label for="equipment_id">Unit / alat <span class="required">*</span></label>
                    <select id="equipment_id" name="equipment_id" data-hour-meter-select required>
                        <option value="">Pilih unit</option>
                        @foreach ($equipment as $unit)
                            <option value="{{ $unit->id }}" data-uses-hour-meter="{{ $unit->uses_hour_meter ? '1' : '0' }}" @selected(old('equipment_id', $formRecord?->equipment_id) == $unit->id)>{{ $unit->code }} — {{ $unit->name }}{{ $unit->plate_number ? ' · '.$unit->plate_number : '' }}</option>
                        @endforeach
                    </select>
                    @error('equipment_id')<small class="field-error">{{ $message }}</small>@enderror
                </div>
                <div class="field">
                    @if ($isFieldManager)
                        <span class="field-label">Tanggal mulai aktivitas</span>
                        <strong>{{ $formRecord?->work_date?->translatedFormat('d F Y') ?? today()->translatedFormat('d F Y') }}</strong>
                        <small class="form-hint">Tanggal mulai mengikuti waktu server. Jika shift melewati tengah malam, tanggal ini tetap tanggal mulai.</small>
                    @else
                        <label for="work_date">Tanggal aktivitas <span class="required">*</span></label>
                        <input id="work_date" name="work_date" type="date" max="{{ today()->toDateString() }}" value="{{ old('work_date', $formRecord?->work_date?->toDateString() ?? today()->toDateString()) }}" required>
                        <small class="form-hint">Tanggal ini adalah tanggal mulai shift.</small>
                        @error('work_date')<small class="field-error">{{ $message }}</small>@enderror
                    @endif
                </div>
                @if ($isFieldManager)
                    <div class="field">
                        <span class="field-label">Jam mulai</span>
                        <strong>{{ $formRecord ? substr($formRecord->start_time, 0, 5) : 'Dicatat saat aktivitas dimulai' }}</strong>
                        @if (! $formRecord)
                            <small class="form-hint">Tidak perlu mengisi jam secara manual.</small>
                        @endif
                    </div>
                    @if ($formRecord)
                        <div class="field">
                            <span class="field-label">Jam selesai</span>
                            <strong>{{ substr($formRecord->end_time, 0, 5) }}</strong>
                            <small class="form-hint">Waktu server yang tercatat saat shift diselesaikan.</small>
                        </div>
                    @endif
                @else
                    <div class="field">
                        <label for="start_time">Jam mulai <span class="required">*</span></label>
                        <input id="start_time" name="start_time" type="time" value="{{ old('start_time', $formRecord ? substr($formRecord->start_time, 0, 5) : '07:00') }}" required>
                        @error('start_time')<small class="field-error">{{ $message }}</small>@enderror
                    </div>
                    <div class="field">
                        <label for="end_time">Jam selesai <span class="required">*</span></label>
                        <input id="end_time" name="end_time" type="time" value="{{ old('end_time', $formRecord ? substr($formRecord->end_time, 0, 5) : '17:00') }}" required>
                        <small class="form-hint">Jika jam selesai lebih awal dari jam mulai, berarti selesai esok hari.</small>
                        @error('end_time')<small class="field-error">{{ $message }}</small>@enderror
                    </div>
                    <div class="field field-full duration-preview" id="duration-preview" role="status" aria-live="polite">
                        Contoh shift malam: 20.00–06.00 berarti 10 jam dan selesai esok hari.
                    </div>
                @endif
                <div class="field field-full" data-meter-fields hidden>
                    <p class="form-hint">
                        Unit ini memakai hour meter.
                        @if ($isFieldManager && ! $editing && ! $resubmission)
                            Catat angka mulai sekarang; angka selesai diminta saat shift diakhiri.
                        @else
                            Catat angka awal dan akhir shift.
                        @endif
                    </p>
                    <div class="form-grid">
                        <div class="field">
                            <label for="meter_start">Hour meter mulai <span class="required">*</span></label>
                            <input id="meter_start" name="meter_start" type="number" min="0" max="999999999.9" step="0.1" value="{{ old('meter_start', $formRecord?->meter_start) }}" disabled>
                            @error('meter_start')<small class="field-error">{{ $message }}</small>@enderror
                        </div>
                        @if (! ($isFieldManager && ! $editing && ! $resubmission))
                            <div class="field">
                                <label for="meter_end">Hour meter selesai <span class="required">*</span></label>
                                <input id="meter_end" name="meter_end" type="number" min="0" max="999999999.9" step="0.1" value="{{ old('meter_end', $formRecord?->meter_end) }}" disabled>
                                @error('meter_end')<small class="field-error">{{ $message }}</small>@enderror
                            </div>
                        @endif
                    </div>
                </div>
                <div class="field field-full">
                    <label for="description">Kegiatan / kendala <span class="required">*</span></label>
                    <textarea id="description" name="description" rows="4" maxlength="2000" placeholder="Contoh: mengangkut material di area utara; unit beroperasi normal." required>{{ old('description', $formRecord?->description) }}</textarea>
                    @error('description')<small class="field-error">{{ $message }}</small>@enderror
                </div>
                @if (! ($isFieldManager && ! $editing && ! $resubmission))
                <div class="field field-full evidence-upload-field">
                    @php
                        $existingPhotoEvidence = $formRecord?->photoEvidences->firstWhere('evidence_type', 'work_log');
                        $canReplaceExistingPhoto = $editing
                            && $existingPhotoEvidence
                            && app(\App\Services\PhotoEvidenceService::class)->canEdit(auth()->user(), $existingPhotoEvidence);
                    @endphp
                    <label for="evidence">
                        Foto dokumentasi
                        @if ($requiresPhotoEvidence)
                            <span class="required">* wajib untuk Manager Lapangan</span>
                        @else
                            <span class="optional">(opsional · JPG, PNG, WebP maks. 5 MB)</span>
                        @endif
                    </label>
                    <input id="evidence" name="evidence" type="file" accept="image/jpeg,image/png,image/webp" capture="environment" @required($requiresPhotoEvidence && ! ($editing && $formRecord?->evidence_path)) @disabled($editing && $formRecord?->evidence_path && ! $canReplaceExistingPhoto)>
                    @if ($requiresPhotoEvidence)
                        <small class="form-hint">
                            @if ($editing && $formRecord?->evidence_path)
                                @if ($canReplaceExistingPhoto)
                                    Foto pengganti opsional. Jika tidak memilih foto baru, bukti yang ada tetap dipakai.
                                @else
                                    Foto yang ada tetap dipakai. Penggantian hanya tersedia bagi pengunggah awal pada tanggal pertama diunggah.
                                @endif
                            @else
                                Unggah foto aktivitas unit ini. Foto wajib baru di setiap pengajuan dan pengajuan ulang.
                            @endif
                        </small>
                    @endif
                    @if ($hasReusableEvidence)
                        @if ($editing && $formRecord->photoEvidences->firstWhere('evidence_type', 'work_log'))
                            <x-photo-evidence :record="$formRecord" type="work_log" label="aktivitas alat saat ini" :editable="false" />
                        @else
                            <small class="form-hint">Foto sebelumnya hanya untuk referensi dan tidak menggantikan foto baru.</small>
                            <a class="text-link" href="{{ route('work-logs.evidence', $formRecord) }}" data-evidence-preview data-evidence-label="Foto aktivitas sebelumnya">Lihat foto sebelumnya</a>
                        @endif
                    @endif
                    @error('evidence')<small class="field-error">{{ $message }}</small>@enderror
                </div>
                @endif
            </div>
            <div class="form-actions"><a class="button button-quiet" href="{{ route('work-logs.index') }}">Batal</a><button class="button button-primary" type="submit" @disabled($equipment->isEmpty())>{{ $editing ? 'Simpan perubahan' : ($resubmission ? 'Kirim pengajuan ulang' : ($isFieldManager ? 'Mulai aktivitas' : 'Kirim aktivitas')) }} <span>→</span></button></div>
        </form>
    </section>
@endsection
