@extends('layouts.app')

@section('title', 'Notifikasi')
@section('heading', 'Notifikasi')

@section('content')
    <div class="page-intro page-intro-between">
        <p class="muted">Pemberitahuan pengajuan, perubahan transaksi keuangan, dan keputusan tim.</p>
        @if ($unreadNotificationCount > 0)
            <form method="POST" action="{{ route('notifications.read-all') }}">
                @csrf
                <button class="button button-secondary" type="submit">Tandai semua dibaca</button>
            </form>
        @endif
    </div>

    <details class="panel finance-feature-guide" open>
        <summary class="finance-guide-summary">
            <span>
                <strong>Cara memakai Notifikasi</strong>
                <small>Pilih tipe notifikasi, buka rincian, lalu tandai sudah dibaca.</small>
            </span>
            <span aria-hidden="true">⌄</span>
        </summary>
        <div class="finance-guide-steps">
            <div>
                <span>1</span>
                <p><strong>Pilih filter</strong><small>Semua, belum dibaca, perlu ditinjau, atau keputusan.</small></p>
            </div>
            <div>
                <span>2</span>
                <p><strong>Buka rincian</strong><small>Tombol aksi membawa Anda ke halaman transaksi yang terkait.</small></p>
            </div>
            <div>
                <span>3</span>
                <p><strong>Tandai dibaca</strong><small>Gunakan “Tandai semua dibaca” setelah memeriksa notifikasi.</small></p>
            </div>
        </div>
    </details>

    <section class="panel finance-shortcuts" aria-labelledby="notification-shortcuts-heading">
        <div class="panel-heading">
            <div>
                <h3 id="notification-shortcuts-heading">Shortcut notifikasi</h3>
                <p class="muted">Pilih tipe notifikasi yang perlu diperiksa.</p>
            </div>
        </div>
        <div class="finance-shortcut-grid">
            @foreach ([
                'all' => ['label' => 'Semua', 'hint' => 'Seluruh notifikasi', 'icon' => 'ALL'],
                'unread' => ['label' => 'Belum dibaca', 'hint' => 'Belum dibuka', 'icon' => '•'],
                'review' => ['label' => 'Perlu ditinjau', 'hint' => 'Menunggu tindakan', 'icon' => '◷'],
                'decision' => ['label' => 'Keputusan', 'hint' => 'Disetujui atau ditolak', 'icon' => '✓'],
            ] as $value => $item)
                <a class="finance-shortcut {{ $filter === $value ? 'active' : '' }}" href="{{ route('notifications.index', ['filter' => $value === 'all' ? null : $value]) }}">
                    <span aria-hidden="true">{{ $item['icon'] }}</span>
                    <span><strong>{{ $item['label'] }}</strong><small>{{ $item['hint'] }}</small></span>
                    <span class="finance-shortcut-count">{{ number_format($notificationCounts[$value], 0, ',', '.') }}</span>
                </a>
            @endforeach
        </div>
    </section>

    <section class="notification-list" aria-label="Daftar notifikasi">
        @forelse ($notifications as $notification)
            @php
                $actionLabel = match ($notification->data['subject'] ?? null) {
                    'expense' => 'Buka pengeluaran',
                    'fund_request' => 'Buka permintaan dana',
                    'work_log' => 'Buka aktivitas alat',
                    'delivery' => 'Buka perjalanan',
                    'audit_activity' => 'Lihat riwayat Keuangan',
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
