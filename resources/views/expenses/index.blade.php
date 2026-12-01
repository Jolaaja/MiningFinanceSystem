@extends('layouts.app')

@section('title', 'Pengeluaran')
@section('heading', 'Pengeluaran operasional')

@section('content')
    <div class="page-intro page-intro-between">
        <p class="muted">Catat biaya lapangan dan pantau status persetujuannya.</p>
        <a class="button button-primary" href="{{ route('expenses.create') }}">＋ Catat pengeluaran</a>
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
            @if (request('status'))<a class="text-link" href="{{ route('expenses.index') }}">Hapus filter</a>@endif
        </form>
        @if ($expenses->isEmpty())
            <div class="empty-state"><span>↗</span><strong>Belum ada data pengeluaran</strong><p>Mulai dengan mencatat pengeluaran pertama.</p></div>
        @else
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Tanggal</th><th>Kategori &amp; keterangan</th><th>Unit</th><th>Pengaju</th><th>Jumlah</th><th>Status</th><th>Bukti / tindakan</th></tr></thead>
                    <tbody>
                    @foreach ($expenses as $expense)
                        <tr id="expense-{{ $expense->id }}">
                            <td>{{ $expense->expense_date->format('d M Y') }}</td>
                            <td><strong>{{ $expense->category->name }}</strong><small>{{ $expense->description }}</small>@if ($expense->resubmitted_from_id)<small>Pengajuan ulang · riwayat sebelumnya tersimpan</small>@endif @if ($expense->evidence_missing_reason)<small class="evidence-note">Tanpa bukti: {{ $expense->evidence_missing_reason }}</small>@endif</td>
                            <td>{{ $expense->equipment?->code ?? 'Umum' }}</td>
                            <td>{{ $expense->submitter->name }}</td>
                            <td class="amount">Rp {{ number_format($expense->amount, 0, ',', '.') }}</td>
                            <td><span class="badge badge-{{ $expense->status }}">{{ $statuses[$expense->status] }}</span>@if ($expense->review_note)<small class="review-note">{{ $expense->review_note }}</small>@endif</td>
                            <td>
                                <div class="table-actions">
                                    @if ($expense->evidence_path)<a class="text-link" href="{{ route('expenses.evidence', $expense) }}" target="_blank" rel="noopener">Lihat bukti</a>@endif
                                    @if ($expense->status === 'rejected' && $expense->user_id === auth()->id() && $expense->resubmissions_count === 0)
                                        <a class="button button-small button-secondary" href="{{ route('expenses.resubmit', $expense) }}">Perbaiki &amp; ajukan ulang</a>
                                    @endif
                                    @if ($canReview && $expense->status === 'pending')
                                        <form method="POST" action="{{ route('expenses.review', $expense) }}" class="review-form">
                                            @csrf
                                            <label class="sr-only" for="expense-review-note-{{ $expense->id }}">Catatan penolakan (wajib jika menolak)</label>
                                            <input id="expense-review-note-{{ $expense->id }}" name="review_note" maxlength="1000" placeholder="Catatan penolakan (wajib jika menolak)">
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
            <div class="pagination-wrap">{{ $expenses->links() }}</div>
        @endif
    </section>
@endsection
