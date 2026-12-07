@extends('layouts.app')

@section('title', 'Notifikasi')
@section('heading', 'Notifikasi')

@section('content')
    <div class="page-intro page-intro-between">
        <p class="muted">Pemberitahuan pengajuan baru dan keputusan tim keuangan.</p>
        @if ($unreadNotificationCount > 0)
            <form method="POST" action="{{ route('notifications.read-all') }}">
                @csrf
                <button class="button button-secondary" type="submit">Tandai semua dibaca</button>
            </form>
        @endif
    </div>

    <section class="notification-list" aria-label="Daftar notifikasi">
        @forelse ($notifications as $notification)
            @php
                $actionLabel = match ($notification->data['subject'] ?? null) {
                    'expense' => 'Buka pengeluaran',
                    'fund_request' => 'Buka permintaan dana',
                    'work_log' => 'Buka aktivitas alat',
                    'delivery' => 'Buka perjalanan',
                    default => 'Lihat rincian',
                };
            @endphp
            <article class="panel notification-card {{ $notification->read_at === null ? 'is-unread' : '' }}">
                <div class="notification-content">
                    <div class="notification-heading">
                        <h2>{{ $notification->data['title'] ?? 'Pemberitahuan' }}</h2>
                        @if ($notification->read_at === null)
                            <span class="badge badge-pending">Belum dibaca</span>
                        @endif
                    </div>
                    <p>{{ $notification->data['message'] ?? '' }}</p>
                    <time datetime="{{ $notification->created_at->toIso8601String() }}">
                        {{ $notification->created_at->translatedFormat('d M Y, H:i') }}
                    </time>
                </div>
                <form method="POST" action="{{ route('notifications.open', $notification->id) }}">
                    @csrf
                    <button class="button button-secondary button-small" type="submit">{{ $actionLabel }}</button>
                </form>
            </article>
        @empty
            <div class="panel empty-state">
                <span>◉</span>
                <strong>Belum ada notifikasi</strong>
                <p>Pemberitahuan pengajuan dan tinjauan akan muncul di sini.</p>
            </div>
        @endforelse
    </section>

    <div class="pagination-wrap">{{ $notifications->links() }}</div>
@endsection
