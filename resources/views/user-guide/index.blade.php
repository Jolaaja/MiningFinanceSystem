@extends('layouts.app')

@section('title', 'Panduan penggunaan')
@section('heading', 'Panduan penggunaan')

@section('content')
    <div class="page-intro">
        <p class="muted">Langkah singkat sesuai peran Anda. Pilih tombol untuk langsung membuka halaman yang dibutuhkan.</p>
    </div>

    <section class="guide-profile panel" aria-labelledby="guide-role-heading">
        <div class="guide-avatar" aria-hidden="true">{{ $roleAvatar }}</div>
        <div>
            <span class="eyebrow">PANDUAN PERAN</span>
            <h2 id="guide-role-heading">Halo, {{ $roleLabel }}</h2>
            <p class="muted">{{ $intro }}</p>
        </div>
    </section>

    <details class="panel finance-feature-guide" open>
        <summary class="finance-guide-summary">
            <span>
                <strong>Cara memakai panduan sesuai peran</strong>
                <small>Pilih shortcut, baca langkah, lalu buka halaman yang dibutuhkan.</small>
            </span>
            <span aria-hidden="true">⌄</span>
        </summary>
        <div class="finance-guide-steps">
            <div>
                <span>1</span>
                <p><strong>Pilih shortcut</strong><small>Buka fitur yang paling sering digunakan untuk peran Anda.</small></p>
            </div>
            <div>
                <span>2</span>
                <p><strong>Baca langkah</strong><small>Ikuti urutan dan batas tanggung jawab peran.</small></p>
            </div>
            <div>
                <span>3</span>
                <p><strong>Periksa hal penting</strong><small>Baca catatan batasan, bukti, dan status sebelum mengirim data.</small></p>
            </div>
        </div>
    </details>

    <section class="panel finance-shortcuts" aria-labelledby="guide-shortcuts-heading">
        <div class="panel-heading">
            <div>
                <h3 id="guide-shortcuts-heading">Shortcut cepat sesuai peran</h3>
                <p class="muted">Tautan utama untuk mulai bekerja tanpa mencari menu.</p>
            </div>
        </div>
        <div class="finance-shortcut-grid finance-shortcut-grid-wide">
            @foreach ($quickLinks as $link)
                <a class="finance-shortcut" href="{{ $link['url'] }}">
                    <span aria-hidden="true">{{ $link['icon'] }}</span>
                    <span><strong>{{ $link['label'] }}</strong><small>Buka halaman {{ $link['label'] }}</small></span>
                    <span aria-hidden="true">›</span>
                </a>
            @endforeach
        </div>
    </section>

    <section class="content-grid guide-steps" aria-label="Langkah penggunaan website">
        @foreach ($steps as $step)
            <article class="panel">
                <div class="panel-heading">
                    <div class="guide-step-heading">
                        <span class="guide-step-icon" aria-hidden="true">{{ $step['icon'] }}</span>
                        <div>
                            <span class="eyebrow">LANGKAH {{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</span>
                            <h3>{{ $step['title'] }}</h3>
                        </div>
                    </div>
                </div>
                <p class="muted">{{ $step['description'] }}</p>
                @if (! empty($step['links']))

                    <div class="action-row">

                        @foreach ($step['links'] as $link)
                        <a class="button button-secondary button-small" href="{{ $link['url'] }}">{{ $link['label'] }} →</a>
                    @endforeach

                    </div>

                @endif
            </article>
        @endforeach
    </section>

    <div class="alert alert-info" role="note">
        <strong><span aria-hidden="true">💡</span> Hal penting</strong>
        <p>{{ $notice }}</p>
    </div>
@endsection
