@extends('layouts.app')

@section('title', 'Muat & bongkar')
@section('heading', 'Muat & bongkar')

@section('content')
    <div class="page-intro page-intro-between">
        <p class="muted">
            @if ($canReview)
                Lihat foto bukti perjalanan yang sudah diselesaikan Manager Lapangan.
            @else
                Kelola perjalanan dan bukti fotonya. Setelah muatan diterima, kirim foto tiba dan serah-terima sekaligus dari satu formulir.
            @endif
        </p>
        @can('submit-deliveries')
            <a class="button button-primary" href="{{ route('deliveries.create') }}">＋ Catat perjalanan</a>
        @endcan
    </div>

    @if ($errors->has('delivery_order_id'))
        <div class="alert alert-error" role="alert">{{ $errors->first('delivery_order_id') }}</div>
    @endif

    @unless ($canReview)
        <section class="panel report-filter">
            <form method="GET" action="{{ route('deliveries.index') }}" class="filter-row">
                <div class="field filter-search">
                    <label for="delivery-search">Cari catatan</label>
                    <input id="delivery-search" name="q" type="search" value="{{ $filters['q'] ?? '' }}" maxlength="100" placeholder="Kendaraan, tiket, pelanggan">
                </div>
                <div class="field">
                    <label for="delivery-status">Status</label>
                    <select id="delivery-status" name="status">
                        <option value="">Semua status</option>
                        <option value="in_progress" @selected(($filters['status'] ?? '') === 'in_progress')>Dalam perjalanan</option>
                        <option value="pending" @selected(($filters['status'] ?? '') === 'pending')>Menunggu penyelesaian</option>
                        <option value="approved" @selected(($filters['status'] ?? '') === 'approved')>Selesai</option>
                        <option value="rejected" @selected(($filters['status'] ?? '') === 'rejected')>Perlu diperbaiki</option>
                    </select>
                </div>
                <button class="button button-secondary button-small" type="submit">Terapkan</button>
                @if (! empty($filters['q']) || ! empty($filters['status']))
                    <a class="button button-quiet button-small" href="{{ route('deliveries.index') }}">Hapus penyaringan</a>
                @endif
            </form>
        </section>
    @endunless

    <section class="record-list" aria-label="Daftar catatan muat-bongkar">
        @forelse ($deliveries as $delivery)
            <article class="panel delivery-card" id="delivery-{{ $delivery->id }}">
                @if ($canReview)
                    <div class="record-heading">
                        <div>
                            <span class="eyebrow">Bukti foto perjalanan</span>
                            <h2>{{ $delivery->delivery_date->translatedFormat('d M Y') }}</h2>
                        </div>
                    </div>
                @else
                    <div class="record-heading">
                        <div>
                            <span class="eyebrow">{{ $delivery->delivery_date->translatedFormat('d M Y') }} · {{ $delivery->order->orderNumber() }}</span>
                            <h2>{{ $delivery->vehicle_plate }} <span class="muted">· {{ $delivery->vehicleTypeLabel() }} · {{ $delivery->driver_name }}</span></h2>
                            <p class="muted">{{ $delivery->order->customer_name }} · {{ $delivery->order->material_name }} · Dicatat {{ $delivery->submitter?->name ?? 'akun dihapus' }}</p>
                        </div>
                        <span class="badge badge-{{ $delivery->status }}">{{ ['in_progress' => 'Dalam perjalanan · bukti belum lengkap', 'pending' => 'Menunggu penyelesaian lama', 'approved' => 'Selesai', 'rejected' => 'Perlu diperbaiki'][$delivery->status] }}</span>
                    </div>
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
                @endif
                @php($evidenceLinks = [
                    'ticket_evidence_path' => ['type' => 'ticket', 'label' => 'Tiket / surat jalan', 'captured_at' => 'ticket_evidence_captured_at'],
                    'departure_evidence_path' => ['type' => 'departure', 'label' => 'Sebelum berangkat', 'captured_at' => 'departure_evidence_captured_at'],
                    'arrival_evidence_path' => ['type' => 'arrival', 'label' => 'Saat tiba', 'captured_at' => 'arrival_evidence_captured_at'],
                    'unloading_evidence_path' => ['type' => 'unloading', 'label' => 'Setelah bongkar / serah terima', 'captured_at' => 'unloading_evidence_captured_at'],
                ])
                <div class="action-row" aria-label="Foto bukti perjalanan">
                    @php($hasEvidence = false)
                    @foreach ($evidenceLinks as $column => $evidence)
                        @if ($delivery->{$column})
                            @php($hasEvidence = true)
                            <span>
                                <a class="button button-secondary button-small" href="{{ route('deliveries.evidence', ['delivery' => $delivery, 'evidenceType' => $evidence['type']]) }}" target="_blank" rel="noopener">Lihat foto {{ $evidence['label'] }} →</a>
                                @if ($delivery->{$evidence['captured_at']})
                                    <small class="form-hint">Waktu server: {{ $delivery->{$evidence['captured_at']}->format('d M Y, H:i') }}</small>
                                @endif
                            </span>
                        @endif
                    @endforeach
                    @unless ($hasEvidence)
                        <small class="muted">Foto bukti belum tersedia untuk catatan lama ini.</small>
                    @endunless
                </div>
                @unless ($canReview)
                    @if ($delivery->note)
                        <p class="form-hint">Catatan lapangan: {{ $delivery->note }}</p>
                    @endif
                    @if ($delivery->review_note)
                        <div class="alert {{ $delivery->status === 'rejected' ? 'alert-error' : 'alert-info' }}" role="status">
                            <strong>Catatan sebelumnya</strong><p>{{ $delivery->review_note }}</p>
                        </div>
                    @endif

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
        @empty
            <div class="panel empty-state">
                <span>▤</span>
                <strong>{{ ! empty($filters['q']) || ! empty($filters['status']) ? 'Tidak ada catatan yang cocok' : 'Belum ada catatan perjalanan' }}</strong>
                <p>{{ $canReview ? 'Bukti foto akan tampil setelah Manager Lapangan menyelesaikan perjalanan.' : 'Catat pesanan terlebih dahulu, lalu mulai perjalanan dari menu ini.' }}</p>
                @if (empty($filters['q']) && empty($filters['status']))
                    @can('submit-deliveries')
                    <a class="button button-primary" href="{{ route('deliveries.create') }}">Catat perjalanan pertama</a>
                    @endcan
                @endif
            </div>
        @endforelse
    </section>

    <div class="pagination-wrap">{{ $deliveries->links() }}</div>
@endsection
