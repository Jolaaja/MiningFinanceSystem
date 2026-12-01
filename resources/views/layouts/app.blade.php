<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Dashboard') - {{ config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
    <a class="skip-link" href="#main-content">Lewati ke konten utama</a>
    <div class="app-shell">
        <aside class="sidebar">
            <a class="brand" href="{{ route('dashboard') }}">
                <span class="brand-mark">MF</span>
                <span><strong>Mining Finance</strong><small>Operations &amp; finance</small></span>
            </a>
            <div class="sidebar-label">MENU UTAMA</div>
            <nav class="main-nav" aria-label="Navigasi utama">
                <a class="{{ request()->routeIs('dashboard') ? 'active' : '' }}" aria-current="{{ request()->routeIs('dashboard') ? 'page' : 'false' }}" href="{{ route('dashboard') }}"><span aria-hidden="true">▦</span> Ringkasan</a>
                <a class="{{ request()->routeIs('expenses.*') ? 'active' : '' }}" aria-current="{{ request()->routeIs('expenses.*') ? 'page' : 'false' }}" href="{{ route('expenses.index') }}"><span aria-hidden="true">↗</span> Pengeluaran</a>
                <a class="{{ request()->routeIs('work-logs.*') ? 'active' : '' }}" aria-current="{{ request()->routeIs('work-logs.*') ? 'page' : 'false' }}" href="{{ route('work-logs.index') }}"><span aria-hidden="true">◷</span> Aktivitas alat</a>
                <a class="notification-link {{ request()->routeIs('notifications.*') ? 'active' : '' }}" aria-current="{{ request()->routeIs('notifications.*') ? 'page' : 'false' }}" aria-label="Notifikasi, {{ $unreadNotificationCount }} belum dibaca" href="{{ route('notifications.index') }}">
                    <span><span aria-hidden="true">◉</span> Notifikasi</span>
                    <span class="notification-count" data-unread-notification-count data-count-url="{{ route('notifications.unread-count', [], false) }}" aria-live="polite" @if ($unreadNotificationCount === 0) hidden @endif>{{ $unreadNotificationCount > 99 ? '99+' : $unreadNotificationCount }}</span>
                </a>
                @can('review-finance')
                    <a class="{{ request()->routeIs('reports.*') ? 'active' : '' }}" aria-current="{{ request()->routeIs('reports.*') ? 'page' : 'false' }}" href="{{ route('reports.index') }}"><span aria-hidden="true">▤</span> Laporan</a>
                    <a class="{{ request()->routeIs('equipment.*') ? 'active' : '' }}" aria-current="{{ request()->routeIs('equipment.*') ? 'page' : 'false' }}" href="{{ route('equipment.index') }}"><span aria-hidden="true">⚙</span> Data unit</a>
                @endcan
                @can('manage-users')
                    <a class="{{ request()->routeIs('users.*') ? 'active' : '' }}" aria-current="{{ request()->routeIs('users.*') ? 'page' : 'false' }}" href="{{ route('users.index') }}"><span aria-hidden="true">♙</span> Pengguna</a>
                @endcan
            </nav>
            <div class="sidebar-bottom">
                <div class="user-card">
                    <div class="avatar">{{ strtoupper(substr(auth()->user()->name, 0, 1)) }}</div>
                    <div class="user-meta"><strong>{{ auth()->user()->name }}</strong><small>{{ ['admin' => 'Administrator', 'finance' => 'Keuangan', 'operator' => 'Operator'][auth()->user()->role] ?? 'Pengguna' }}</small></div>
                </div>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button class="logout-button" type="submit">Keluar dari akun</button>
                </form>
            </div>
        </aside>

        <main class="main-content" id="main-content">
            <header class="topbar">
                <div>
                    <span class="eyebrow">SISTEM OPERASIONAL TAMBANG</span>
                    <h1>@yield('heading', 'Ringkasan')</h1>
                </div>
                <div class="topbar-date">{{ now()->translatedFormat('l, d F Y') }}</div>
            </header>

            @if (session('success'))
                <div class="alert alert-success" role="status">{{ session('success') }}</div>
            @endif
            @if ($errors->any())
                <div class="alert alert-error" role="alert">
                    <strong>Data belum dapat disimpan.</strong>
                    <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                </div>
            @endif

            @yield('content')
        </main>
    </div>
</body>
</html>
