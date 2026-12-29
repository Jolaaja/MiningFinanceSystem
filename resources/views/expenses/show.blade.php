@extends('layouts.app')

@section('title', 'Detail Pengeluaran')
@section('heading', 'Detail Pengeluaran')

@section('content')
    <section class="panel expense-detail-panel">
        <div class="panel-heading">
            <div>
                <h3>{{ $expense->expenseNumber() }}</h3>
                <p class="muted">{{ $expense->category->name }}</p>
            </div>
            <span class="badge badge-{{ $expense->status }}">
                {{ $statuses[$expense->status] }}
            </span>
        </div>

        <div class="stat-grid expense-detail-summary">
            <article class="stat-card">
                <div class="stat-label">Nominal pengajuan</div>
                <div class="stat-value">Rp {{ number_format($expense->amount, 0, ',', '.') }}</div>
                <div class="stat-note">{{ $expense->expense_date->translatedFormat('d F Y') }}</div>
            </article>
            <article class="stat-card">
                <div class="stat-label">Status pembayaran</div>
                <div class="stat-value">{{ $expense->paid_date ? 'Sudah dibayar' : ($expense->status === 'approved' ? 'Belum dibayar' : 'Belum tersedia') }}</div>
                <div class="stat-note">{{ $expense->paid_date?->translatedFormat('d F Y') ?? 'Belum ada realisasi pembayaran' }}</div>
            </article>
            <article class="stat-card">
                <div class="stat-label">Pengaju</div>
                <div class="stat-value">{{ $expense->submitter->name }}</div>
                <div class="stat-note">{{ $expense->expense_type === \App\Models\Expense::TYPE_DIRECTOR_OPERATIONAL ? 'Pengeluaran Direktur' : 'Pengeluaran Operasional' }}</div>
            </article>
        </div>

        <dl class="detail-grid">
            <div><dt>Kategori</dt><dd>{{ $expense->category->name }}</dd></div>
            <div><dt>Keterangan</dt><dd>{{ $expense->description }}</dd></div>
            <div><dt>Metode pembayaran rencana</dt><dd>{{ $expense->plannedPaymentMethodLabel() }}</dd></div>
            <div><dt>Unit terkait</dt><dd>{{ $expense->equipment?->name ?? 'Pengeluaran umum' }}</dd></div>
            <div><dt>Disetujui/ditolak oleh</dt><dd>{{ $expense->reviewer?->name ?? 'Belum ditinjau' }}</dd></div>
            <div><dt>Waktu peninjauan</dt><dd>{{ $expense->reviewed_at?->translatedFormat('d F Y, H:i') ?? 'Belum ditinjau' }}</dd></div>
            @if ($expense->review_note)
                <div><dt>Catatan peninjauan</dt><dd>{{ $expense->review_note }}</dd></div>
            @endif
        </dl>

        <div class="expense-detail-evidence-grid">
            @if ($expense->evidence_path)
                <section class="panel">
                    <div class="panel-heading">
                        <div><h3>Bukti pengajuan</h3><p class="muted">Nota atau bukti pengeluaran</p></div>
                    </div>
                    <x-photo-evidence :record="$expense" type="expense" label="bukti pengeluaran" />
                </section>
            @endif
            @if ($expense->payment_evidence_path)
                <section class="panel">
                    <div class="panel-heading">
                        <div><h3>Bukti pembayaran</h3><p class="muted">{{ $expense->paymentMethodLabel() }}</p></div>
                    </div>
                    <x-photo-evidence :record="$expense" type="expense_payment" label="bukti pembayaran" />
                </section>
            @endif
        </div>

        @if ($expense->paid_date)
            <dl class="detail-grid">
                <div><dt>Tanggal bayar</dt><dd>{{ $expense->paid_date->translatedFormat('d F Y') }}</dd></div>
                <div><dt>Metode pembayaran</dt><dd>{{ $expense->paymentMethodLabel() }}</dd></div>
                <div><dt>Referensi pembayaran</dt><dd>{{ $expense->payment_reference ?: 'Tidak ada referensi' }}</dd></div>
                <div><dt>Dibayar oleh</dt><dd>{{ $expense->payer?->name ?? 'Keuangan' }}</dd></div>
            </dl>
        @endif

        @if ($canReview && $expense->status === 'pending')
            <section class="panel expense-detail-actions">
                <div class="panel-heading">
                    <div><h3>Tinjau pengeluaran</h3><p class="muted">Setujui atau tolak pengajuan ini.</p></div>
                </div>
                <form method="POST" action="{{ route('expenses.review', $expense) }}" class="form-stack">
                    @csrf
                    <div class="field">
                        <label for="expense-review-note">Catatan peninjauan</label>
                        <textarea id="expense-review-note" name="review_note" maxlength="1000" rows="3" placeholder="Wajib diisi jika menolak"></textarea>
                        @error('review_note')<small class="field-error">{{ $message }}</small>@enderror
                    </div>
                    <div class="form-actions">
                        <button class="button button-danger" name="status" value="rejected" type="submit">Tolak</button>
                        <button class="button button-primary" name="status" value="approved" type="submit">Setujui</button>
                    </div>
                </form>
            </section>
        @endif

        @if ($canPay && $expense->status === 'approved' && $expense->paid_date === null)
            <section class="panel expense-detail-actions">
                <div class="panel-heading">
                    <div><h3>Catat realisasi pembayaran</h3><p class="muted">Unggah bukti transfer atau penerimaan tunai.</p></div>
                </div>
                <form method="POST" action="{{ route('expenses.payment.store', $expense) }}" enctype="multipart/form-data" class="form-stack">
                    @csrf
                    <div class="form-grid">
                        <div class="field">
                            <label for="detail-paid-date">Tanggal pembayaran</label>
                            <input id="detail-paid-date" name="paid_date" type="date" max="{{ today()->toDateString() }}" value="{{ today()->toDateString() }}" required>
                        </div>
                        <div class="field">
                            <label for="detail-payment-method">Metode pembayaran</label>
                            <select id="detail-payment-method" name="payment_method" required>
                                <option value="transfer">Transfer</option>
                                <option value="cash">Tunai</option>
                            </select>
                        </div>
                        <div class="field">
                            <label for="detail-payment-reference">Referensi pembayaran</label>
                            <input id="detail-payment-reference" name="payment_reference" maxlength="255" placeholder="Nomor transfer atau catatan">
                        </div>
                        <div class="field field-full">
                            <label for="detail-payment-evidence">Bukti pembayaran</label>
                            <input id="detail-payment-evidence" name="payment_evidence" type="file" accept="image/jpeg,image/png,image/webp" capture="environment" required>
                        </div>
                    </div>
                    <div class="form-actions">
                        <button class="button button-primary" type="submit">Simpan pembayaran</button>
                    </div>
                </form>
            </section>
        @endif

        <div class="form-actions">
            <a class="button button-secondary" href="{{ route('expenses.index') }}">Daftar pengeluaran</a>
            <a class="button button-quiet" href="{{ route('expenses.history') }}">Riwayat pengeluaran</a>
        </div>
    </section>
@endsection
