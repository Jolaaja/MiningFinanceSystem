@extends('layouts.app')

@section('title', 'Panduan penggunaan')
@section('heading', 'Panduan penggunaan')

@section('content')
    <div class="page-intro">
        <p class="muted">Langkah singkat sesuai peran Anda. Pilih tombol untuk langsung membuka halaman yang dibutuhkan.</p>
    </div>

    <div class="alert alert-info" role="note">
        <strong>Panduan untuk {{ $roleLabel }}</strong>
        <p>{{ $intro }}</p>
    </div>

    <section class="content-grid" aria-label="Langkah penggunaan website">
        @foreach ($steps as $step)
            <article class="panel">
                <div class="panel-heading">
                    <div>
                        <span class="eyebrow">LANGKAH {{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</span>
                        <h3>{{ $step['title'] }}</h3>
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
        <strong>Hal penting</strong>
        <p>{{ $notice }}</p>
    </div>
@endsection
