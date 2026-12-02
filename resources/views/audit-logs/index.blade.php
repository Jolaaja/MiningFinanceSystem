@extends('layouts.app')

@section('title', 'Riwayat aktivitas')
@section('heading', 'Riwayat aktivitas')

@section('content')
    <div class="page-intro">
        <p class="muted">Catatan baca-saja untuk membantu menelusuri perubahan penting pada pengeluaran, aktivitas alat, akun, dan unit.</p>
    </div>

    <section aria-labelledby="audit-log-heading">
        <div class="section-heading">
            <div>
                <h2 id="audit-log-heading">Aktivitas terbaru</h2>
                <p class="muted">{{ $logs->total() }} catatan · urut dari yang terbaru</p>
            </div>
        </div>

        @forelse ($logs as $log)
            <article class="panel" aria-label="Catatan {{ $log->eventLabel() }}">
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
                                        {{ $change['old'] ?? '-' }} &rarr; {{ $change['new'] ?? '-' }}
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
