@extends('layouts.app')

@section('title', $editing ? 'Ubah pengajuan pengeluaran' : ($isDirector ? 'Pengeluaran Direktur' : 'Catat pengeluaran'))
@section('heading', $editing ? 'Ubah pengajuan pengeluaran' : ($isDirector ? 'Pengeluaran operasional Direktur' : 'Catat pengeluaran'))

@section('content')
    <div class="page-intro">
        <p class="muted">
            @if ($editing)
                Perbarui data yang masih menunggu pemeriksaan. Setelah dikirim, tim keuangan akan menerima pemberitahuan.
            @elseif ($resubmission)
                Perbaiki pengajuan yang ditolak. Pengajuan lama tetap tersimpan; kiriman ini menjadi pengajuan baru.
            @elseif ($isDirector)
                Catat pengeluaran operasional Direktur. Keuangan akan menerima pengajuan ini untuk diperiksa dan dicatat terpisah dari biaya tambang.
            @elseif ($isFieldManager)
                Catat pengeluaran hari ini. Tanggal ditetapkan otomatis oleh server dan tidak dapat dimundurkan.
            @else
                Isi rincian transaksi. Pengajuan akan menunggu pemeriksaan tim keuangan.
            @endif
        </p>
    </div>
    @if ($resubmission)
        <div class="alert alert-info" role="status">
            <strong>Alasan penolakan sebelumnya</strong>
            <p>{{ $resubmission->review_note }}</p>
        </div>
    @endif
    @if ($categories->isEmpty())
        <div class="alert alert-error" role="alert">
            Belum ada kategori pengeluaran aktif. Minta tim Keuangan mengisi data kategori sebelum mengajukan transaksi.
        </div>
    @endif
    <section class="panel form-panel">
        <form method="POST" action="{{ $editing ? route('expenses.update', $editing) : ($resubmission ? route('expenses.resubmit.store', $resubmission) : route('expenses.store')) }}" enctype="multipart/form-data" class="form-stack">
            @csrf
            @if ($editing) @method('PUT') @endif
            <div class="form-grid">
                <div class="field">
                    <label for="expense_category_id">Kategori pengeluaran <span class="required">*</span></label>
                    <select id="expense_category_id" name="expense_category_id" required>
                        <option value="">Pilih kategori</option>
                        @foreach ($categories as $category)
                            <option value="{{ $category->id }}" @selected(old('expense_category_id', $formRecord?->expense_category_id) == $category->id)>{{ $category->name }}</option>
                        @endforeach
                    </select>
                    @error('expense_category_id')<small class="field-error">{{ $message }}</small>@enderror
                </div>
                <div class="field">
                    <label for="equipment_id">Unit terkait <span class="optional">(opsional)</span></label>
                    <select id="equipment_id" name="equipment_id">
                        <option value="">Pengeluaran umum</option>
                        @foreach ($equipment as $unit)
                            <option value="{{ $unit->id }}" @selected(old('equipment_id', $formRecord?->equipment_id) == $unit->id)>{{ $unit->code }} — {{ $unit->name }}</option>
                        @endforeach
                    </select>
                    @error('equipment_id')<small class="field-error">{{ $message }}</small>@enderror
                </div>
                <div class="field">
                    <label for="amount">Jumlah (Rp) <span class="required">*</span></label>
                    <input id="amount" name="amount" type="number" min="1" step="1" value="{{ old('amount', $formRecord?->amount) }}" placeholder="Contoh: 250000" required>
                    @error('amount')<small class="field-error">{{ $message }}</small>@enderror
                </div>
                <div class="field">
                    @if ($isFieldManager)
                        <span class="field-label">Tanggal transaksi</span>
                        <strong>{{ today()->translatedFormat('d F Y') }}</strong>
                        <small class="form-hint">Tanggal hari ini ditetapkan otomatis oleh server.</small>
                    @else
                        <label for="expense_date">Tanggal transaksi <span class="required">*</span></label>
                        <input id="expense_date" name="expense_date" type="date" max="{{ today()->toDateString() }}" value="{{ old('expense_date', $formRecord?->expense_date?->toDateString() ?? today()->toDateString()) }}" required>
                        @error('expense_date')<small class="field-error">{{ $message }}</small>@enderror
                    @endif
                </div>
                <div class="field field-full">
                    <label for="description">Keterangan <span class="required">*</span></label>
                    <textarea id="description" name="description" rows="4" maxlength="2000" placeholder="Jelaskan kebutuhan atau rincian pengeluaran..." required>{{ old('description', $formRecord?->description) }}</textarea>
                    @error('description')<small class="field-error">{{ $message }}</small>@enderror
                </div>
                <div class="field field-full evidence-upload-field">
                    @php
                        $existingPhotoEvidence = $formRecord?->photoEvidences->firstWhere('evidence_type', 'expense');
                        $canReplaceExistingPhoto = $editing
                            && $existingPhotoEvidence
                            && app(\App\Services\PhotoEvidenceService::class)->canEdit(auth()->user(), $existingPhotoEvidence);
                    @endphp
                    <label for="evidence">
                        Foto nota / bukti transaksi <span class="required">* wajib</span>
                    </label>
                    <input id="evidence" name="evidence" type="file" accept="image/jpeg,image/png,image/webp" capture="environment" @required(! ($editing && $formRecord?->evidence_path)) @disabled($editing && $formRecord?->evidence_path && ! $canReplaceExistingPhoto)>
                    <small class="form-hint">
                        @if ($editing && $formRecord?->evidence_path)
                            @if ($canReplaceExistingPhoto)
                                Foto pengganti opsional. Jika tidak memilih foto baru, bukti yang ada tetap dipakai.
                            @else
                                Foto yang ada tetap dipakai. Penggantian hanya tersedia bagi pengunggah awal pada tanggal pertama diunggah.
                            @endif
                        @else
                            Setiap pengajuan dan pengajuan ulang wajib menyertakan foto bukti transaksi.
                        @endif
                    </small>
                    @if ($hasReusableEvidence)
                        @if ($editing && $formRecord->photoEvidences->firstWhere('evidence_type', 'expense'))
                            <x-photo-evidence :record="$formRecord" type="expense" label="pengeluaran saat ini" :editable="false" />
                        @else
                            <small class="form-hint">Foto sebelumnya hanya untuk referensi dan tidak menggantikan foto baru.</small>
                            <a class="text-link" href="{{ route('expenses.evidence', $formRecord) }}" data-evidence-preview data-evidence-label="Bukti pengeluaran sebelumnya">Lihat foto sebelumnya</a>
                        @endif
                    @endif
                    @error('evidence')<small class="field-error">{{ $message }}</small>@enderror
                </div>
            </div>
            <div class="form-actions"><a class="button button-quiet" href="{{ route('expenses.index') }}">Batal</a><button class="button button-primary" type="submit" @disabled($categories->isEmpty())>{{ $editing ? 'Simpan perubahan' : ($resubmission ? 'Kirim pengajuan ulang' : 'Kirim untuk ditinjau') }} <span>→</span></button></div>
        </form>
    </section>
@endsection
