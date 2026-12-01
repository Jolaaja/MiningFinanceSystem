<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Masuk - {{ config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="login-page">
    <main class="login-card">
        <a class="brand login-brand" href="{{ route('login') }}">
            <span class="brand-mark">MF</span>
            <span><strong>Mining Finance</strong><small>Operations &amp; finance</small></span>
        </a>
        <p class="eyebrow">PORTAL INTERNAL</p>
        <h1>Selamat datang</h1>
        <p class="muted">Masuk untuk mencatat aktivitas dan memantau pengeluaran operasional.</p>

        @if ($errors->any())
            <div class="alert alert-error" role="alert">{{ $errors->first() }}</div>
        @endif

        <form method="POST" action="{{ route('login.store') }}" class="form-stack">
            @csrf
            <label for="email">Email</label>
            <input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="username" required autofocus>
            <label for="password">Kata sandi</label>
            <input id="password" name="password" type="password" autocomplete="current-password" required>
            <label class="checkbox-label"><input type="checkbox" name="remember" value="1"> Ingat saya di perangkat ini</label>
            <button class="button button-primary button-full" type="submit">Masuk ke sistem <span>→</span></button>
        </form>
        <p class="login-footnote">Akses akun diberikan oleh administrator perusahaan.</p>
    </main>
</body>
</html>
