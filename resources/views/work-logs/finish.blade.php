@extends('layouts.app')

@section('title', 'Selesaikan aktivitas alat')
@section('heading', 'Selesaikan aktivitas alat')

@section('content')
    <div class="page-intro">
        <p class="muted">Waktu selesai akan dicatat otomatis dari server saat Anda mengirim form ini.</p>
    </div>

    <details class="panel finance-feature-guide" open>
        <summary class="finance-guide-summary">
            <span>
                <strong>Cara menyelesaikan shift</strong>
                <small>Periksa hour meter, unggah foto, lalu kirim untuk disetujui otomatis.</small>
            </span>
            <span aria-hidden="true">⌄</span>
        </summary>
        <div class="finance-guide-steps">
            <div>
                <span>1</span>
                <p><strong>Periksa jam meter</strong><small>Angka selesai harus sama atau lebih tinggi dari angka mulai.</small></p>
            </div>
            <div>
                <span>2</span>
                <p><strong>Unggah bukti</strong><small>Ambil foto dokumentasi aktivitas sebelum mengirim.</small></p>
            </div>
            <div>
                <span>3</span>
                <p><strong>Kirim penyelesaian</strong><small>Waktu selesai dan persetujuan dicatat otomatis oleh sistem.</small></p>
            </div>
        </div>
    </details>

    <section class="panel form-panel">
        <div class="panel-heading">
            <div>
                <h3>{{ $workLog->equipment->code }} · {{ $workLog->equipment->name }}</h3>
                <p class="muted">{{ $workLog->work_date->translatedFormat('d F Y') }} · Mulai {{ substr($workLog->start_time, 0, 5) }}</p>
            </div>
            <span class="badge badge-in_progress">Sedang berjalan</span>
        </div>
        <p>{{ $workLog->description }}</p>
        <form method="POST" action="{{ route('work-logs.finish.store', $workLog) }}" enctype="multipart/form-data" class="form-stack">
            @csrf
            <div class="form-grid">
                @if ($requiresHourMeter)
                    <div class="field">
                        <label for="meter_end">Hour meter selesai <span class="required">*</span></label>
                        <input id="meter_end" name="meter_end" type="number" min="{{ $workLog->meter_start }}" max="999999999.9" step="0.1" required>
                        <small class="form-hint">Angka harus sama atau lebih tinggi dari {{ $workLog->meter_start }} jam saat mulai.</small>
                        @error('meter_end')<small class="field-error">{{ $message }}</small>@enderror
                    </div>
                @endif
                <div class="field field-full evidence-upload-field">
                    <label for="evidence">Foto dokumentasi aktivitas <span class="required">* wajib</span></label>
                    <input id="evidence" name="evidence" type="file" accept="image/jpeg,image/png,image/webp" capture="environment" required>
                    <small class="form-hint">Unggah foto JPG, PNG, atau WebP maksimal 5 MB sebelum mengirim ke Keuangan.</small>
                    @error('evidence')<small class="field-error">{{ $message }}</small>@enderror
                </div>
            </div>
            <div class="form-actions">
                <a class="button button-quiet" href="{{ route('work-logs.index') }}">Kembali</a>
                <button class="button button-primary" type="submit">Selesaikan shift <span>→</span></button>
            </div>
        </form>
    </section>
@endsection
