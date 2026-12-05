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
                <div class="action-row">
                    @foreach ($step['links'] as $link)
                        <a class="button button-secondary button-small" href="{{ $link['url'] }}">{{ $link['label'] }} →</a>
                    @endforeach
                </div>
            </article>
        @endforeach
    </section>

    <div class="alert alert-info" role="note">
        <strong><span aria-hidden="true">💡</span> Hal penting</strong>
        <p>{{ $notice }}</p>
    </div>
@endsection
