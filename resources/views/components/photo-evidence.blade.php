@props([
    'record',
    'type',
    'label',
    'editable' => true,
])

@php
    $photoEvidence = $record->photoEvidences->firstWhere('evidence_type', $type);
    $photoEvidenceService = app(\App\Services\PhotoEvidenceService::class);
    $currentUser = auth()->user();
    $canEditPhoto = $photoEvidence
        && $currentUser instanceof \App\Models\User
        && $photoEvidenceService->canEdit($currentUser, $photoEvidence);
@endphp

@if ($photoEvidence)
    @php($photoUrl = $photoEvidenceService->url($photoEvidence))
    <span
        class="photo-evidence-item"
        data-photo-evidence
        data-photo-evidence-id="{{ $photoEvidence->id }}"
        data-photo-evidence-status-url="{{ route('photo-evidences.status', $photoEvidence) }}"
        data-photo-evidence-type="{{ $type }}"
        data-evidence-item
        data-evidence-type="{{ $type }}"
    >
        <a
            class="text-link"
            href="{{ $photoUrl }}"
            data-evidence-preview
            data-evidence-url="{{ $photoUrl }}"
            data-evidence-label="{{ $label }}"
        >Lihat foto {{ $label }}</a>
        <small class="form-hint" data-evidence-meta>
            Unggah terakhir:
            <span
                data-evidence-uploaded-at="{{ $photoEvidence->uploaded_at?->toIso8601String() }}"
                data-evidence-version="{{ $photoEvidence->version }}"
            >{{ $photoEvidence->uploaded_at?->translatedFormat('d M Y, H:i') ?? 'Waktu unggah belum tercatat' }}</span>
            · oleh <span data-evidence-uploaded-by>{{ $photoEvidence->lastUploader?->name ?? 'Akun pengunggah tidak diketahui' }}</span>
        </small>
        <small class="form-hint" data-photo-evidence-feedback hidden aria-live="polite"></small>

        @if ($editable && $canEditPhoto)
            <form
                method="POST"
                action="{{ route('photo-evidences.update', $photoEvidence) }}"
                enctype="multipart/form-data"
                class="form-stack photo-evidence-edit"
                data-photo-evidence-edit
            >
                @csrf
                @method('PUT')
                <label for="photo-replacement-{{ $type }}-{{ $record->getKey() }}">
                    @if ($record instanceof \App\Models\Delivery && $record->status === \App\Models\Delivery::STATUS_REJECTED)
                        Ganti foto untuk perbaikan yang diminta Keuangan
                    @else
                        Ganti foto hari ini
                    @endif
                </label>
                <input
                    id="photo-replacement-{{ $type }}-{{ $record->getKey() }}"
                    name="evidence_{{ $photoEvidence->id }}"
                    type="file"
                    accept="image/jpeg,image/png,image/webp"
                    capture="environment"
                    required
                >
                @error('evidence_'.$photoEvidence->id)<small class="field-error">{{ $message }}</small>@enderror
                <button class="button button-secondary button-small" type="submit">Simpan foto pengganti</button>
            </form>
        @elseif ($photoEvidence->uploaded_by === $currentUser?->id)
            <small class="form-hint" data-photo-evidence-lock>
                @if ($record instanceof \App\Models\Payroll && $record->status === \App\Models\Payroll::STATUS_PAID)
                    Bukti dikunci setelah pembayaran penggajian dicatat.
                @elseif ($record instanceof \App\Models\Delivery && $record->status === \App\Models\Delivery::STATUS_REJECTED)
                    Foto hanya dapat diganti saat perjalanan menunggu perbaikan Keuangan.
                @elseif ($photoEvidence->first_uploaded_at)
                    Foto hanya dapat diganti pada hari pertama diunggah ({{ $photoEvidence->first_uploaded_at->translatedFormat('d M Y') }}).
                @else
                    Tanggal unggah pertama tidak diketahui, sehingga penggantian foto dikunci.
                @endif
            </small>
        @endif
    </span>
@endif
