@extends('layouts.app')

@section('title', 'Detail LPJ')
@section('heading', 'Detail LPJ')

@section('content')
    <section class="panel lpj-detail-panel">
        <div class="panel-heading">
            <div>
                <h3>{{ $lpj->lpj_number }}</h3>
                <p class="muted">{{ $types[$lpj->lpj_type] }} · {{ $lpj->period_start->translatedFormat('d M Y') }} – {{ $lpj->period_end->translatedFormat('d M Y') }}</p>
            </div>
            <span class="badge badge-{{ $lpj->status }}">{{ $statuses[$lpj->status] }}</span>
        </div>

        <div class="stat-grid lpj-detail-summary">
            <article class="stat-card">
                <div class="stat-label">Jenis laporan</div>
                <div class="stat-value">{{ $types[$lpj->lpj_type] }}</div>
                <div class="stat-note">{{ $lpj->period_start->translatedFormat('d F Y') }} – {{ $lpj->period_end->translatedFormat('d F Y') }}</div>
            </article>
            <article class="stat-card">
                <div class="stat-label">Jumlah transaksi</div>
                <div class="stat-value">{{ number_format($lpj->expenses->count(), 0, ',', '.') }}</div>
                <div class="stat-note">Pengeluaran disetujui</div>
            </article>
            <article class="stat-card">
                <div class="stat-label">Total pengeluaran</div>
                <div class="stat-value">Rp {{ number_format($lpj->total_expense, 0, ',', '.') }}</div>
                <div class="stat-note">Dihitung otomatis</div>
            </article>
        </div>

        <h3>Rincian Pengeluaran</h3>
        <div class="table-wrap">
            <table>
                <thead><tr><th>No.</th><th>Kategori</th><th>Jumlah transaksi</th><th>Total</th></tr></thead>
                <tbody>
                    @foreach ($groups as $index => $group)
                        <tr><td>{{ $index + 1 }}</td><td>{{ $group['category'] }}</td><td>{{ $group['count'] }}</td><td>Rp {{ number_format($group['total'], 0, ',', '.') }}</td></tr>
                    @endforeach
                    <tr><th colspan="3">Total Pengeluaran</th><th>Rp {{ number_format($lpj->total_expense, 0, ',', '.') }}</th></tr>
                </tbody>
            </table>
        </div>

        <h3>Rincian Transaksi</h3>
        <div class="table-wrap">
            <table>
                <thead><tr><th>No.</th><th>Tanggal</th><th>Nomor pengeluaran</th><th>Kategori &amp; keterangan</th><th>Nominal</th></tr></thead>
                <tbody>
                    @foreach ($lpj->expenses as $index => $expense)
                        <tr>
                            <td>{{ $index + 1 }}</td>
                            <td>{{ $expense->expense_date->translatedFormat('d M Y') }}</td>
                            <td>{{ $expense->expenseNumber() }}</td>
                            <td>{{ $expense->category->name }}<small>{{ $expense->description }}</small></td>
                            <td>Rp {{ number_format($expense->pivot->expense_amount, 0, ',', '.') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <section class="lpj-evidence-section">
            <div class="panel-heading">
                <div><h3>Lampiran Bukti Pengeluaran</h3><p class="muted">Bukti otomatis dari detail pengeluaran pada periode LPJ.</p></div>
                <span class="badge badge-approved">{{ $lpj->expenses->sum(fn ($expense) => (int) filled($expense->evidence_path) + (int) filled($expense->payment_evidence_path)) }} lampiran</span>
            </div>
            @foreach ($lpj->expenses as $expense)
                @if ($expense->evidence_path)
                    <a class="text-link" href="{{ route('expenses.evidence', $expense) }}" data-evidence-preview data-evidence-label="bukti pengeluaran">{{ $expense->expenseNumber() }} · Bukti pengeluaran</a>
                @endif
                @if ($expense->payment_evidence_path)
                    <a class="text-link" href="{{ route('expenses.payment-evidence', $expense) }}" data-evidence-preview data-evidence-label="bukti pembayaran">{{ $expense->expenseNumber() }} · Bukti pembayaran</a>
                @endif
            @endforeach
        </section>

        <dl class="detail-grid">
            <div><dt>Dibuat oleh</dt><dd>{{ $lpj->creator->name }}</dd></div>
            <div><dt>Waktu diajukan</dt><dd>{{ $lpj->submitted_at?->translatedFormat('d M Y, H:i') ?? 'Draft' }}</dd></div>
            <div><dt>Status persetujuan</dt><dd>{{ $statuses[$lpj->status] }}</dd></div>
            @if ($lpj->directorReviewer)
                <div><dt>Direktur pemeriksa</dt><dd>{{ $lpj->directorReviewer->name }}</dd></div>
                <div><dt>Waktu pemeriksaan</dt><dd>{{ $lpj->director_reviewed_at?->translatedFormat('d M Y, H:i') }}</dd></div>
            @endif
            @if ($lpj->review_note)
                <div><dt>Catatan peninjauan</dt><dd>{{ $lpj->review_note }}</dd></div>
            @endif
            @if ($lpj->correction_response)
                <div><dt>Tanggapan Keuangan</dt><dd>{{ $lpj->correction_response }}</dd></div>
            @endif
        </dl>

        @if (auth()->user()->role === 'owner' && $lpj->status === 'pending')
            <section class="panel lpj-review-panel">
                <div class="panel-heading"><div><h3>Persetujuan Direktur</h3><p class="muted">Setujui, tolak, atau minta perbaikan.</p></div></div>
                <form method="POST" action="{{ route('lpjs.review', $lpj) }}" class="form-stack">
                    @csrf
                    <div class="field">
                        <label for="lpj-review-note">Catatan Direktur</label>
                        <textarea id="lpj-review-note" name="review_note" maxlength="1000" rows="3" placeholder="Wajib diisi jika ditolak atau perlu perbaikan"></textarea>
                    </div>
                    <div class="form-actions">
                        <button class="button button-danger" name="status" value="rejected" type="submit">Tolak</button>
                        <button class="button button-secondary" name="status" value="correction_required" type="submit">Minta Perbaikan</button>
                        <button class="button button-primary" name="status" value="approved" type="submit">Setujui LPJ</button>
                    </div>
                </form>
            </section>
        @endif

        @if (auth()->user()->role === 'finance' && $lpj->status === 'draft')
            <section class="panel lpj-review-panel">
                <div class="panel-heading">
                    <div><h3>Draft siap diajukan</h3><p class="muted">Pastikan rincian dan PDF sudah sesuai sebelum mengirim ke Direktur.</p></div>
                </div>
                <form method="POST" action="{{ route('lpjs.submit', $lpj) }}">
                    @csrf
                    <button class="button button-primary" type="submit">Ajukan LPJ</button>
                </form>
            </section>
        @endif

        @if (auth()->user()->role === 'finance' && $lpj->status === 'correction_required')
            <section class="panel lpj-review-panel">
                <div class="panel-heading"><div><h3>Ajukan ulang LPJ</h3><p class="muted">Setelah memperbaiki data atau bukti transaksi, kirim kembali LPJ ini untuk diperiksa Direktur.</p></div></div>
                <form method="POST" action="{{ route('lpjs.resubmit', $lpj) }}" class="form-stack">
                    @csrf
                    <div class="field">
                        <label for="lpj-correction-response">Tanggapan atas permintaan perbaikan <span class="required">*</span></label>
                        <textarea id="lpj-correction-response" name="correction_response" minlength="10" maxlength="1000" rows="3" required>{{ old('correction_response') }}</textarea>
                        @error('correction_response')<small class="field-error">{{ $message }}</small>@enderror
                    </div>
                    <button class="button button-primary" type="submit">Ajukan ulang setelah perbaikan</button>
                </form>
            </section>
        @endif

        <div class="form-actions">
            <a class="button button-secondary" href="{{ route('lpjs.index') }}">Daftar LPJ</a>
            <a class="button button-primary" href="{{ route('lpjs.pdf', $lpj) }}">Unduh PDF</a>
        </div>
    </section>
@endsection
