@extends('layouts.app')

@section('title', 'Muat & bongkar')
@section('heading', 'Muat & bongkar')

@section('content')
    <div class="page-intro page-intro-between">
        <p class="muted">
            @if ($canReview)
                Verifikasi nilai pendapatan dari perjalanan yang diselesaikan Manager Lapangan.
            @else
                Kelola perjalanan dan bukti fotonya. Setelah muatan diterima, kirim foto tiba dan serah-terima sekaligus dari satu formulir. Foto yang keliru hanya dapat diganti oleh pengunggah awal pada tanggal pertama foto tersebut diunggah.
            @endif
        </p>
        @can('submit-deliveries')
            <a class="button button-primary" href="{{ route('deliveries.create') }}">＋ Catat perjalanan</a>
        @endcan
    </div>

    @if ($errors->has('delivery_order_id'))
        <div class="alert alert-error" role="alert">{{ $errors->first('delivery_order_id') }}</div>
    @endif

    <details class="panel finance-feature-guide" open>
        <summary class="finance-guide-summary">
            <span>
                <strong>Cara memakai Muat &amp; bongkar</strong>
                <small>Ikuti status perjalanan dari mulai, selesai, verifikasi, sampai diperbaiki.</small>
            </span>
            <span aria-hidden="true">⌄</span>
        </summary>
        <div class="finance-guide-steps">
            <div>
                <span>1</span>
                <p><strong>Mulai perjalanan</strong><small>Pilih pesanan, kendaraan, sopir, dan kirim foto tiket serta muatan.</small></p>
            </div>
            <div>
                <span>2</span>
                <p><strong>Lengkapi tiba dan bongkar</strong><small>Ambil foto saat tiba dan serah-terima lalu selesaikan perjalanan.</small></p>
            </div>
            <div>
                <span>3</span>
                <p><strong>Periksa hasil verifikasi</strong><small>Keuangan menyetujui atau mengembalikan perjalanan dengan catatan.</small></p>
            </div>
        </div>
    </details>

    <section class="panel finance-shortcuts" aria-labelledby="delivery-shortcuts-heading">
        <div class="panel-heading">
            <div>
                <h3 id="delivery-shortcuts-heading">Shortcut perjalanan</h3>
                <p class="muted">Buka perjalanan sesuai tahap yang perlu ditindaklanjuti.</p>
            </div>
        </div>
        <div class="finance-shortcut-grid finance-shortcut-grid-wide">
            @foreach ([
                'all' => ['label' => 'Semua', 'hint' => 'Seluruh perjalanan', 'icon' => 'ALL'],
                'in_progress' => ['label' => 'Dalam perjalanan', 'hint' => 'Belum tiba dan selesai', 'icon' => '◷'],
                'pending' => ['label' => 'Menunggu penyelesaian', 'hint' => 'Catatan lama', 'icon' => '…'],
                'awaiting_review' => ['label' => 'Menunggu verifikasi', 'hint' => 'Perlu pemeriksaan Keuangan', 'icon' => 'V'],
                'approved' => ['label' => 'Disetujui', 'hint' => 'Pendapatan sudah terverifikasi', 'icon' => '✓'],
                'rejected' => ['label' => 'Perlu diperbaiki', 'hint' => 'Ada catatan Keuangan', 'icon' => '×'],
            ] as $status => $item)
                @if ($status !== 'in_progress' || ! $canReview)
                    <a class="finance-shortcut {{ ($filters['status'] ?? null) === $status || ($status === 'all' && ! isset($filters['status'])) ? 'active' : '' }}" href="{{ route('deliveries.index', ['status' => $status === 'all' ? null : $status, 'q' => $filters['q'] ?? null, 'date_from' => $filters['date_from'] ?? null, 'date_to' => $filters['date_to'] ?? null]) }}">
                        <span aria-hidden="true">{{ $item['icon'] }}</span>
                        <span><strong>{{ $item['label'] }}</strong><small>{{ $item['hint'] }}</small></span>
                        <span class="finance-shortcut-count">{{ number_format($statusCounts[$status], 0, ',', '.') }}</span>
                    </a>
                @endif
            @endforeach
        </div>
    </section>

    <section class="panel report-filter">
            <form method="GET" action="{{ route('deliveries.index') }}" class="filter-row">
                <div class="field filter-search">
                    <label for="delivery-search">{{ $canReview ? 'Cari perjalanan' : 'Cari catatan' }}</label>
                    <input id="delivery-search" name="q" type="search" value="{{ $filters['q'] ?? '' }}" maxlength="100" placeholder="Kendaraan, tiket, pelanggan">
                </div>
                <div class="field">
                    <label for="delivery-status">Status</label>
                    <select id="delivery-status" name="status">
                        <option value="">Semua status</option>
                        @foreach ($statusOptions as $status => $label)
                            <option value="{{ $status }}" @selected(($filters['status'] ?? '') === $status)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="field">
                    <label for="delivery-date-from">Dari tanggal</label>
                    <input id="delivery-date-from" name="date_from" type="date" value="{{ $filters['date_from'] ?? '' }}">
                </div>
                <div class="field">
                    <label for="delivery-date-to">Sampai tanggal</label>
                    <input id="delivery-date-to" name="date_to" type="date" value="{{ $filters['date_to'] ?? '' }}">
                </div>
                <button class="button button-secondary button-small" type="submit">Terapkan</button>
                @if (! empty($filters['q']) || ! empty($filters['status']) || ! empty($filters['date_from']) || ! empty($filters['date_to']))
                    <a class="button button-quiet button-small" href="{{ route('deliveries.index') }}">Hapus penyaringan</a>
                @endif
            </form>
    </section>

    <section class="record-list" aria-label="Daftar catatan muat-bongkar">
        @forelse ($deliveries as $delivery)
            <a class="panel delivery-summary" id="delivery-{{ $delivery->id }}" href="{{ route('deliveries.show', $delivery) }}" aria-label="Bukti foto perjalanan {{ $delivery->delivery_date->translatedFormat('d M Y') }}">
                <span class="delivery-summary-copy">
                    <span class="eyebrow">Bukti foto perjalanan</span>
                    <strong>{{ $delivery->delivery_date->translatedFormat('d M Y') }}</strong>
                </span>
                <span class="badge {{ $delivery->statusBadgeClass() }}">{{ $delivery->statusLabel() }}</span>
                <span class="delivery-summary-arrow" aria-hidden="true">→</span>
            </a>
        @empty
            <div class="panel empty-state">
                <span>▤</span>
                <strong>{{ ! empty($filters['q']) || ! empty($filters['status']) || ! empty($filters['date_from']) || ! empty($filters['date_to']) ? 'Tidak ada catatan yang cocok' : 'Belum ada catatan perjalanan' }}</strong>
                <p>{{ $canReview ? 'Perjalanan yang menunggu verifikasi dan riwayatnya akan tampil di sini.' : 'Buat pesanan terlebih dahulu, lalu mulai perjalanan dari menu ini.' }}</p>
                @if (empty($filters['q']) && empty($filters['status']) && empty($filters['date_from']) && empty($filters['date_to']))
                    @can('submit-deliveries')
                    <a class="button button-primary" href="{{ route('deliveries.create') }}">Catat perjalanan pertama</a>
                    @endcan
                @endif
            </div>
        @endforelse
    </section>

    <div class="pagination-wrap">{{ $deliveries->links() }}</div>
@endsection
