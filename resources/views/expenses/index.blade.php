@extends('layouts.app')

@section('title', 'Pengeluaran')
@section('heading', 'Pengeluaran operasional')

@section('content')
    <div class="page-intro page-intro-between">
        <p class="muted">
            @if (auth()->user()->role === 'owner')
                Lihat seluruh pengeluaran usaha dan catat pengeluaran Direktur.
            @else
                Catat biaya lapangan dan pantau status persetujuannya.
            @endif
        </p>
        <div class="filter-actions">
            <a class="button button-secondary" href="{{ route('expenses.history') }}">Riwayat pengeluaran</a>
            <a class="button button-primary" href="{{ route('expenses.create') }}">＋ {{ auth()->user()->role === 'owner' ? 'Catat pengeluaran Direktur' : 'Catat pengeluaran' }}</a>
        </div>
    </div>
    <section class="stat-grid expense-summary-grid" aria-label="Ringkasan pengeluaran">
        <article class="stat-card">
            <div class="stat-label">Total dibayar</div>
            <div class="stat-value">Rp {{ number_format($expenseSummary['approved_paid'], 0, ',', '.') }}</div>
            <div class="stat-note">Pengeluaran dengan status sudah dibayar</div>
        </article>
        <article class="stat-card">
            <div class="stat-label">Menunggu persetujuan</div>
            <div class="stat-value">{{ number_format($expenseSummary['pending'], 0, ',', '.') }} <span class="stat-unit">pengajuan</span></div>
            <div class="stat-note">Belum ditinjau oleh Direktur/Keuangan</div>
        </article>
    </section>
    @if ($canReview)
        <section class="panel panel-heading">
            <div>
                <h2>Pengeluaran operasional Direktur</h2>
                <p class="muted">{{ number_format($directorOperationalCount, 0, ',', '.') }} pengajuan tercatat di bagian khusus Keuangan.</p>
            </div>
            <a class="button button-secondary" href="{{ route('expenses.index', ['expense_type' => \App\Models\Expense::TYPE_DIRECTOR_OPERATIONAL]) }}">Tinjau pengeluaran Direktur</a>
        </section>
    @endif

    <details class="panel finance-feature-guide" open>
        <summary class="finance-guide-summary">
            <span>
                <strong>Cara memakai Pengeluaran</strong>
                <small>Pilih status yang perlu ditindaklanjuti, lalu periksa bukti dan pembayaran.</small>
            </span>
            <span aria-hidden="true">⌄</span>
        </summary>
        <div class="finance-guide-steps">
            <div>
                <span>1</span>
                <p><strong>Pilih shortcut</strong><small>Menunggu, disetujui, ditolak, belum dibayar, atau sudah dibayar.</small></p>
            </div>
            <div>
                <span>2</span>
                <p><strong>Periksa bukti</strong><small>Cocokkan kategori, jumlah, unit, pengaju, dan foto nota.</small></p>
            </div>
            <div>
                <span>3</span>
                <p><strong>Tinjau atau catat pembayaran</strong><small>Setujui/tolak pengajuan, lalu catat tanggal dan bukti pembayaran.</small></p>
            </div>
        </div>
    </details>

    <section class="panel finance-shortcuts" aria-labelledby="expense-shortcuts-heading">
        <div class="panel-heading">
            <div>
                <h3 id="expense-shortcuts-heading">Shortcut pengeluaran</h3>
                <p class="muted">Buka daftar sesuai tindakan yang paling perlu dilakukan.</p>
            </div>
        </div>
        <div class="finance-shortcut-grid finance-shortcut-grid-wide">
            @foreach ([
                'all' => ['label' => 'Semua', 'hint' => 'Seluruh pengeluaran', 'icon' => 'ALL'],
                'pending' => ['label' => 'Menunggu', 'hint' => 'Perlu ditinjau Keuangan', 'icon' => '◷'],
                'approved' => ['label' => 'Disetujui', 'hint' => 'Sudah lolos pemeriksaan', 'icon' => '✓'],
                'rejected' => ['label' => 'Ditolak', 'hint' => 'Perlu diperbaiki pengaju', 'icon' => '×'],
                'unpaid' => ['label' => 'Belum dibayar', 'hint' => 'Disetujui, pembayaran belum dicatat', 'icon' => 'RP'],
                'paid' => ['label' => 'Sudah dibayar', 'hint' => 'Pembayaran sudah dicatat', 'icon' => '✓$'],
            ] as $shortcut => $item)
                <a class="finance-shortcut {{ ($filters['shortcut'] ?? null) === $shortcut || ($shortcut === 'all' && ! isset($filters['shortcut'])) ? 'active' : '' }}" href="{{ route('expenses.index', ['shortcut' => $shortcut === 'all' ? null : $shortcut, 'q' => $filters['q'] ?? null, 'expense_type' => $filters['expense_type'] ?? null]) }}">
                    <span aria-hidden="true">{{ $item['icon'] }}</span>
                    <span><strong>{{ $item['label'] }}</strong><small>{{ $item['hint'] }}</small></span>
                    <span class="finance-shortcut-count">{{ number_format($shortcutCounts[$shortcut], 0, ',', '.') }}</span>
                </a>
            @endforeach
        </div>
    </section>

    <section class="panel">
        <form method="GET" action="{{ route('expenses.index') }}" class="filter-row" role="search" aria-label="Cari dan saring pengeluaran">
        @if ($filters['shortcut'] ?? null)<input type="hidden" name="shortcut" value="{{ $filters['shortcut'] }}">@endif
            <div class="field filter-search">
                <label for="expense-search">Cari pengeluaran</label>
                <input id="expense-search" name="q" type="search" value="{{ $filters['q'] ?? '' }}" maxlength="100" placeholder="Keterangan, kategori, unit, atau pengaju">
            </div>
            <div class="field">
                <label for="category-filter">Kategori</label>
                <select id="category-filter" name="category_id">
                    <option value="">Semua kategori</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category->id }}" @selected(($filters['category_id'] ?? '') == $category->id)>{{ $category->name }}</option>
                    @endforeach
                </select>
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
            @if ($canReview)
                <div class="field">
                    <label for="expense-type-filter">Jenis pengeluaran</label>
                    <select id="expense-type-filter" name="expense_type">
                        <option value="">Semua jenis</option>
                        @foreach ($expenseTypes as $value => $label)
                            <option value="{{ $value }}" @selected(($filters['expense_type'] ?? '') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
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
                    <a class="button button-quiet" href="{{ route('expenses.index') }}">Hapus penyaringan</a>
                @endif
            </div>
        </form>
        <div class="list-summary" aria-live="polite">
            <strong>{{ number_format($expenses->total(), 0, ',', '.') }}</strong>
            {{ ($filters['expense_type'] ?? null) === \App\Models\Expense::TYPE_DIRECTOR_OPERATIONAL ? 'pengeluaran operasional Direktur ditemukan' : 'pengeluaran ditemukan' }}
            @if ($hasFilters)<span>Penyaringan aktif</span>@endif
        </div>
        @if ($expenses->isEmpty())
            <div class="empty-state">
                <span>↗</span>
                <strong>{{ $hasFilters ? 'Tidak ada pengeluaran yang cocok' : 'Belum ada data pengeluaran' }}</strong>
                <p>{{ $hasFilters ? 'Coba ubah kata kunci atau hapus penyaringan untuk melihat data lainnya.' : 'Mulai dengan mencatat pengeluaran pertama.' }}</p>
                @if ($hasFilters)<a class="button button-secondary button-small" href="{{ route('expenses.index') }}">Hapus penyaringan</a>@endif
            </div>
        @else
            <div class="table-wrap mobile-card-table-wrap">
                <table class="mobile-card-table">
                    <thead><tr><th>Tanggal</th><th>Kategori &amp; keterangan</th><th>Unit</th><th>Pengaju</th><th>Jumlah</th><th>Persetujuan</th><th>Pembayaran</th><th>Bukti / tindakan</th></tr></thead>
                    <tbody>
                    @foreach ($expenses as $expense)
                        <tr id="expense-{{ $expense->id }}">
                            <td><span class="mobile-table-label" aria-hidden="true">Tanggal</span>{{ $expense->expense_date->format('d M Y') }}</td>
                            <td class="mobile-card-wide"><span class="mobile-table-label" aria-hidden="true">Rincian</span><strong>{{ $expense->category->name }}</strong><small>{{ $expenseTypes[$expense->expense_type] ?? 'Pengeluaran operasional' }} · {{ $expense->description }}</small>@if ($expense->resubmitted_from_id)<small>Pengajuan ulang · riwayat sebelumnya tersimpan</small>@endif @if ($expense->evidence_missing_reason)<small class="evidence-note">Tanpa bukti: {{ $expense->evidence_missing_reason }}</small>@endif</td>
                            <td><span class="mobile-table-label" aria-hidden="true">Unit</span>{{ $expense->equipment?->code ?? 'Umum' }}</td>
                            <td><span class="mobile-table-label" aria-hidden="true">Pengaju</span>
                                @can('view-operator-history')
                                    @if ($expense->submitter->role === 'operator')
                                        <a class="text-link" href="{{ route('operator-history.show', $expense->submitter) }}">{{ $expense->submitter->name }}</a>
                                    @else
                                        {{ $expense->submitter->name }}
                                    @endif
                                @else
                                    {{ $expense->submitter->name }}
                                @endcan
                            </td>
                            <td class="amount"><span class="mobile-table-label" aria-hidden="true">Jumlah</span>Rp {{ number_format($expense->amount, 0, ',', '.') }}</td>
                            <td><span class="mobile-table-label" aria-hidden="true">Persetujuan</span><span class="badge badge-{{ $expense->status }}">{{ $statuses[$expense->status] }}</span>@if ($expense->review_note)<small class="review-note">{{ $expense->review_note }}</small>@endif</td>
                            <td><span class="mobile-table-label" aria-hidden="true">Pembayaran</span>
                                @if ($expense->planned_payment_method)
                                    <small>Rencana: {{ $expense->plannedPaymentMethodLabel() }}</small>
                                @endif
                                @if ($expense->status === 'approved')
                                    @if ($expense->paid_date)
                                        <span class="badge badge-approved">Sudah dibayar</span>
                                        <small>{{ $expense->paid_date->format('d M Y') }} · {{ $expense->payer?->name ?? 'Pencatat dihapus' }}</small>
                                        @if ($expense->payment_method)<small>{{ $expense->paymentMethodLabel() }}{{ $expense->payment_reference ? ' · '.$expense->payment_reference : '' }}</small>@endif
                                        @if ($expense->payment_evidence_path)
                                            <x-photo-evidence :record="$expense" type="expense_payment" label="pembayaran pengeluaran" />
                                        @else
                                            <small class="evidence-note">Bukti pembayaran transaksi lama belum tersimpan.</small>
                                        @endif
                                    @else
                                        <span class="badge badge-pending">Belum dibayar</span>
                                    @endif
                                @else
                                    <span class="muted">Belum disetujui</span>
                                @endif
                            </td>
                            <td class="mobile-card-actions">
                                <span class="mobile-table-label" aria-hidden="true">Bukti / tindakan</span>
                                <div class="table-actions">
                                    <a class="button button-small button-secondary" href="{{ route('expenses.show', $expense) }}">Detail pengeluaran</a>
                                    @if ($expense->evidence_path)
                                        <x-photo-evidence :record="$expense" type="expense" label="pengeluaran" />
                                    @elseif ($expense->evidence_missing_reason)
                                        <span class="evidence-note">Tanpa foto: {{ $expense->evidence_missing_reason }}</span>
                                    @else
                                        <span class="evidence-note">Bukti transaksi lama belum tersimpan.</span>
                                    @endif
                                    @if ($expense->status === 'pending' && $expense->user_id === auth()->id())
                                        <a class="button button-small button-secondary" href="{{ route('expenses.edit', $expense) }}">Ubah pengajuan</a>
                                    @endif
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
                                    @if ($canPay && $expense->status === 'approved' && $expense->paid_date === null)
                                        <form method="POST" action="{{ route('expenses.payment.store', $expense) }}" enctype="multipart/form-data" class="review-form">
                                            @csrf
                                            <label class="sr-only" for="paid-date-{{ $expense->id }}">Tanggal pembayaran</label>
                                            <input id="paid-date-{{ $expense->id }}" name="paid_date" type="date" max="{{ today()->toDateString() }}" value="{{ today()->toDateString() }}" required>
                                            <label for="payment-method-{{ $expense->id }}">Metode pembayaran</label>
                                            <select id="payment-method-{{ $expense->id }}" name="payment_method" required>
                                                <option value="transfer">Transfer</option>
                                                <option value="cash">Tunai</option>
                                            </select>
                                            <label for="payment-reference-{{ $expense->id }}">Referensi pembayaran (opsional)</label>
                                            <input id="payment-reference-{{ $expense->id }}" name="payment_reference" maxlength="255" placeholder="Nomor transfer atau catatan">
                                            <label for="payment-evidence-{{ $expense->id }}">Bukti pembayaran (foto wajib)</label>
                                            <input id="payment-evidence-{{ $expense->id }}" name="payment_evidence" type="file" accept="image/jpeg,image/png,image/webp" capture="environment" required>
                                            @error('payment_evidence')<small class="field-error">{{ $message }}</small>@enderror
                                            <button class="button button-small button-primary" type="submit">Catat pembayaran</button>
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
