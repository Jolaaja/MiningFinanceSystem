<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#233e3a">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="NKM Finance">
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}?v={{ filemtime(public_path('manifest.webmanifest')) }}">
    <link rel="apple-touch-icon" href="{{ asset('images/nkm-pwa-icon-192.png') }}?v={{ filemtime(public_path('images/nkm-pwa-icon-192.png')) }}">
    <link rel="icon" type="image/svg+xml" href="{{ asset('images/nkm-mark.svg') }}?v={{ filemtime(public_path('images/nkm-mark.svg')) }}">
    <title>@yield('title', 'Dashboard') - {{ config('app.name') }}</title>
    <x-theme-init />
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
    <x-app-splash />
    <a class="skip-link" href="#main-content">Lewati ke konten utama</a>
    <div class="app-shell {{ auth()->user()->role === 'operator' ? 'operator-shell' : '' }}">
        <aside class="sidebar">
            <a class="brand" href="{{ route('dashboard') }}">
                <img class="brand-mark" src="{{ asset('images/nkm-mark.svg') }}?v={{ filemtime(public_path('images/nkm-mark.svg')) }}" alt="" aria-hidden="true" width="42" height="42">
                <span><strong>NKM Finance</strong><small>CV Nadia Karya Mandiri</small></span>
            </a>
            <div class="sidebar-label">NAVIGASI</div>
            <nav class="main-nav {{ auth()->user()->role === 'finance' ? 'finance-nav' : '' }} {{ auth()->user()->role === 'operator' ? 'operational-nav' : '' }}" id="primary-navigation" aria-label="Navigasi utama">
                @if (auth()->user()->role === 'finance')
                    <div class="nav-section-label">MENU UTAMA</div>
                    <a class="finance-nav-item {{ request()->routeIs('dashboard') ? 'active' : '' }}" aria-current="{{ request()->routeIs('dashboard') ? 'page' : 'false' }}" href="{{ route('dashboard') }}">
                        <span class="finance-nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="3.5" y="3.5" width="7" height="7" rx="1.5"/><rect x="13.5" y="3.5" width="7" height="7" rx="1.5"/><rect x="3.5" y="13.5" width="7" height="7" rx="1.5"/><rect x="13.5" y="13.5" width="7" height="7" rx="1.5"/></svg></span>
                        <span class="finance-nav-copy"><strong>Dashboard Finance</strong><small>Ringkasan kondisi keuangan</small></span>
                        <span class="finance-nav-arrow" aria-hidden="true">›</span>
                    </a>
                    <a class="finance-nav-item {{ request()->routeIs('customer-invoices.*') ? 'active' : '' }}" aria-current="{{ request()->routeIs('customer-invoices.*') ? 'page' : 'false' }}" href="{{ route('customer-invoices.index') }}">
                        <span class="finance-nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M12 3v18M17 7.5c0-1.4-2.2-2.5-5-2.5S7 6.1 7 7.5 9.2 10 12 10s5 1.1 5 2.5S14.8 15 12 15s-5 1.1-5 2.5S9.2 20 12 20s5-1.1 5-2.5"/></svg></span>
                        <span class="finance-nav-copy"><strong>Invoice Customer</strong><small>Tagihan dan pembayaran pelanggan</small></span>
                        <span class="finance-nav-arrow" aria-hidden="true">›</span>
                    </a>
                    <a class="finance-nav-item {{ request()->routeIs('customer-payments.*') ? 'active' : '' }}" aria-current="{{ request()->routeIs('customer-payments.*') ? 'page' : 'false' }}" href="{{ route('customer-payments.index') }}">
                        <span class="finance-nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="3" y="6" width="18" height="13" rx="2"/><path d="M7 10h10M7 14h5"/><path d="M16 3v6"/></svg></span>
                        <span class="finance-nav-copy"><strong>Pembayaran</strong><small>Catat dan lihat pembayaran pelanggan</small></span>
                        <span class="finance-nav-arrow" aria-hidden="true">›</span>
                    </a>
                    <a class="finance-nav-item {{ request()->routeIs('other-incomes.*') ? 'active' : '' }}" aria-current="{{ request()->routeIs('other-incomes.*') ? 'page' : 'false' }}" href="{{ route('other-incomes.index') }}">
                        <span class="finance-nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M12 3v18M17 7.5c0-1.4-2.2-2.5-5-2.5S7 6.1 7 7.5 9.2 10 12 10s5 1.1 5 2.5S14.8 15 12 15s-5 1.1-5 2.5S9.2 20 12 20s5-1.1 5-2.5"/></svg></span>
                        <span class="finance-nav-copy"><strong>Pemasukan lainnya</strong><small>Catat dan tinjau penerimaan lain</small></span>
                        <span class="finance-nav-arrow" aria-hidden="true">›</span>
                    </a>
                    <a class="finance-nav-item {{ request()->routeIs('vehicle-revenue.*') && request('section') !== 'income' ? 'active' : '' }}" aria-current="{{ request()->routeIs('vehicle-revenue.*') && request('section') !== 'income' ? 'page' : 'false' }}" href="{{ route('vehicle-revenue.index') }}">
                        <span class="finance-nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 5h16v14H4z"/><path d="M8 9h8M8 13h5"/><path d="M7 3v4m10-4v4"/></svg></span>
                        <span class="finance-nav-copy"><strong>Riwayat Pesanan Unit</strong><small>Catatan DT/CD, tarif dan pemasukan harian</small></span>
                        <span class="finance-nav-arrow" aria-hidden="true">›</span>
                    </a>
                    <a class="finance-nav-item {{ request()->routeIs('vehicle-revenue.*') && request('section') === 'income' ? 'active' : '' }}" aria-current="{{ request()->routeIs('vehicle-revenue.*') && request('section') === 'income' ? 'page' : 'false' }}" href="{{ route('vehicle-revenue.index', ['section' => 'income']) }}#pemasukan-harian">
                        <span class="finance-nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M12 3v18M17 7.5c0-1.4-2.2-2.5-5-2.5S7 6.1 7 7.5 9.2 10 12 10s5 1.1 5 2.5S14.8 15 12 15s-5 1.1-5 2.5S9.2 20 12 20s5-1.1 5-2.5"/></svg></span>
                        <span class="finance-nav-copy"><strong>Pemasukan Harian DT/CD</strong><small>Rekap unit dan pengaturan tarif</small></span>
                        <span class="finance-nav-arrow" aria-hidden="true">›</span>
                    </a>
                    <a class="finance-nav-item {{ request()->routeIs('delivery-orders.*') ? 'active' : '' }}" aria-current="{{ request()->routeIs('delivery-orders.*') ? 'page' : 'false' }}" href="{{ route('delivery-orders.index') }}">
                        <span class="finance-nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M5 5h14v14H5z"/><path d="M8 9h8M8 13h5"/></svg></span>
                        <span class="finance-nav-copy"><strong>Piutang Customer</strong><small>Tagihan belum lunas</small></span>
                        <span class="finance-nav-arrow" aria-hidden="true">›</span>
                    </a>
                    <a class="finance-nav-item {{ request()->routeIs('expenses.index') || request()->routeIs('expenses.show') ? 'active' : '' }}" aria-current="{{ request()->routeIs('expenses.index') || request()->routeIs('expenses.show') ? 'page' : 'false' }}" href="{{ route('expenses.index') }}">
                        <span class="finance-nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 7.5h16v12H4z"/><path d="M4 10.5h16M8 15h3"/></svg></span>
                        <span class="finance-nav-copy"><strong>Daftar Pengeluaran</strong><small>Pengajuan, persetujuan, dan pembayaran</small></span>
                        <span class="finance-nav-arrow" aria-hidden="true">›</span>
                    </a>
                    <a class="finance-nav-item {{ request()->routeIs('expenses.create') ? 'active' : '' }}" aria-current="{{ request()->routeIs('expenses.create') ? 'page' : 'false' }}" href="{{ route('expenses.create') }}">
                        <span class="finance-nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M12 5v14M5 12h14"/></svg></span>
                        <span class="finance-nav-copy"><strong>Ajukan Pengeluaran</strong><small>Kirim pengajuan baru</small></span>
                        <span class="finance-nav-arrow" aria-hidden="true">›</span>
                    </a>
                    <a class="finance-nav-item {{ request()->routeIs('expenses.history') ? 'active' : '' }}" aria-current="{{ request()->routeIs('expenses.history') ? 'page' : 'false' }}" href="{{ route('expenses.history') }}">
                        <span class="finance-nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="8.5"/><path d="M12 7v5l3 2"/></svg></span>
                        <span class="finance-nav-copy"><strong>Riwayat Pengeluaran</strong><small>Semua transaksi diproses</small></span>
                        <span class="finance-nav-arrow" aria-hidden="true">›</span>
                    </a>
                    <a class="finance-nav-item {{ request()->routeIs('fund-requests.*') && request('lpj_month') === null ? 'active' : '' }}" aria-current="{{ request()->routeIs('fund-requests.*') && request('lpj_month') === null ? 'page' : 'false' }}" href="{{ route('fund-requests.index') }}">
                        <span class="finance-nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 7h16v12H4z"/><path d="M8 7V5.5A1.5 1.5 0 0 1 9.5 4h5A1.5 1.5 0 0 1 16 5.5V7"/><path d="M8 12h8m-8 3h5"/></svg></span>
                        <span class="finance-nav-copy"><strong>Pengajuan Dana</strong><small>Permintaan dan approval dana</small></span>
                        <span class="finance-nav-arrow" aria-hidden="true">›</span>
                    </a>
                    <a class="finance-nav-item {{ request()->routeIs('lpjs.index') && request('status') !== 'approved' ? 'active' : '' }}" aria-current="{{ request()->routeIs('lpjs.index') && request('status') !== 'approved' ? 'page' : 'false' }}" href="{{ route('lpjs.index') }}">
                        <span class="finance-nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M6 3.5h12v17l-3-1.8-3 1.8-3-1.8-3 1.8z"/><path d="M9 8h6m-6 4h6m-6 4h3"/></svg></span>
                        <span class="finance-nav-copy"><strong>Daftar LPJ</strong><small>Semua laporan pertanggungjawaban</small></span>
                        <span class="finance-nav-arrow" aria-hidden="true">›</span>
                    </a>
                    <a class="finance-nav-item {{ request()->routeIs('lpjs.create') ? 'active' : '' }}" aria-current="{{ request()->routeIs('lpjs.create') ? 'page' : 'false' }}" href="{{ route('lpjs.create') }}">
                        <span class="finance-nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M12 5v14M5 12h14"/></svg></span>
                        <span class="finance-nav-copy"><strong>Buat LPJ</strong><small>Laporan harian atau bulanan</small></span>
                        <span class="finance-nav-arrow" aria-hidden="true">›</span>
                    </a>
                    <a class="finance-nav-item {{ request()->routeIs('lpjs.index') && request('status') === 'approved' ? 'active' : '' }}" aria-current="{{ request()->routeIs('lpjs.index') && request('status') === 'approved' ? 'page' : 'false' }}" href="{{ route('lpjs.index', ['status' => 'approved']) }}">
                        <span class="finance-nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="8.5"/><path d="M12 7v5l3 2"/></svg></span>
                        <span class="finance-nav-copy"><strong>Riwayat LPJ</strong><small>Laporan yang sudah diproses</small></span>
                        <span class="finance-nav-arrow" aria-hidden="true">›</span>
                    </a>
                    <a class="finance-nav-item {{ request()->routeIs('reports.ledger') ? 'active' : '' }}" aria-current="{{ request()->routeIs('reports.ledger') ? 'page' : 'false' }}" href="{{ route('reports.ledger') }}">
                        <span class="finance-nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 5h16v14H4z"/><path d="M8 9h8M8 13h5"/></svg></span>
                        <span class="finance-nav-copy"><strong>Buku Kas</strong><small>Mutasi rekening dan kas tunai</small></span>
                        <span class="finance-nav-arrow" aria-hidden="true">›</span>
                    </a>
                    <a class="finance-nav-item {{ request()->routeIs('finance-master.*') || request()->routeIs('employees.*') || request()->routeIs('expense-categories.*') || request()->routeIs('budgets.*') ? 'active' : '' }}" aria-current="{{ request()->routeIs('finance-master.*') || request()->routeIs('employees.*') || request()->routeIs('expense-categories.*') || request()->routeIs('budgets.*') ? 'page' : 'false' }}" href="{{ route('finance-master.index') }}">
                        <span class="finance-nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="9" cy="8" r="3.5"/><path d="M3 20v-1a6 6 0 0 1 12 0v1z"/><path d="M17 8h4m-2-2v4"/></svg></span>
                        <span class="finance-nav-copy"><strong>Data Master</strong><small>Pesanan, karyawan, kategori dan anggaran</small></span>
                        <span class="finance-nav-arrow" aria-hidden="true">›</span>
                    </a>
                    <a class="finance-nav-item {{ request()->routeIs('reports.*') && request('section') !== 'ledger' ? 'active' : '' }}" aria-current="{{ request()->routeIs('reports.*') && request('section') !== 'ledger' ? 'page' : 'false' }}" href="{{ route('reports.index', ['section' => 'report']) }}">
                        <span class="finance-nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 19.5h16M6.5 16V10m5.5 6V5m5.5 11v-4"/></svg></span>
                        <span class="finance-nav-copy"><strong>Laporan Keuangan</strong><small>Rekap dan analisis keuangan</small></span>
                        <span class="finance-nav-arrow" aria-hidden="true">›</span>
                    </a>
                    <a class="finance-nav-item {{ request()->routeIs('users.*') ? 'active' : '' }}" aria-current="{{ request()->routeIs('users.*') ? 'page' : 'false' }}" href="{{ route('users.index') }}">
                        <span class="finance-nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .34 1.88l.06.06-2.1 2.1-.06-.06A1.7 1.7 0 0 0 15.75 18.64a1.7 1.7 0 0 0-1.03 1.55V20.3h-3v-.11a1.7 1.7 0 0 0-1.03-1.55 1.7 1.7 0 0 0-1.88.34l-.06.06-2.1-2.1.06-.06A1.7 1.7 0 0 0 7.05 15a1.7 1.7 0 0 0-1.55-1.03H5.4v-3h.11A1.7 1.7 0 0 0 7.05 9.94a1.7 1.7 0 0 0-.34-1.88l-.06-.06 2.1-2.1.06.06A1.7 1.7 0 0 0 10.69 6.3a1.7 1.7 0 0 0 1.03-1.55V4.64h3v.11a1.7 1.7 0 0 0 1.03 1.55 1.7 1.7 0 0 0 1.88-.34l.06-.06 2.1 2.1-.06.06A1.7 1.7 0 0 0 18.95 9.94a1.7 1.7 0 0 0 1.55 1.03h.11v3h-.11A1.7 1.7 0 0 0 19.4 15z"/></svg></span>
                        <span class="finance-nav-copy"><strong>Pengaturan</strong><small>Pengguna dan akses akun</small></span>
                        <span class="finance-nav-arrow" aria-hidden="true">›</span>
                    </a>
                @elseif (auth()->user()->role === 'operator')
                    <a class="operational-start-link {{ request()->routeIs('dashboard') ? 'active' : '' }}" aria-current="{{ request()->routeIs('dashboard') ? 'page' : 'false' }}" href="{{ route('dashboard') }}">
                        <span class="operational-menu-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="3.5" y="3.5" width="7" height="7" rx="1.5"/><rect x="13.5" y="3.5" width="7" height="7" rx="1.5"/><rect x="3.5" y="13.5" width="7" height="7" rx="1.5"/><rect x="13.5" y="13.5" width="7" height="7" rx="1.5"/></svg></span>
                        <span class="finance-nav-copy"><strong>Dashboard</strong><small>Ringkasan catatan kendaraan</small></span>
                        <span class="finance-nav-arrow" aria-hidden="true">&rsaquo;</span>
                    </a>
                    <a class="operational-start-link {{ request()->routeIs('vehicle-visits.dump-truck.*') ? 'active' : '' }}" aria-current="{{ request()->routeIs('vehicle-visits.dump-truck.*') ? 'page' : 'false' }}" href="{{ route('vehicle-visits.dump-truck.create') }}">
                        <span class="operational-menu-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M3 7h12v10H3zM15 10h4l3 3v4h-7z"/><circle cx="7" cy="18" r="1.5"/><circle cx="18" cy="18" r="1.5"/><path d="M8 10h3m-1.5-1.5v3"/></svg></span>
                        <span class="finance-nav-copy"><strong>Input Kendaraan DT</strong><small>Catat dump truck masuk dan keluar</small></span>
                        <span class="finance-nav-arrow" aria-hidden="true">&rsaquo;</span>
                    </a>
                    <a class="operational-start-link {{ request()->routeIs('vehicle-visits.colt-diesel.*') ? 'active' : '' }}" aria-current="{{ request()->routeIs('vehicle-visits.colt-diesel.*') ? 'page' : 'false' }}" href="{{ route('vehicle-visits.colt-diesel.create') }}">
                        <span class="operational-menu-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M3 7h12v10H3zM15 10h4l3 3v4h-7z"/><circle cx="7" cy="18" r="1.5"/><circle cx="18" cy="18" r="1.5"/><path d="M8 10h3m-1.5-1.5v3"/></svg></span>
                        <span class="finance-nav-copy"><strong>Input Kendaraan CD</strong><small>Catat colt diesel masuk dan keluar</small></span>
                        <span class="finance-nav-arrow" aria-hidden="true">&rsaquo;</span>
                    </a>
                    <a class="operational-start-link {{ request()->routeIs('vehicle-revenue.index') ? 'active' : '' }}" aria-current="{{ request()->routeIs('vehicle-revenue.index') ? 'page' : 'false' }}" href="{{ route('vehicle-revenue.index') }}">
                        <span class="operational-menu-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="8.5"/><path d="M12 7v5l3 2"/></svg></span>
                        <span class="finance-nav-copy"><strong>Riwayat Pesanan Unit</strong><small>Lihat catatan kendaraan Anda</small></span>
                        <span class="finance-nav-arrow" aria-hidden="true">&rsaquo;</span>
                    </a>
                    <a class="operational-start-link {{ request()->routeIs('vehicle-documentation.*') ? 'active' : '' }}" aria-current="{{ request()->routeIs('vehicle-documentation.*') ? 'page' : 'false' }}" href="{{ route('vehicle-documentation.index') }}">
                        <span class="operational-menu-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="8.5" cy="9" r="1.5"/><path d="m21 15-5-5L5 20"/></svg></span>
                        <span class="finance-nav-copy"><strong>Dokumentasi Kendaraan</strong><small>Foto kendaraan masuk dan keluar</small></span>
                        <span class="finance-nav-arrow" aria-hidden="true">&rsaquo;</span>
                    </a>
                @else
                <div class="nav-section-label">UTAMA</div>
                <a class="{{ request()->routeIs('dashboard') ? 'active' : '' }}" aria-current="{{ request()->routeIs('dashboard') ? 'page' : 'false' }}" href="{{ route('dashboard') }}">
                    <span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="3.5" y="3.5" width="7" height="7" rx="1.5"/><rect x="13.5" y="3.5" width="7" height="7" rx="1.5"/><rect x="3.5" y="13.5" width="7" height="7" rx="1.5"/><rect x="13.5" y="13.5" width="7" height="7" rx="1.5"/></svg></span>
                    <span class="nav-label">Ringkasan</span>
                </a>
                <a class="{{ request()->routeIs('user-guide.*') ? 'active' : '' }}" aria-current="{{ request()->routeIs('user-guide.*') ? 'page' : 'false' }}" href="{{ route('user-guide.index') }}">
                    <span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="8.5"/><path d="M9.7 9a2.4 2.4 0 1 1 4.3 1.5c-1.1 1.2-2 1.4-2 3"/><path d="M12 17h.01"/></svg></span>
                    <span class="nav-label">Panduan penggunaan</span>
                </a>

                @can('view-operational-records')
                    <div class="nav-section-label">OPERASIONAL</div>
                    <a class="{{ request()->routeIs('work-logs.*') ? 'active' : '' }}" aria-current="{{ request()->routeIs('work-logs.*') ? 'page' : 'false' }}" href="{{ route('work-logs.index') }}">
                        <span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="8.5"/><path d="M12 7v5l3.3 2"/></svg></span>
                        <span class="nav-label">Aktivitas alat</span>
                    </a>
                    @can('view-delivery-orders')
                        <a class="{{ request()->routeIs('delivery-orders.*') ? 'active' : '' }}" aria-current="{{ request()->routeIs('delivery-orders.*') ? 'page' : 'false' }}" href="{{ route('delivery-orders.index') }}">
                            <span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M3 6h11v11H3zM14 10h4l3 3v4h-7z"/><circle cx="7.5" cy="18" r="1.5"/><circle cx="17.5" cy="18" r="1.5"/></svg></span>
                            <span class="nav-label">Pesanan pelanggan</span>
                        </a>
                    @endcan
                    @can('manage-field-assets')
                        <a class="{{ request()->routeIs('vehicles.*') ? 'active' : '' }}" aria-current="{{ request()->routeIs('vehicles.*') ? 'page' : 'false' }}" href="{{ route('vehicles.index') }}">
                            <span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M3 7h12v10H3zM15 10h4l3 3v4h-7z"/><circle cx="7" cy="18" r="1.5"/><circle cx="18" cy="18" r="1.5"/></svg></span>
                            <span class="nav-label">Kendaraan</span>
                        </a>
                        <a class="{{ request()->routeIs('equipment.*') ? 'active' : '' }}" aria-current="{{ request()->routeIs('equipment.*') ? 'page' : 'false' }}" href="{{ route('equipment.index') }}">
                            <span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M8 4h8l1 3 3 2v8h-3l-1 3H8l-1-3H4V9l3-2z"/><circle cx="12" cy="12" r="2.5"/><path d="M12 2v2m0 16v2M3 12h2m14 0h2"/></svg></span>
                            <span class="nav-label">Data unit</span>
                        </a>
                    @endcan
                    <a class="{{ request()->routeIs('deliveries.*') ? 'active' : '' }}" aria-current="{{ request()->routeIs('deliveries.*') ? 'page' : 'false' }}" href="{{ route('deliveries.index') }}">
                        <span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 5h16v14H4z"/><path d="M8 9h8M8 13h8M8 17h4"/></svg></span>
                        <span class="nav-label">Muat &amp; bongkar</span>
                    </a>
                @endcan

                <div class="nav-section-label">BIAYA DAN DANA</div>
                <a class="{{ request()->routeIs('expenses.*') ? 'active' : '' }}" aria-current="{{ request()->routeIs('expenses.*') ? 'page' : 'false' }}" href="{{ route('expenses.index') }}">
                    <span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 7.5h16v12H4z"/><path d="M4 10.5h16M8 15h3"/><path d="M7 7.5V5.8a1.8 1.8 0 0 1 1.8-1.8H18"/></svg></span>
                    <span class="nav-label">Daftar Pengeluaran</span>
                </a>
                <a class="{{ request()->routeIs('expenses.create') ? 'active' : '' }}" aria-current="{{ request()->routeIs('expenses.create') ? 'page' : 'false' }}" href="{{ route('expenses.create') }}">
                    <span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M12 5v14M5 12h14"/></svg></span>
                    <span class="nav-label">Ajukan Pengeluaran</span>
                </a>
                <a class="{{ request()->routeIs('expenses.history') ? 'active' : '' }}" aria-current="{{ request()->routeIs('expenses.history') ? 'page' : 'false' }}" href="{{ route('expenses.history') }}">
                    <span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="8.5"/><path d="M12 7v5l3 2"/></svg></span>
                    <span class="nav-label">Riwayat Pengeluaran</span>
                </a>
                @can('view-other-incomes')
                    <a class="{{ request()->routeIs('other-incomes.*') ? 'active' : '' }}" aria-current="{{ request()->routeIs('other-incomes.*') ? 'page' : 'false' }}" href="{{ route('other-incomes.index') }}">
                        <span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M12 3v18M17 7.5c0-1.4-2.2-2.5-5-2.5S7 6.1 7 7.5 9.2 10 12 10s5 1.1 5 2.5S14.8 15 12 15s-5 1.1-5 2.5S9.2 20 12 20s5-1.1 5-2.5"/></svg></span>
                        <span class="nav-label">Pemasukan lainnya</span>
                    </a>
                @endcan
                @can('manage-customer-invoices')
                    <a class="{{ request()->routeIs('customer-invoices.*') ? 'active' : '' }}" aria-current="{{ request()->routeIs('customer-invoices.*') ? 'page' : 'false' }}" href="{{ route('customer-invoices.index') }}">
                        <span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M6 3.5h12v17l-3-1.8-3 1.8-3-1.8-3 1.8z"/><path d="M9 8h6m-6 4h6m-6 4h3"/></svg></span>
                        <span class="nav-label">Invoice customer</span>
                    </a>
                @endcan
                @can('view-fund-requests')
                    <a class="{{ request()->routeIs('fund-requests.*') ? 'active' : '' }}" aria-current="{{ request()->routeIs('fund-requests.*') ? 'page' : 'false' }}" href="{{ route('fund-requests.index') }}">
                        <span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 7h16v12H4z"/><path d="M8 7V5.5A1.5 1.5 0 0 1 9.5 4h5A1.5 1.5 0 0 1 16 5.5V7"/><path d="M8 12h8m-8 3h5"/></svg></span>
                        <span class="nav-label">Dana operasional &amp; LPJ</span>
                    </a>
                    @can('view-lpj')
                        <a class="{{ request()->routeIs('lpjs.*') ? 'active' : '' }}" aria-current="{{ request()->routeIs('lpjs.*') ? 'page' : 'false' }}" href="{{ route('lpjs.index') }}">
                            <span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M6 3.5h12v17l-3-1.8-3 1.8-3-1.8-3 1.8z"/></svg></span>
                            <span class="nav-label">Daftar LPJ</span>
                        </a>
                    @endcan
                @endcan
                @can('request-operational-funds')
                    <a class="{{ request()->routeIs('payout-account.*') ? 'active' : '' }}" aria-current="{{ request()->routeIs('payout-account.*') ? 'page' : 'false' }}" href="{{ route('payout-account.edit') }}">
                        <span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 10h18m-14 5h4"/></svg></span>
                        <span class="nav-label">Rekening pencairan</span>
                    </a>
                @endcan
                @can('review-finance')
                    <a class="{{ request()->routeIs('budgets.*') ? 'active' : '' }}" aria-current="{{ request()->routeIs('budgets.*') ? 'page' : 'false' }}" href="{{ route('budgets.index') }}">
                        <span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="8.5"/><path d="M12 7v10M15 9.5c0-1.1-1.2-2-3-2s-3 .8-3 2 1.2 1.7 3 2 3 1 3 2.2-1.2 2.3-3 2.3-3-1-3-2.2"/></svg></span>
                        <span class="nav-label">Anggaran</span>
                    </a>
                @endcan
                @can('manage-payroll')
                    <a class="{{ request()->routeIs('payrolls.*') ? 'active' : '' }}" aria-current="{{ request()->routeIs('payrolls.*') ? 'page' : 'false' }}" href="{{ route('payrolls.index') }}">
                        <span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="3.5" y="5" width="17" height="14" rx="2"/><path d="M7.5 9h9m-9 4h5m5 3h.01"/></svg></span>
                        <span class="nav-label">Penggajian</span>
                    </a>
                    <a class="{{ request()->routeIs('employees.*') ? 'active' : '' }}" aria-current="{{ request()->routeIs('employees.*') ? 'page' : 'false' }}" href="{{ route('employees.index') }}">
                        <span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="9" cy="8" r="3.5"/><path d="M3 20v-1a6 6 0 0 1 12 0v1z"/><path d="M17 8h4m-2-2v4"/></svg></span>
                        <span class="nav-label">Data karyawan</span>
                    </a>
                @endcan
                @can('view-payroll-summary')
                    <a class="{{ request()->routeIs('payrolls.summary') ? 'active' : '' }}" aria-current="{{ request()->routeIs('payrolls.summary') ? 'page' : 'false' }}" href="{{ route('payrolls.summary') }}">
                        <span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 19.5h16M6.5 16V10m5.5 6V5m5.5 11v-4"/></svg></span>
                        <span class="nav-label">Ringkasan gaji</span>
                    </a>
                @endcan
                @can('view-business-reports')
                    <a class="{{ request()->routeIs('reports.*') ? 'active' : '' }}" aria-current="{{ request()->routeIs('reports.*') ? 'page' : 'false' }}" href="{{ route('reports.index') }}">
                        <span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 19.5h16M6.5 16V10m5.5 6V5m5.5 11v-4"/></svg></span>
                        <span class="nav-label">Laporan usaha</span>
                    </a>
                @endcan

                @canany(['review-finance', 'manage-users'])
                    <div class="nav-section-label">PENGELOLAAN</div>
                    @can('review-finance')
                        <a class="{{ request()->routeIs('audit-logs.*') ? 'active' : '' }}" aria-current="{{ request()->routeIs('audit-logs.*') ? 'page' : 'false' }}" href="{{ route('audit-logs.index') }}">
                            <span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M5 4.5h14v15H5z"/><path d="M8 8h8M8 12h8M8 16h5"/></svg></span>
                            <span class="nav-label">Riwayat aktivitas</span>
                        </a>
                    @endcan
                    @can('review-finance')
                            <a class="{{ request()->routeIs('expense-categories.*') ? 'active' : '' }}" aria-current="{{ request()->routeIs('expense-categories.*') ? 'page' : 'false' }}" href="{{ route('expense-categories.index') }}">
                                <span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 5h16v14H4z"/><path d="M8 9h8M8 13h5"/></svg></span>
                                <span class="nav-label">Kategori biaya</span>
                            </a>
                    @endcan
                    @can('manage-users')
                            <a class="{{ request()->routeIs('users.*') ? 'active' : '' }}" aria-current="{{ request()->routeIs('users.*') ? 'page' : 'false' }}" href="{{ route('users.index') }}">
                                <span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="9" cy="8" r="3.5"/><path d="M3 20v-1a6 6 0 0 1 12 0v1z"/><path d="M17 5a3.5 3.5 0 0 1 0 6.8M18 14a5 5 0 0 1 3 4.5V20"/></svg></span>
                                <span class="nav-label">Pengguna</span>
                            </a>
                    @endcan
                @endcanany
                @endif
            </nav>
            <div class="sidebar-bottom">
                <div class="user-card">
                    <div class="avatar">{{ strtoupper(substr(auth()->user()->name, 0, 1)) }}</div>
                    <div class="user-meta"><strong>{{ auth()->user()->name }}</strong><small>{{ ['finance' => 'Keuangan', 'owner' => 'Direktur', 'operator' => 'Manager Lapangan'][auth()->user()->role] ?? 'Pengguna' }}</small></div>
                </div>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button class="logout-button" type="submit" aria-label="Keluar dari akun" title="Keluar dari akun">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5"/><path d="M21 12H9"/></svg>
                        <span>Keluar dari akun</span>
                    </button>
                </form>
            </div>
        </aside>

        <main class="main-content" id="main-content">
            <header class="topbar">
                <div class="topbar-heading">
                    <div class="topbar-heading-row">
                        <span class="eyebrow">SISTEM OPERASIONAL TAMBANG</span>
                        <div class="topbar-actions">
                            <a class="topbar-notification {{ request()->routeIs('notifications.*') ? 'active' : '' }}" aria-current="{{ request()->routeIs('notifications.*') ? 'page' : 'false' }}" aria-label="Notifikasi, {{ $unreadNotificationCount }} belum dibaca" title="Notifikasi" href="{{ route('notifications.index') }}">
                                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 9a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9"/><path d="M10 21h4"/></svg>
                                <span class="notification-count" data-unread-notification-count data-count-url="{{ route('notifications.unread-count', [], false) }}" aria-live="polite" @if ($unreadNotificationCount === 0) hidden @endif>{{ $unreadNotificationCount > 99 ? '99+' : $unreadNotificationCount }}</span>
                            </a>
                            @if (request()->routeIs('dashboard'))
                                @can('review-finance')
                                    <button class="button button-quiet button-small" type="button" data-notification-sound-toggle aria-pressed="true" aria-label="Matikan suara notifikasi" title="Notif ON">
                                        Notif ON
                                    </button>
                                @endcan
                                <x-theme-toggle />
                            @endif
                            <div class="topbar-date">{{ now()->translatedFormat('l, d F Y') }}</div>
                        </div>
                    </div>
                    <h1>@yield('heading', 'Ringkasan')</h1>
                </div>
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

    <dialog class="evidence-preview-dialog" data-evidence-dialog aria-label="Pratinjau foto">
        <div class="evidence-preview-content">
            <button class="button button-secondary button-small" type="button" data-evidence-close>Tutup</button>
            <img data-evidence-image alt="">
            <p data-evidence-caption></p>
            <p class="field-error" data-evidence-error role="alert" hidden>Foto tidak dapat dimuat. Periksa akses atau coba lagi.</p>
        </div>
    </dialog>

    <nav class="mobile-tabbar" aria-label="Navigasi cepat">
        @if (auth()->user()->role === 'operator')
            <a class="mobile-tabbar-item {{ request()->routeIs('dashboard') ? 'active' : '' }}" aria-current="{{ request()->routeIs('dashboard') ? 'page' : 'false' }}" href="{{ route('dashboard') }}">
                <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3.5" y="3.5" width="7" height="7" rx="1.5"/><rect x="13.5" y="3.5" width="7" height="7" rx="1.5"/><rect x="3.5" y="13.5" width="7" height="7" rx="1.5"/><rect x="13.5" y="13.5" width="7" height="7" rx="1.5"/></svg>
                <span>Dashboard</span>
            </a>
            <a class="mobile-tabbar-item {{ request()->routeIs('vehicle-visits.dump-truck.*') ? 'active' : '' }}" aria-current="{{ request()->routeIs('vehicle-visits.dump-truck.*') ? 'page' : 'false' }}" href="{{ route('vehicle-visits.dump-truck.create') }}">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 7h12v10H3zM15 10h4l3 3v4h-7z"/><circle cx="7" cy="18" r="1.5"/><circle cx="18" cy="18" r="1.5"/><path d="M8 10h3m-1.5-1.5v3"/></svg>
                <span>Input DT</span>
            </a>
            <a class="mobile-tabbar-item {{ request()->routeIs('vehicle-visits.colt-diesel.*') ? 'active' : '' }}" aria-current="{{ request()->routeIs('vehicle-visits.colt-diesel.*') ? 'page' : 'false' }}" href="{{ route('vehicle-visits.colt-diesel.create') }}">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 7h12v10H3zM15 10h4l3 3v4h-7z"/><circle cx="7" cy="18" r="1.5"/><circle cx="18" cy="18" r="1.5"/><path d="M8 10h3m-1.5-1.5v3"/></svg>
                <span>Input CD</span>
            </a>
            <a class="mobile-tabbar-item {{ request()->routeIs('vehicle-revenue.index') ? 'active' : '' }}" aria-current="{{ request()->routeIs('vehicle-revenue.index') ? 'page' : 'false' }}" href="{{ route('vehicle-revenue.index') }}">
                <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="8.5"/><path d="M12 7v5l3 2"/></svg>
                <span>Riwayat</span>
            </a>
            <a class="mobile-tabbar-item {{ request()->routeIs('vehicle-documentation.*') ? 'active' : '' }}" aria-current="{{ request()->routeIs('vehicle-documentation.*') ? 'page' : 'false' }}" href="{{ route('vehicle-documentation.index') }}">
                <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="8.5" cy="9" r="1.5"/><path d="m21 15-5-5L5 20"/></svg>
                <span>Dokumentasi</span>
            </a>
        @else
        <a class="mobile-tabbar-item {{ request()->routeIs('dashboard') ? 'active' : '' }}"
            aria-current="{{ request()->routeIs('dashboard') ? 'page' : 'false' }}"
            href="{{ route('dashboard') }}">
            <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3.5" y="3.5" width="7" height="7" rx="1.5"/><rect x="13.5" y="3.5" width="7" height="7" rx="1.5"/><rect x="3.5" y="13.5" width="7" height="7" rx="1.5"/><rect x="13.5" y="13.5" width="7" height="7" rx="1.5"/></svg>
            <span>Beranda</span>
        </a>
        @can('view-operational-records')
            <a class="mobile-tabbar-item {{ request()->routeIs('work-logs.*') ? 'active' : '' }}"
                aria-current="{{ request()->routeIs('work-logs.*') ? 'page' : 'false' }}"
                href="{{ route('work-logs.index') }}">
                <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="8.5"/><path d="M12 7v5l3.3 2"/></svg>
                <span>Aktivitas</span>
            </a>
            <a class="mobile-tabbar-item {{ request()->routeIs('deliveries.*') ? 'active' : '' }}"
                aria-current="{{ request()->routeIs('deliveries.*') ? 'page' : 'false' }}"
                href="{{ route('deliveries.index') }}">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 7h12v10H3zM15 10h4l3 3v4h-7z"/><circle cx="7" cy="18" r="1.5"/><circle cx="18" cy="18" r="1.5"/></svg>
                <span>Perjalanan</span>
            </a>
        @endcan
        <a class="mobile-tabbar-item {{ request()->routeIs('expenses.*') ? 'active' : '' }}"
            aria-current="{{ request()->routeIs('expenses.*') ? 'page' : 'false' }}"
            href="{{ route('expenses.index') }}">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7.5h16v12H4z"/><path d="M4 10.5h16M8 15h3"/><path d="M7 7.5V5.8A1.8 1.8 0 0 1 8.8 4H18"/></svg>
            <span>Pengeluaran</span>
        </a>
        <button class="mobile-tabbar-item mobile-tabbar-menu" type="button"
            data-mobile-menu-toggle aria-controls="primary-navigation" aria-expanded="false" aria-label="Buka menu">
            <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="5" cy="12" r="1"/><circle cx="12" cy="12" r="1"/><circle cx="19" cy="12" r="1"/></svg>
            <span>Menu</span>
        </button>
        @endif
    </nav>
    <button class="mobile-menu-backdrop" type="button" data-mobile-menu-close aria-label="Tutup menu"></button>
</body>
</html>
