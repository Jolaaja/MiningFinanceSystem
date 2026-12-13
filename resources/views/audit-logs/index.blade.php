@extends('layouts.app')

@section('title', 'Riwayat aktivitas')
@section('heading', 'Riwayat aktivitas')

@section('content')
    <div class="page-intro">
        <p class="muted">Catatan baca-saja untuk menelusuri perubahan keuangan, transaksi, pesanan, operasional, akun, dan data master.</p>
    </div>

    <details class="panel finance-feature-guide" open>
        <summary class="finance-guide-summary">
            <span>
                <strong>Cara memakai Riwayat Aktivitas</strong>
                <small>Pilih kategori, cari perubahan, lalu buka rincian setiap catatan.</small>
            </span>
            <span aria-hidden="true">⌄</span>
        </summary>
        <div class="finance-guide-steps">
            <div>
                <span>1</span>
                <p><strong>Pilih kategori</strong><small>Keuangan, akun, data master, atau operasional.</small></p>
            </div>
            <div>
                <span>2</span>
                <p><strong>Cari ringkasan</strong><small>Ketik nama pelaku, ringkasan, atau jenis event.</small></p>
            </div>
            <div>
                <span>3</span>
                <p><strong>Buka perubahan</strong><small>Periksa nilai lama dan baru pada rincian catatan.</small></p>
            </div>
        </div>
    </details>

    <section class="panel finance-shortcuts" aria-labelledby="audit-shortcuts-heading">
        <div class="panel-heading">
            <div>
                <h3 id="audit-shortcuts-heading">Shortcut riwayat</h3>
                <p class="muted">Saring catatan berdasarkan area perubahan.</p>
            </div>
        </div>
        <div class="finance-shortcut-grid finance-shortcut-grid-wide">
            @foreach ([
                'all' => ['label' => 'Semua', 'hint' => 'Seluruh riwayat', 'icon' => 'ALL'],
                'finance' => ['label' => 'Keuangan', 'hint' => 'Pengeluaran dan dana', 'icon' => 'RP'],
                'account' => ['label' => 'Akun', 'hint' => 'Pembuatan dan perubahan akun', 'icon' => 'US'],
                'master_data' => ['label' => 'Data master', 'hint' => 'Kategori, unit, dan anggaran', 'icon' => 'DM'],
                'operational' => ['label' => 'Operasional', 'hint' => 'Aktivitas dan bukti', 'icon' => 'OP'],
            ] as $category => $item)
                <a class="finance-shortcut {{ ($filters['category'] ?? 'all') === $category ? 'active' : '' }}" href="{{ route('audit-logs.index', ['category' => $category === 'all' ? null : $category, 'q' => $filters['q'] ?? null]) }}">
                    <span aria-hidden="true">{{ $item['icon'] }}</span>
                    <span><strong>{{ $item['label'] }}</strong><small>{{ $item['hint'] }}</small></span>
                    <span class="finance-shortcut-count">{{ number_format($categoryCounts[$category], 0, ',', '.') }}</span>
                </a>
            @endforeach
        </div>
    </section>

    <section class="panel">
        <form method="GET" action="{{ route('audit-logs.index') }}" class="filter-row" role="search" aria-label="Cari riwayat aktivitas">
            @if ($filters['category'] ?? null)<input type="hidden" name="category" value="{{ $filters['category'] }}">@endif
            <div class="field filter-search">
                <label for="audit-search">Cari riwayat</label>
                <input id="audit-search" name="q" type="search" value="{{ $filters['q'] ?? '' }}" maxlength="100" placeholder="Ringkasan, event, atau nama pelaku">
            </div>
            <div class="filter-actions">
                <button class="button button-primary" type="submit">Cari riwayat</button>
                @if ($hasFilters)
                    <a class="button button-quiet" href="{{ route('audit-logs.index') }}">Hapus penyaringan</a>
                @endif
            </div>
        </form>
    </section>

    <section aria-labelledby="audit-log-heading">
        <div class="section-heading">
            <div>
                <h2 id="audit-log-heading">Aktivitas terbaru</h2>
                <p class="muted">{{ $logs->total() }} catatan · urut dari yang terbaru</p>
            </div>
        </div>

        @forelse ($logs as $log)
            <article class="panel" id="audit-log-{{ $log->id }}" aria-label="Catatan {{ $log->eventLabel() }}">
                <div class="panel-heading">
                    <div>
                        <h3>{{ $log->summary }}</h3>
                        <p class="muted">
                            {{ $log->created_at->format('d M Y, H:i') }}
                            · {{ $log->actor?->name ?? 'Pengguna dihapus' }}
                        </p>
                    </div>
                    <span class="badge badge-pending">{{ $log->eventLabel() }}</span>
                </div>

                <p class="muted">
                    Data terkait: {{ class_basename($log->auditable_type) }} #{{ $log->auditable_id }}
                </p>

                @if (filled($log->changes))
                    <details>
                        <summary>Rincian perubahan ({{ count($log->changes) }})</summary>
                        <ul>
                            @foreach ($log->changes as $field => $change)
                                <li>
                                    <strong>{{ \Illuminate\Support\Str::headline((string) $field) }}:</strong>
                                    @if (is_array($change) && (array_key_exists('old', $change) || array_key_exists('new', $change)))
                                        @php
                                            $oldValue = $change['old'] ?? '-';
                                            $newValue = $change['new'] ?? '-';
                                        @endphp
                                        {{ is_scalar($oldValue) ? $oldValue : json_encode($oldValue, JSON_UNESCAPED_UNICODE) }}
                                        &rarr;
                                        {{ is_scalar($newValue) ? $newValue : json_encode($newValue, JSON_UNESCAPED_UNICODE) }}
                                    @elseif (is_scalar($change))
                                        {{ $change }}
                                    @else
                                        {{ json_encode($change, JSON_UNESCAPED_UNICODE) }}
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    </details>
                @endif
            </article>
        @empty
            <div class="panel empty-state">
                <strong>Belum ada aktivitas tercatat</strong>
                <p>Perubahan penting akan muncul di sini setelah aktivitas dilakukan.</p>
            </div>
        @endforelse

        <div class="pagination-wrap">{{ $logs->links() }}</div>
    </section>
@endsection
