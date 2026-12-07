@extends('layouts.app')

@section('title', 'Aktivitas alat')
@section('heading', 'Aktivitas alat')

@section('content')
    <div class="page-intro page-intro-between">
        <p class="muted">
            @if (auth()->user()->role === 'operator')
                Waktu mulai dan selesai aktivitas dicatat otomatis dari server.
            @else
                Riwayat jam operasi, Manager Lapangan, dan dokumentasi unit.
            @endif
        </p>
        <a class="button button-primary" href="{{ route('work-logs.create') }}">＋ {{ auth()->user()->role === 'operator' ? 'Mulai aktivitas' : 'Catat aktivitas' }}</a>
    </div>
    <section class="panel">
        <form method="GET" action="{{ route('work-logs.index') }}" class="filter-row" role="search" aria-label="Cari dan saring aktivitas alat">
            <div class="field filter-search">
                <label for="work-log-search">Cari aktivitas</label>
                <input id="work-log-search" name="q" type="search" value="{{ $filters['q'] ?? '' }}" maxlength="100" placeholder="Kegiatan, unit, atau nama Manager Lapangan">
            </div>
            <div class="field">
                <label for="equipment-filter">Unit</label>
                <select id="equipment-filter" name="equipment_id">
                    <option value="">Semua unit</option>
                    @foreach ($equipmentOptions as $unit)
                        <option value="{{ $unit->id }}" @selected(($filters['equipment_id'] ?? '') == $unit->id)>{{ $unit->code }} — {{ $unit->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label for="status-filter">Status</label>
                <select id="status-filter" name="status">
                    <option value="">Semua status</option>
                    @foreach ($statuses as $value => $label)
                        <option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label for="date-from">Dari tanggal</label>
                <input id="date-from" name="date_from" type="date" value="{{ $filters['date_from'] ?? '' }}">
            </div>
            <div class="field">
                <label for="date-to">Sampai tanggal</label>
                <input id="date-to" name="date_to" type="date" value="{{ $filters['date_to'] ?? '' }}">
            </div>
            <div class="filter-actions">
                <button class="button button-primary" type="submit">Terapkan penyaringan</button>
                @if ($hasFilters)
                    <a class="button button-quiet" href="{{ route('work-logs.index') }}">Hapus penyaringan</a>
                @endif
            </div>
        </form>
        <div class="list-summary" aria-live="polite">
            <strong>{{ number_format($workLogs->total(), 0, ',', '.') }}</strong> aktivitas ditemukan
            @if ($hasFilters)<span>Penyaringan aktif</span>@endif
        </div>
        @if ($workLogs->isEmpty())
            <div class="empty-state">
                <span>◷</span>
                <strong>{{ $hasFilters ? 'Tidak ada aktivitas yang cocok' : 'Belum ada aktivitas alat' }}</strong>
                <p>{{ $hasFilters ? 'Coba ubah kata kunci atau hapus penyaringan untuk melihat data lainnya.' : 'Catatan Manager Lapangan akan ditampilkan di sini.' }}</p>
                @if ($hasFilters)<a class="button button-secondary button-small" href="{{ route('work-logs.index') }}">Hapus penyaringan</a>@endif
            </div>
        @else
            <div class="table-wrap mobile-card-table-wrap">
                <table class="mobile-card-table">
                    <thead><tr><th>Tanggal mulai</th><th>Unit</th><th>Jam / durasi</th><th>Hour meter</th><th>Manager Lapangan</th><th>Kegiatan</th><th>Status</th><th>Bukti / tindakan</th></tr></thead>
                    <tbody>
                    @foreach ($workLogs as $log)
                        <tr id="work-log-{{ $log->id }}">
                            <td><span class="mobile-table-label" aria-hidden="true">Tanggal mulai</span>{{ $log->work_date->format('d M Y') }}</td>
                            <td><span class="mobile-table-label" aria-hidden="true">Unit</span><strong>{{ $log->equipment->code }}</strong><small>{{ $log->equipment->name }}</small></td>
                            <td><span class="mobile-table-label" aria-hidden="true">Jam / durasi</span>
                                @if ($log->end_time !== null)
                                    {{ substr($log->start_time, 0, 5) }}–{{ $log->endDate()->format('d M') }} {{ substr($log->end_time, 0, 5) }}
                                    <small>{{ $log->durationLabel() }}@if ($log->endsNextDay()) · selesai esok hari @endif</small>
                                @else
                                    {{ substr($log->start_time, 0, 5) }} · sedang berjalan
                                    <small>Jam selesai dicatat saat shift diakhiri.</small>
                                @endif
                            </td>
                            <td><span class="mobile-table-label" aria-hidden="true">Hour meter</span>@if ($log->meter_start !== null && $log->meter_end !== null){{ $log->meter_start }}–{{ $log->meter_end }} jam<small>Perubahan {{ number_format((float) $log->meter_end - (float) $log->meter_start, 1, ',', '.') }} jam</small>@else<span class="muted">-</span>@endif</td>
                            <td><span class="mobile-table-label" aria-hidden="true">Manager Lapangan</span>{{ $log->operator->name }}</td>
                            <td class="mobile-card-wide"><span class="mobile-table-label" aria-hidden="true">Kegiatan</span>{{ $log->description }}@if ($log->resubmitted_from_id)<small>Pengajuan ulang · riwayat sebelumnya tersimpan</small>@endif</td>
                            <td><span class="mobile-table-label" aria-hidden="true">Status</span><span class="badge badge-{{ $log->status }}">{{ $statuses[$log->status] }}</span>@if ($log->review_note)<small class="review-note">{{ $log->review_note }}</small>@endif</td>
                            <td class="mobile-card-actions">
                                <span class="mobile-table-label" aria-hidden="true">Bukti / tindakan</span>
                                <div class="table-actions">
                                    @if ($log->evidence_path)<x-photo-evidence :record="$log" type="work_log" label="aktivitas alat" />@endif
                                    @if ($log->status === \App\Models\WorkLog::STATUS_IN_PROGRESS && $log->user_id === auth()->id())
                                        <a class="button button-small button-primary" href="{{ route('work-logs.finish', $log) }}">Selesaikan shift</a>
                                    @endif
                                    @if ($log->status === 'pending' && $log->user_id === auth()->id())
                                        <a class="button button-small button-secondary" href="{{ route('work-logs.edit', $log) }}">Ubah aktivitas</a>
                                    @endif
                                    @if ($log->status === 'rejected' && $log->user_id === auth()->id() && $log->resubmissions_count === 0)
                                        <a class="button button-small button-secondary" href="{{ route('work-logs.resubmit', $log) }}">Perbaiki &amp; ajukan ulang</a>
                                    @endif
                                    @if ($canReview && $log->status === 'pending')
                                        <form method="POST" action="{{ route('work-logs.review', $log) }}" class="review-form">
                                            @csrf
                                            <label class="sr-only" for="work-log-review-note-{{ $log->id }}">Catatan penolakan (wajib jika menolak)</label>
                                            <input id="work-log-review-note-{{ $log->id }}" name="review_note" maxlength="1000" placeholder="Catatan penolakan (wajib jika menolak)">
                                            <button class="button button-small button-primary" name="status" value="approved">Setujui</button>
                                            <button class="button button-small button-danger" name="status" value="rejected">Tolak</button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="pagination-wrap">{{ $workLogs->links() }}</div>
        @endif
    </section>
@endsection
