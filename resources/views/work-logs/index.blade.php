@extends('layouts.app')

@section('title', 'Aktivitas alat')
@section('heading', 'Aktivitas alat')

@section('content')
    <div class="page-intro page-intro-between">
        <p class="muted">Riwayat jam operasi, operator, dan dokumentasi unit.</p>
        <a class="button button-primary" href="{{ route('work-logs.create') }}">＋ Catat aktivitas</a>
    </div>
    <section class="panel">
        <form method="GET" class="filter-row">
            <label for="status-filter">Status</label>
            <select id="status-filter" name="status" onchange="this.form.submit()">
                <option value="">Semua status</option>
                @foreach ($statuses as $value => $label)
                    <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
                @endforeach
            </select>
            @if (request('status'))<a class="text-link" href="{{ route('work-logs.index') }}">Hapus filter</a>@endif
        </form>
        @if ($workLogs->isEmpty())
            <div class="empty-state"><span>◷</span><strong>Belum ada aktivitas alat</strong><p>Catatan operator akan ditampilkan di sini.</p></div>
        @else
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Tanggal mulai</th><th>Unit</th><th>Jam / durasi</th><th>Operator</th><th>Kegiatan</th><th>Status</th><th>Bukti / tindakan</th></tr></thead>
                    <tbody>
                    @foreach ($workLogs as $log)
                        <tr id="work-log-{{ $log->id }}">
                            <td>{{ $log->work_date->format('d M Y') }}</td>
                            <td><strong>{{ $log->equipment->code }}</strong><small>{{ $log->equipment->name }}</small></td>
                            <td>{{ substr($log->start_time, 0, 5) }}–{{ $log->endDate()->format('d M') }} {{ substr($log->end_time, 0, 5) }}<small>{{ $log->durationLabel() }}@if ($log->endsNextDay()) · selesai esok hari @endif</small></td>
                            <td>{{ $log->operator->name }}</td>
                            <td>{{ $log->description }}@if ($log->resubmitted_from_id)<small>Pengajuan ulang · riwayat sebelumnya tersimpan</small>@endif</td>
                            <td><span class="badge badge-{{ $log->status }}">{{ $statuses[$log->status] }}</span>@if ($log->review_note)<small class="review-note">{{ $log->review_note }}</small>@endif</td>
                            <td>
                                <div class="table-actions">
                                    @if ($log->evidence_path)<a class="text-link" href="{{ route('work-logs.evidence', $log) }}" target="_blank" rel="noopener">Lihat foto</a>@endif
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
