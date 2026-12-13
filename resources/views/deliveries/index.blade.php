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
                        <option value="in_progress" @selected(($filters['status'] ?? '') === 'in_progress')>Dalam perjalanan</option>
                        <option value="pending" @selected(($filters['status'] ?? '') === 'pending')>Menunggu penyelesaian lama</option>
                        <option value="awaiting_review" @selected(($filters['status'] ?? '') === 'awaiting_review')>Menunggu verifikasi Keuangan</option>
                        <option value="approved" @selected(($filters['status'] ?? '') === 'approved')>Pendapatan disetujui</option>
                        <option value="rejected" @selected(($filters['status'] ?? '') === 'rejected')>Perlu diperbaiki</option>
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
                <strong>{{ ! empty($filters['q']) || ! empty($filters['status']) ? 'Tidak ada catatan yang cocok' : 'Belum ada catatan perjalanan' }}</strong>
                <p>{{ $canReview ? 'Perjalanan yang menunggu verifikasi dan riwayatnya akan tampil di sini.' : 'Buat pesanan terlebih dahulu, lalu mulai perjalanan dari menu ini.' }}</p>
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
