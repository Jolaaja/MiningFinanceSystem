@extends('layouts.app')

@section('title', 'Bukti foto perjalanan')
@section('heading', 'Bukti foto perjalanan')

@section('content')
    <div class="page-intro page-intro-between">
        <p class="muted">
            Klik foto untuk melihat tanpa meninggalkan halaman.
            @if ($canEditEvidence)
                Foto dapat diganti sampai hari ini berakhir; foto lama akan dihapus.
            @endif
        </p>
        <a class="button button-secondary" href="{{ route('deliveries.index') }}">← Semua perjalanan</a>
    </div>

    <article
        class="panel delivery-detail-card"
        @if ($canReview || $delivery->submitted_by === auth()->id())
            data-evidence-status-url="{{ route('deliveries.evidence-status', $delivery) }}"
        @endif
    >
        <div class="record-heading">
            <div>
                <span class="eyebrow">Bukti foto perjalanan</span>
                <h2>{{ $delivery->delivery_date->translatedFormat('d M Y') }}</h2>
                @unless ($canReview)
                    <p class="muted">{{ $delivery->vehicle_plate }} · {{ $delivery->vehicleTypeLabel() }} · {{ $delivery->driver_name }}</p>
                @endunless
            </div>
            @unless ($canReview)
                <span class="badge badge-{{ $delivery->status }}">{{ ['in_progress' => 'Dalam perjalanan · bukti belum lengkap', 'pending' => 'Menunggu penyelesaian lama', 'approved' => 'Selesai', 'rejected' => 'Perlu diperbaiki'][$delivery->status] }}</span>
            @endunless
        </div>

        @if ($canReview)
            <section class="delivery-evidence-section" aria-label="Rincian nilai perjalanan">
                <h3>Rincian nilai perjalanan</h3>
                <p class="muted delivery-order-context">
                    {{ $delivery->order->orderNumber() }} · {{ $delivery->order->customer_name }} · {{ $delivery->order->material_name }}
                    · {{ $delivery->vehicle_plate }}@if ($delivery->vehicle_type) · {{ $delivery->vehicleTypeLabel() }}@endif
                </p>
                <div class="order-metrics">
                    <div>
                        <span>Jumlah ditagihkan</span>
                        <strong>
                            @if ($delivery->status === 'approved' && $delivery->billable_quantity !== null)
                                {{ number_format((float) $delivery->billable_quantity, 2, ',', '.') }} {{ $delivery->order->unitLabel() }}
                            @elseif ($delivery->status === 'approved')
                                Jumlah belum tercatat
                            @else
                                Belum final
                            @endif
                        </strong>
                    </div>
                    <div>
                        <span>Tarif per satuan</span>
                        <strong>Rp {{ number_format($delivery->unit_price, 0, ',', '.') }} / {{ $delivery->order->unitLabel() }}</strong>
                    </div>
                    <div>
                        <span>Nilai perjalanan</span>
                        <strong>
                            @if ($delivery->status === 'approved')
                                Rp {{ number_format($delivery->revenue_amount, 0, ',', '.') }}
                            @else
                                Belum final
                            @endif
                        </strong>
                    </div>
                </div>
                @if ($delivery->status === 'approved')
                    <p class="form-hint">Nilai perjalanan belum tentu sudah diterima. Pembayaran pelanggan dicatat terpisah di Laporan Usaha.</p>
                @else
                    <p class="form-hint">Tarif mengikuti pesanan. Jumlah dan nilai perjalanan final akan tersedia setelah catatan disetujui.</p>
                @endif
            </section>
        @endif

        @unless ($canReview)
            <p class="muted delivery-order-context">
                {{ $delivery->order->orderNumber() }} · {{ $delivery->order->customer_name }} · {{ $delivery->order->material_name }}
                · Dicatat {{ $delivery->submitter?->name ?? 'akun dihapus' }}
            </p>
            <div class="order-metrics">
                <div><span>Muat</span><strong>{{ number_format((float) $delivery->loaded_quantity, 2, ',', '.') }} {{ $delivery->order->unitLabel() }}</strong></div>
                <div><span>Bongkar diterima</span><strong>{{ number_format((float) $delivery->unloaded_quantity, 2, ',', '.') }} {{ $delivery->order->unitLabel() }}</strong></div>
                @if ($delivery->ticket_reference)
                    <div><span>Tiket / surat jalan</span><strong>{{ $delivery->ticket_reference }}</strong></div>
                @endif
                @if ($canViewFinancials && $delivery->status === 'approved')
                    <div><span>Nilai pemasukan</span><strong>Rp {{ number_format($delivery->revenue_amount, 0, ',', '.') }}</strong></div>
                @endif
            </div>

            @if ($delivery->note)
                <p class="form-hint">Catatan lapangan: {{ $delivery->note }}</p>
            @endif
            @if ($delivery->review_note)
                <div class="alert {{ $delivery->status === 'rejected' ? 'alert-error' : 'alert-info' }}" role="status">
                    <strong>Catatan sebelumnya</strong><p>{{ $delivery->review_note }}</p>
                </div>
            @endif
        @endunless

        <section class="delivery-evidence-section" aria-label="Foto bukti perjalanan">
            <h3>Foto perjalanan</h3>
            @if ($canReview)
                <p class="form-hint" role="note">Mode lihat saja: Keuangan dapat memeriksa bukti dan waktu unggah. Penggantian foto hanya tersedia bagi Manager Lapangan yang membuat catatan pada hari perjalanan.</p>
            @endif
            <p class="form-hint" data-evidence-update-feedback aria-live="polite"></p>
            <div class="action-row">
                @php($hasEvidence = false)
                @foreach ($evidenceLinks as $evidenceType => $evidence)
                    @if ($delivery->{$evidence['column']})
                        @php($hasEvidence = true)
                        @php($uploadedAt = $delivery->{$evidence['captured_at']})
                        @php($uploadedBy = $latestEvidenceUpdates[$evidenceType]['actor_name'] ?? $delivery->submitter?->name ?? 'akun dihapus')
                        @php($evidenceVersion = $latestEvidenceUpdates[$evidenceType]['version'] ?? $uploadedAt?->timestamp ?? 0)
                        <span class="delivery-evidence-item" data-evidence-item data-evidence-type="{{ $evidenceType }}">
                            <a
                                class="button button-secondary button-small"
                                href="{{ route('deliveries.evidence', ['delivery' => $delivery, 'evidenceType' => $evidenceType, 'v' => $evidenceVersion]) }}"
                                data-evidence-preview
                                data-evidence-url="{{ route('deliveries.evidence', ['delivery' => $delivery, 'evidenceType' => $evidenceType, 'v' => $evidenceVersion]) }}"
                                data-evidence-label="{{ $evidence['label'] }}"
                            >Lihat foto {{ $evidence['label'] }} →</a>
                            <small class="form-hint" data-evidence-meta>
                                Unggah terakhir:
                                <span data-evidence-uploaded-at="{{ $uploadedAt?->toIso8601String() }}" data-evidence-version="{{ $evidenceVersion }}">{{ $uploadedAt?->translatedFormat('d M Y, H:i') ?? 'Waktu unggah belum tercatat' }}</span>
                                · oleh <span data-evidence-uploaded-by>{{ $uploadedBy }}</span>
                            </small>
                            @if ($canEditEvidence)
                                <form
                                    method="POST"
                                    action="{{ route('deliveries.evidence.update', ['delivery' => $delivery, 'evidenceType' => $evidenceType]) }}"
                                    enctype="multipart/form-data"
                                    class="form-stack delivery-evidence-edit"
                                >
                                    @csrf
                                    @method('PUT')
                                    <label for="replacement-{{ $evidenceType }}">Pilih foto pengganti</label>
                                    <input
                                        id="replacement-{{ $evidenceType }}"
                                        name="evidence"
                                        type="file"
                                        accept="image/jpeg,image/png,image/webp"
                                        required
                                    >
                                    @error('evidence')<small class="field-error">{{ $message }}</small>@enderror
                                    <button class="button button-secondary button-small" type="submit">Simpan foto pengganti</button>
                                </form>
                            @endif
                        </span>
                    @endif
                @endforeach
                @unless ($hasEvidence)
                    <small class="muted">Foto bukti belum tersedia untuk catatan lama ini.</small>
                @endunless
            </div>
            @if ($isDeliveryOwner && $hasEvidence && ! $canEditEvidence)
                <p class="form-hint" role="note">
                    @if ($isEvidenceEditExpired)
                        Batas penggantian foto sudah lewat. Foto hanya dapat diganti oleh Manager Lapangan yang membuat catatan pada hari perjalanan ({{ $delivery->delivery_date->translatedFormat('d M Y') }}).
                    @else
                        Foto dapat diganti oleh Manager Lapangan yang membuat catatan pada hari perjalanan ({{ $delivery->delivery_date->translatedFormat('d M Y') }}).
                    @endif
                </p>
            @endif
        </section>

        <dialog class="evidence-preview-dialog" data-evidence-dialog aria-label="Pratinjau foto perjalanan">
            <div class="evidence-preview-content">
                <button class="button button-secondary button-small" type="button" data-evidence-close>Tutup</button>
                <img data-evidence-image alt="">
                <p data-evidence-caption></p>
            </div>
        </dialog>

        @unless ($canReview)
            @if ($delivery->status === 'in_progress' && $delivery->submitted_by === auth()->id())
                <form method="POST" action="{{ route('deliveries.complete', $delivery) }}" enctype="multipart/form-data" class="form-stack">
                    @csrf
                    <h3>{{ $delivery->arrival_evidence_path ? 'Lengkapi foto serah-terima' : 'Lengkapi foto tiba dan serah-terima' }}</h3>
                    <p class="form-hint">
                        @if ($delivery->arrival_evidence_path)
                            Foto saat tiba sudah tercatat. Unggah foto serah-terima untuk menyelesaikan perjalanan.
                        @else
                            Pilih atau ambil kedua foto, lalu simpan sekaligus. Waktu server dicatat saat bukti dikirim.
                        @endif
                    </p>
                    <div class="form-grid">
                        @unless ($delivery->arrival_evidence_path)
                            <x-live-camera-capture
                                name="arrival_evidence"
                                id="arrival_evidence_{{ $delivery->id }}"
                                label="Foto kendaraan dan muatan saat tiba"
                                hint="Ambil sebelum muatan dibongkar. Bisa memakai kamera atau upload dari perangkat."
                            />
                        @endunless
                        <x-live-camera-capture
                            name="unloading_evidence"
                            id="unloading_evidence_{{ $delivery->id }}"
                            label="Foto setelah bongkar / serah-terima"
                            hint="Ambil setelah muatan diterima atau saat bak kendaraan terlihat kosong."
                        />
                    </div>
                    @if ($delivery->revenue_trigger === 'manual_confirmation')
                        <div class="field">
                            <label for="billable-{{ $delivery->id }}">Jumlah yang ditagihkan ({{ $delivery->order->unitLabel() }}) <span class="required">*</span></label>
                            <input id="billable-{{ $delivery->id }}" name="billable_quantity" type="number" min="0.01" max="{{ $delivery->unloaded_quantity }}" step="0.01" value="{{ old('billable_quantity') }}" required>
                            @error('billable_quantity')<small class="field-error">{{ $message }}</small>@enderror
                        </div>
                    @endif
                    <div class="form-actions">
                        <button class="button button-primary" type="submit">Selesaikan perjalanan <span>→</span></button>
                    </div>
                </form>
            @endif

            @if ($delivery->status === 'pending' && $delivery->submitted_by === auth()->id())
                @if ($delivery->ticket_evidence_path && $delivery->departure_evidence_path && $delivery->arrival_evidence_path && $delivery->unloading_evidence_path)
                    <form method="POST" action="{{ route('deliveries.legacy-complete', $delivery) }}" class="form-stack">
                        @csrf
                        <h3>Selesaikan catatan lama</h3>
                        <p class="form-hint">Catatan ini menunggu proses dari alur sebelumnya. Selesaikan agar pemasukan pesanan diperbarui.</p>
                        @if ($delivery->revenue_trigger === 'manual_confirmation')
                            <div class="field">
                                <label for="legacy-billable-{{ $delivery->id }}">Jumlah yang ditagihkan ({{ $delivery->order->unitLabel() }}) <span class="required">*</span></label>
                                <input id="legacy-billable-{{ $delivery->id }}" name="billable_quantity" type="number" min="0.01" max="{{ $delivery->unloaded_quantity }}" step="0.01" value="{{ old('billable_quantity') }}" required>
                                @error('billable_quantity')<small class="field-error">{{ $message }}</small>@enderror
                            </div>
                        @endif
                        <div class="form-actions">
                            <button class="button button-primary" type="submit">Selesaikan catatan</button>
                        </div>
                    </form>
                @else
                    <div class="alert alert-error" role="status">Catatan lama belum memiliki empat foto lengkap. Hubungi pengelola sistem sebelum menyelesaikannya.</div>
                @endif
            @endif
        @endunless
    </article>
@endsection
