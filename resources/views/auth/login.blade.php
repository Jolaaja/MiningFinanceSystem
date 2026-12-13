<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#233e3a">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="NKM Finance">
    <meta name="description" content="NKM Finance adalah sistem operasional CV Nadia Karya Mandiri untuk mencatat aktivitas alat, perjalanan, pengeluaran, dan memantau laporan usaha.">
    <link rel="canonical" href="{{ route('login') }}">
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}?v={{ filemtime(public_path('manifest.webmanifest')) }}">
    <link rel="apple-touch-icon" href="{{ asset('images/nkm-pwa-icon-192.png') }}?v={{ filemtime(public_path('images/nkm-pwa-icon-192.png')) }}">
    <link rel="icon" type="image/svg+xml" href="{{ asset('images/nkm-mark.svg') }}?v={{ filemtime(public_path('images/nkm-mark.svg')) }}">
    <title>NKM Finance | Sistem Operasional Tambang</title>
    <x-theme-init />
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="login-page">
    <x-app-splash />
    <main class="login-layout">
        <aside class="login-story" aria-labelledby="login-story-heading">
            <div class="login-story__copy">
                <p class="login-story__eyebrow"><span></span> OPERASIONAL TAMBANG TERPANTAU</p>
                <h2 id="login-story-heading">Catatan lapangan, keputusan lebih jelas.</h2>
                <p>Perjalanan, biaya, dan pemasukan tersusun rapi untuk seluruh tim.</p>
            </div>
            <div class="login-story__visual">
                <div class="login-story__avatar"><x-operator-mascot /></div>
                <div class="login-story__caption"><strong>Siap bantu di lapangan</strong><span>Catat. Tinjau. Pantau.</span></div>
            </div>
            <div class="login-story__highlights" aria-label="Fitur utama">
                <div>
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 7h12v10H3zM15 10h4l3 3v4h-7z"/><circle cx="7" cy="18" r="1.5"/><circle cx="18" cy="18" r="1.5"/></svg>
                    <span><strong>Muat &amp; bongkar</strong><small>Catatan per kendaraan</small></span>
                </div>
                <div>
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 3.5h14v17l-3.5-2-3.5 2-3.5-2L5 20.5z"/><path d="M8 8h8M8 12h8"/></svg>
                    <span><strong>Biaya operasional</strong><small>Pengeluaran tercatat</small></span>
                </div>
                <div>
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 19.5h16M6.5 16V10m5.5 6V5m5.5 11v-4"/></svg>
                    <span><strong>Laporan usaha</strong><small>Ringkasan mingguan</small></span>
                </div>
            </div>
        </aside>

        <section class="login-card" aria-labelledby="login-heading">
            <div class="login-brand-row">
                <a class="brand login-brand" href="{{ route('login') }}">
                    <img class="brand-mark" src="{{ asset('images/nkm-mark.svg') }}?v={{ filemtime(public_path('images/nkm-mark.svg')) }}" alt="" aria-hidden="true" width="46" height="46">
                    <span><strong>NKM Finance</strong><small>CV Nadia Karya Mandiri</small></span>
                </a>
                <x-theme-toggle />
            </div>
            <x-install-app-button class="login-install-button" />
            <p class="eyebrow">AKSES TERLINDUNGI</p>
            <h1 id="login-heading">Selamat datang kembali</h1>
            <p class="muted">Masuk untuk mencatat aktivitas dan memantau pengeluaran operasional.</p>
            <p class="login-role-hint">Gunakan akun aktif sesuai peran: Manager Lapangan, Keuangan, atau Direktur.</p>

            @if ($errors->any())
                <div class="alert alert-error" role="alert">{{ $errors->first() }}</div>
            @endif

            <form method="POST" action="{{ route('login.store') }}" class="form-stack">
                @csrf
                <label for="email">Email</label>
                <input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="username" required autofocus>
                <label for="password">Kata sandi</label>
                <div class="password-field">
                    <input id="password" name="password" type="password" class="password-input" autocomplete="current-password" required>
                    <x-password-toggle target="password" />
                </div>
                <label class="checkbox-label"><input type="checkbox" name="remember" value="1"> Ingat saya di perangkat ini</label>
                <button class="button button-primary button-full" type="submit">Masuk ke sistem <span>→</span></button>
            </form>
            <p class="login-footnote">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3 19 6v5c0 4.5-2.9 8-7 10-4.1-2-7-5.5-7-10V6z"/><path d="m9 12 2 2 4-4"/></svg>
                <span>Akses akun dikelola oleh tim Keuangan.</span>
            </p>
        </section>
    </main>
</body>
</html>
