@extends('layouts.app')

@section('title', 'Bukti foto perjalanan')
@section('heading', 'Bukti foto perjalanan')

@section('content')
    <div class="page-intro page-intro-between">
        <p class="muted">
            Klik foto untuk melihat tanpa meninggalkan halaman.
            @if ($canEditEvidence)
                @if ($delivery->status === \App\Models\Delivery::STATUS_REJECTED && $isDeliveryOwner)
                    Foto yang diminta dapat diganti oleh pengunggah awal selama perjalanan menunggu perbaikan.
                @else
                    Foto dapat diganti oleh pengunggah awal pada tanggal pertama foto tersebut diunggah.
                @endif
            @endif
        </p>
        <a class="button button-secondary" href="{{ route('deliveries.index') }}">← Semua perjalanan</a>
    </div>

    <details class="panel finance-feature-guide" open>
        <summary class="finance-guide-summary">
            <span>
                <strong>Cara membaca bukti perjalanan</strong>
                <small>Cocokkan urutan foto, jumlah muat-bongkar, dan status verifikasi.</small>
            </span>
            <span aria-hidden="true">⌄</span>
        </summary>
        <div class="finance-guide-steps">
            <div>
                <span>1</span>
                <p><strong>Periksa tahapan foto</strong><small>Tiket, muatan sebelum berangkat, tiba, dan serah-terima.</small></p>
            </div>
            <div>
                <span>2</span>
                <p><strong>Cocokkan jumlah</strong><small>Bandingkan muat, bongkar, jumlah ditagihkan, dan satuan pesanan.</small></p>
            </div>
            <div>
                <span>3</span>
                <p><strong>Lanjutkan status</strong><small>Selesaikan, perbaiki, atau verifikasi sesuai peran akun.</small></p>
            </div>
        </div>
    </details>

    <article
        class="panel delivery-detail-card"
    >
        <div class="record-heading">
            <div>
                <span class="eyebrow">Bukti foto perjalanan</span>
                <h2>{{ $delivery->delivery_date->translatedFormat('d M Y') }}</h2>
                @unless ($canReview)
                    <p class="muted">{{ $delivery->vehicle_plate }} · {{ $delivery->vehicleTypeLabel() }} · {{ $delivery->driver_name }}</p>
                @endunless
            </div>
            <span class="badge {{ $delivery->statusBadgeClass() }}">{{ $delivery->statusLabel() }}</span>
        </div>

        @if ($canReview)
            <section class="delivery-evidence-section" aria-label="Rincian pendapatan perjalanan">
                <h3>Rincian pendapatan perjalanan</h3>
                <p class="muted delivery-order-context">
                    {{ $delivery->order->orderNumber() }} · {{ $delivery->order->customer_name }} · {{ $delivery->order->material_name }}
                    · {{ $delivery->vehicle_plate }} · {{ $delivery->driver_name }}@if ($delivery->vehicle_type) · {{ $delivery->vehicleTypeLabel() }}@endif
                </p>
                <div class="order-metrics">
                    <div><span>Jumlah muat</span><strong>{{ number_format((float) $delivery->loaded_quantity, 2, ',', '.') }} {{ $delivery->order->unitLabel() }}</strong></div>
                    <div><span>Jumlah bongkar diterima</span><strong>{{ number_format((float) $delivery->unloaded_quantity, 2, ',', '.') }} {{ $delivery->order->unitLabel() }}</strong></div>
                    <div>
                        <span>Jumlah ditagihkan</span>
                        <strong>
                            @if (in_array($delivery->status, [\App\Models\Delivery::STATUS_AWAITING_REVIEW, \App\Models\Delivery::STATUS_APPROVED, \App\Models\Delivery::STATUS_REJECTED], true) && $delivery->billable_quantity !== null)
                                {{ number_format((float) $delivery->billable_quantity, 2, ',', '.') }} {{ $delivery->order->unitLabel() }}
                            @elseif ($delivery->status === \App\Models\Delivery::STATUS_APPROVED)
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
                            @if ($delivery->status === \App\Models\Delivery::STATUS_APPROVED)
                                Rp {{ number_format($delivery->revenue_amount, 0, ',', '.') }} · disetujui
                            @elseif (in_array($delivery->status, [\App\Models\Delivery::STATUS_AWAITING_REVIEW, \App\Models\Delivery::STATUS_REJECTED], true))
                                Rp {{ number_format($delivery->revenue_amount, 0, ',', '.') }} · belum disetujui
                            @else
                                Belum final
                            @endif
                        </strong>
                    </div>
                </div>
                @if ($delivery->status === \App\Models\Delivery::STATUS_APPROVED)
                    <p class="form-hint">
                        Disetujui oleh {{ $delivery->reviewer?->name ?? 'akun Keuangan yang sudah tidak aktif' }}
                        @if ($delivery->reviewed_at) pada {{ $delivery->reviewed_at->translatedFormat('d M Y, H:i') }}@endif.
                        Pembayaran pelanggan dicatat terpisah.
                    </p>
                @elseif ($delivery->status === \App\Models\Delivery::STATUS_AWAITING_REVIEW)
                    <p class="form-hint">Nilai ini belum masuk laporan pendapatan atau dapat ditagihkan sampai disetujui Keuangan.</p>
                @elseif ($delivery->status === \App\Models\Delivery::STATUS_REJECTED)
                    <p class="form-hint">Nilai ini belum masuk laporan pendapatan atau dapat ditagihkan. Manager Lapangan dapat memperbaiki data dan bukti yang diminta.</p>
                @else
                    <p class="form-hint">Tarif mengikuti pesanan. Jumlah dan nilai perjalanan final akan dihitung setelah catatan lapangan selesai.</p>
                @endif
                @if ($delivery->status === \App\Models\Delivery::STATUS_REJECTED && $delivery->review_note)
                    <div class="alert alert-error" role="status">
                        <strong>Catatan perbaikan dari Keuangan</strong><p>{{ $delivery->review_note }}</p>
                    </div>
                @endif
            </section>

            @if ($delivery->status === \App\Models\Delivery::STATUS_AWAITING_REVIEW)
                <section class="delivery-evidence-section">
                    <h3>Verifikasi Keuangan</h3>
                    <p class="form-hint">Periksa tarif, jumlah ditagihkan, dan empat foto bukti sebelum menyetujui nilai pendapatan.</p>
                    <form method="POST" action="{{ route('deliveries.review', $delivery) }}" class="form-stack">
                        @csrf
                        <div class="field">
                            <label for="review_note">Catatan verifikasi <span class="optional">(wajib jika dikembalikan)</span></label>
                            <textarea id="review_note" name="review_note" rows="3" maxlength="1000">{{ old('review_note') }}</textarea>
                            @error('review_note')<small class="field-error">{{ $message }}</small>@enderror
                        </div>
                        @error('status')<small class="field-error">{{ $message }}</small>@enderror
                        <div class="form-actions">
                            <button class="button button-primary" type="submit" name="status" value="approved">Setujui pendapatan</button>
                            <button class="button button-secondary" type="submit" name="status" value="rejected">Kembalikan untuk perbaikan</button>
                        </div>
                    </form>
                </section>
            @endif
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
                    <div><span>Pendapatan disetujui</span><strong>Rp {{ number_format($delivery->revenue_amount, 0, ',', '.') }}</strong></div>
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
                <p class="form-hint" role="note">Mode lihat saja: Keuangan dapat memeriksa foto dan riwayat unggah. Hanya pengunggah awal yang dapat mengganti foto pada hari pertama foto tersebut diunggah.</p>
            @endif
            <div class="action-row">
                @php($hasEvidence = false)
                @foreach ($evidenceLinks as $evidenceType => $evidence)
                    @if ($delivery->{$evidence['column']})
                        @php($hasEvidence = true)
                        <x-photo-evidence :record="$delivery" :type="'delivery_'.$evidenceType" :label="$evidence['label']" />
                    @endif
                @endforeach
                @unless ($hasEvidence)
                    <small class="muted">Foto bukti belum tersedia untuk catatan lama ini.</small>
                @endunless
            </div>
        </section>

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
                                hint="Ambil sebelum muatan dibongkar dengan kamera langsung."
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

            @if ($delivery->status === \App\Models\Delivery::STATUS_REJECTED && $isDeliveryOwner)
                <form method="POST" action="{{ route('deliveries.resubmit', $delivery) }}" class="form-stack">
                    @csrf
                    <h3>Perbaiki dan ajukan ulang perjalanan</h3>
                    <p class="form-hint">Periksa catatan Keuangan. Ganti foto yang diminta melalui tautan penggantian pada bukti di atas, lalu kirim ulang.</p>
                    @if ($delivery->order->quantity_unit !== \App\Models\DeliveryOrder::UNIT_TRIP)
                        <div class="form-grid">
                            <div class="field">
                                <label for="correction-loaded-{{ $delivery->id }}">Jumlah muat ({{ $delivery->order->unitLabel() }}) <span class="required">*</span></label>
                                <input id="correction-loaded-{{ $delivery->id }}" name="loaded_quantity" type="number" min="0.01" max="999999.99" step="0.01" value="{{ old('loaded_quantity', $delivery->loaded_quantity) }}" required>
                                @error('loaded_quantity')<small class="field-error">{{ $message }}</small>@enderror
                            </div>
                            <div class="field">
                                <label for="correction-unloaded-{{ $delivery->id }}">Jumlah bongkar diterima ({{ $delivery->order->unitLabel() }}) <span class="required">*</span></label>
                                <input id="correction-unloaded-{{ $delivery->id }}" name="unloaded_quantity" type="number" min="0.01" max="999999.99" step="0.01" value="{{ old('unloaded_quantity', $delivery->unloaded_quantity) }}" required>
                                @error('unloaded_quantity')<small class="field-error">{{ $message }}</small>@enderror
                            </div>
                        </div>
                    @endif
                    @if ($delivery->revenue_trigger === \App\Models\DeliveryOrder::BILLING_MANUAL)
                        <div class="field">
                            <label for="correction-billable-{{ $delivery->id }}">Jumlah yang ditagihkan ({{ $delivery->order->unitLabel() }}) <span class="required">*</span></label>
                            <input id="correction-billable-{{ $delivery->id }}" name="billable_quantity" type="number" min="0.01" max="{{ $delivery->unloaded_quantity }}" step="0.01" value="{{ old('billable_quantity', $delivery->billable_quantity) }}" required>
                            @error('billable_quantity')<small class="field-error">{{ $message }}</small>@enderror
                        </div>
                    @endif
                    <div class="form-actions">
                        <button class="button button-primary" type="submit">Ajukan ulang untuk verifikasi</button>
                    </div>
                </form>
            @endif
        @endunless
    </article>
@endsection
