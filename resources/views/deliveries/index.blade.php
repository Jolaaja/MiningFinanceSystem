@extends('layouts.app')

@section('title', 'Muat & bongkar')
@section('heading', 'Muat & bongkar')

@section('content')
    <div class="page-intro page-intro-between">
        <p class="muted">Satu baris untuk setiap perjalanan kendaraan. Catatan yang dikirim menunggu pemeriksaan keuangan.</p>
        @can('submit-deliveries')
            <a class="button button-primary" href="{{ route('deliveries.create') }}">＋ Catat perjalanan</a>
        @endcan
    </div>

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
                    <option value="pending" @selected(($filters['status'] ?? '') === 'pending')>Menunggu</option>
                    <option value="approved" @selected(($filters['status'] ?? '') === 'approved')>Disetujui</option>
                    <option value="rejected" @selected(($filters['status'] ?? '') === 'rejected')>Ditolak</option>
                </select>
            </div>
            <button class="button button-secondary button-small" type="submit">Terapkan</button>
            @if (! empty($filters['q']) || ! empty($filters['status']))
                <a class="button button-quiet button-small" href="{{ route('deliveries.index') }}">Hapus penyaringan</a>
            @endif
        </form>
    </section>

    <section class="record-list" aria-label="Daftar catatan muat-bongkar">
        @forelse ($deliveries as $delivery)
            <article class="panel delivery-card" id="delivery-{{ $delivery->id }}">
                <div class="record-heading">
                    <div>
                        <span class="eyebrow">{{ $delivery->delivery_date->translatedFormat('d M Y') }} · {{ $delivery->order->orderNumber() }}</span>
                        <h2>{{ $delivery->vehicle_plate }} <span class="muted">· {{ $delivery->driver_name }}</span></h2>
                        <p class="muted">{{ $delivery->order->customer_name }} · {{ $delivery->order->material_name }} · Dicatat {{ $delivery->submitter?->name ?? 'akun dihapus' }}</p>
                    </div>
                    <span class="badge badge-{{ $delivery->status }}">{{ ['pending' => 'Menunggu pemeriksaan Keuangan', 'approved' => 'Disetujui', 'rejected' => 'Perlu diperbaiki'][$delivery->status] }}</span>
                </div>

                <div class="order-metrics">
                    <div><span>Muat</span><strong>{{ number_format((float) $delivery->loaded_quantity, 2, ',', '.') }} {{ $delivery->order->unitLabel() }}</strong></div>
                    <div><span>Bongkar diterima</span><strong>{{ number_format((float) $delivery->unloaded_quantity, 2, ',', '.') }} {{ $delivery->order->unitLabel() }}</strong></div>
                    @if ($delivery->ticket_reference)
                        <div><span>Tiket / surat jalan</span><strong>{{ $delivery->ticket_reference }}</strong></div>
                    @endif
                    @if ($canViewAll && $delivery->status === 'approved')
                        <div><span>Nilai pemasukan</span><strong>Rp {{ number_format($delivery->revenue_amount, 0, ',', '.') }}</strong></div>
                    @endif
                </div>
                @php($evidenceLinks = [
                    'ticket_evidence_path' => ['type' => 'ticket', 'label' => 'Tiket / surat jalan'],
                    'departure_evidence_path' => ['type' => 'departure', 'label' => 'Sebelum berangkat'],
                    'arrival_evidence_path' => ['type' => 'arrival', 'label' => 'Saat tiba'],
                    'unloading_evidence_path' => ['type' => 'unloading', 'label' => 'Setelah bongkar / serah terima'],
                ])
                <div class="action-row" aria-label="Foto bukti perjalanan">
                    @php($hasEvidence = false)
                    @foreach ($evidenceLinks as $column => $evidence)
                        @if ($delivery->{$column})
                            @php($hasEvidence = true)
                            <a class="button button-secondary button-small" href="{{ route('deliveries.evidence', ['delivery' => $delivery, 'evidenceType' => $evidence['type']]) }}" target="_blank" rel="noopener">Lihat foto {{ $evidence['label'] }} →</a>
                        @endif
                    @endforeach
                    @unless ($hasEvidence)
                        <small class="muted">Foto bukti belum tersedia untuk catatan lama ini.</small>
                    @endunless
                </div>
                @if ($delivery->note)
                    <p class="form-hint">Catatan lapangan: {{ $delivery->note }}</p>
                @endif
                @if ($delivery->review_note)
                    <div class="alert {{ $delivery->status === 'rejected' ? 'alert-error' : 'alert-info' }}" role="status">
                        <strong>Catatan Keuangan</strong><p>{{ $delivery->review_note }}</p>
                    </div>
                @endif

                @if ($canReview && $delivery->status === 'pending')
                    <form method="POST" action="{{ route('deliveries.review', $delivery) }}" class="review-form delivery-review-form">
                        @csrf
                        <div class="field">
                            <label for="decision-{{ $delivery->id }}">Keputusan</label>
                            <select id="decision-{{ $delivery->id }}" name="status" required>
                                <option value="">Pilih keputusan</option>
                                <option value="approved">Setujui catatan</option>
                                <option value="rejected">Tolak dan minta perbaikan</option>
                            </select>
                        </div>
                        @if ($delivery->revenue_trigger === 'manual_confirmation')
                            <div class="field">
                                <label for="billable-{{ $delivery->id }}">Jumlah yang ditagihkan ({{ $delivery->order->unitLabel() }})</label>
                                <input id="billable-{{ $delivery->id }}" name="billable_quantity" type="number" min="0.01" max="{{ $delivery->unloaded_quantity }}" step="0.01">
                            </div>
                        @endif
                        <div class="field">
                            <label for="review-note-{{ $delivery->id }}">Catatan pemeriksaan <span class="optional">(wajib jika ditolak)</span></label>
                            <input id="review-note-{{ $delivery->id }}" name="review_note" maxlength="1000" placeholder="Jelaskan bagian yang perlu diperbaiki">
                        </div>
                        <button class="button button-secondary button-small" type="submit">Simpan pemeriksaan</button>
                    </form>
                @endif
            </article>
        @empty
            <div class="panel empty-state">
                <span>▤</span>
                <strong>{{ ! empty($filters['q']) || ! empty($filters['status']) ? 'Tidak ada catatan yang cocok' : 'Belum ada catatan perjalanan' }}</strong>
                <p>{{ $canViewAll ? 'Catatan muat-bongkar akan tampil di sini setelah dikirim.' : 'Catat perjalanan pertama melalui formulir singkat dari HP.' }}</p>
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
