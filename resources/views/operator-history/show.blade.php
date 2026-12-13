@extends('layouts.app')

@section('title', 'Riwayat Manager Lapangan')
@section('heading', 'Riwayat Manager Lapangan')

@section('content')
    <div class="page-intro page-intro-between">
        <div>
            <p class="muted">Riwayat pengeluaran dan dana operasional milik {{ $operator->name }}.</p>
            <a class="text-link" href="{{ route('users.index') }}">Kembali ke daftar pengguna</a>
        </div>
    </div>

    <details class="panel finance-feature-guide" open>
        <summary class="finance-guide-summary">
            <span>
                <strong>Cara memakai Riwayat Manager Lapangan</strong>
                <small>Periksa pengeluaran dan dana milik satu akun tanpa mencampur riwayat operator lain.</small>
            </span>
            <span aria-hidden="true">⌄</span>
        </summary>
        <div class="finance-guide-steps">
            <div>
                <span>1</span>
                <p><strong>Pilih bagian riwayat</strong><small>Gunakan Pengeluaran atau Dana untuk memusatkan pemeriksaan.</small></p>
            </div>
            <div>
                <span>2</span>
                <p><strong>Cocokkan bukti dan status</strong><small>Periksa bukti transaksi, pencairan, LPJ, dan catatan Keuangan.</small></p>
            </div>
            <div>
                <span>3</span>
                <p><strong>Kembali ke pengguna</strong><small>Gunakan tautan atas untuk melihat atau mengelola akun lain.</small></p>
            </div>
        </div>
    </details>

    <section class="panel finance-shortcuts" aria-labelledby="operator-history-shortcuts-heading">
        <div class="panel-heading">
            <div>
                <h3 id="operator-history-shortcuts-heading">Shortcut riwayat</h3>
                <p class="muted">Loncat ke transaksi milik operator yang sedang diperiksa.</p>
            </div>
        </div>
        <div class="finance-shortcut-grid">
            @foreach ([
                'all' => ['label' => 'Semua', 'hint' => 'Pengeluaran dan dana', 'icon' => 'ALL'],
                'expenses' => ['label' => 'Pengeluaran', 'hint' => 'Pengajuan dan pembayaran', 'icon' => 'PG'],
                'funds' => ['label' => 'Dana operasional', 'hint' => 'Pencairan dan LPJ', 'icon' => 'DA'],
            ] as $sectionKey => $item)
                <a class="finance-shortcut {{ $section === $sectionKey ? 'active' : '' }}" href="{{ route('operator-history.show', ['user' => $operator, 'section' => $sectionKey === 'all' ? null : $sectionKey]) }}">
                    <span aria-hidden="true">{{ $item['icon'] }}</span>
                    <span><strong>{{ $item['label'] }}</strong><small>{{ $item['hint'] }}</small></span>
                    <span class="finance-shortcut-count">{{ number_format($historyCounts[$sectionKey], 0, ',', '.') }}</span>
                </a>
            @endforeach
        </div>
    </section>

    @if ($showPayoutAccount)
        <section class="panel compact-panel" aria-labelledby="operator-payout-heading">
            <h2 id="operator-payout-heading">Rekening pencairan</h2>
            <p>{{ $operator->bank_name }} · {{ $operator->bank_account_name }} · {{ $operator->bank_account_number }}</p>
        </section>
    @endif

    @if ($section === 'all' || $section === 'funds')
    <section aria-labelledby="operator-fund-history-heading">
        <div class="section-heading">
            <div>
                <h2 id="operator-fund-history-heading">Permintaan dana operasional</h2>
                <p class="muted">{{ $fundRequests->total() }} catatan</p>
            </div>
        </div>
        <div class="record-list">
            @forelse ($fundRequests as $fundRequest)
                <article class="panel">
                    <div class="record-heading">
                        <div>
                            <h2>{{ $fundRequest->category->name }} · {{ $fundRequest->equipment?->code ?? 'Umum' }}</h2>
                            <p>Diajukan {{ $fundRequest->created_at->translatedFormat('d M Y, H:i') }}</p>
                        </div>
                        <span class="badge {{ in_array($fundRequest->status, ['approved', 'disbursed', 'settled'], true) ? 'badge-approved' : ($fundRequest->status === 'rejected' ? 'badge-rejected' : 'badge-pending') }}">
                            {{ str($fundRequest->status)->replace('_', ' ')->title() }}
                        </span>
                    </div>
                    <p>{{ $fundRequest->purpose }}</p>
                    <div class="order-metrics">
                        <div><span>Diminta</span><strong>Rp {{ number_format($fundRequest->requested_amount, 0, ',', '.') }}</strong></div>
                        @if ($fundRequest->disbursed_amount !== null)
                            <div><span>Dicairkan</span><strong>Rp {{ number_format($fundRequest->disbursed_amount, 0, ',', '.') }}</strong></div>
                        @endif
                        @if ($fundRequest->spent_amount !== null)
                            <div><span>Terpakai</span><strong>Rp {{ number_format($fundRequest->spent_amount, 0, ',', '.') }}</strong></div>
                        @endif
                        @if ($fundRequest->returned_amount !== null)
                            <div><span>Dikembalikan</span><strong>Rp {{ number_format($fundRequest->returned_amount, 0, ',', '.') }}</strong></div>
                        @endif
                    </div>
                    @if ($fundRequest->review_note)<p class="review-note">Catatan Keuangan: {{ $fundRequest->review_note }}</p>@endif
                    @if ($fundRequest->evidence_path)
                        <x-photo-evidence :record="$fundRequest" type="fund_request" label="pertanggungjawaban" />
                    @elseif ($fundRequest->evidence_missing_reason)
                        <p class="evidence-note">Tanpa foto: {{ $fundRequest->evidence_missing_reason }}</p>
                    @endif
                    @if ($fundRequest->disbursement_evidence_path)
                        <x-photo-evidence :record="$fundRequest" type="fund_disbursement" label="pencairan dana" />
                    @elseif (in_array($fundRequest->status, ['disbursed', 'settlement_submitted', 'settled'], true))
                        <p class="evidence-note">Bukti pencairan transaksi lama belum tersimpan.</p>
                    @endif
                    @if ($fundRequest->return_evidence_path)
                        <x-photo-evidence :record="$fundRequest" type="fund_return" label="pengembalian dana" />
                    @elseif ($fundRequest->returned_amount > 0)
                        <p class="evidence-note">Bukti pengembalian transaksi lama belum tersimpan.</p>
                    @endif
                    @if ($fundRequest->settlement_note)<p>Catatan verifikasi: {{ $fundRequest->settlement_note }}</p>@endif
                </article>
            @empty
                <div class="panel empty-state"><strong>Belum ada permintaan dana</strong></div>
            @endforelse
        </div>
        <div class="pagination-wrap">{{ $fundRequests->links() }}</div>
    </section>

    @endif

    @if ($section === 'all' || $section === 'expenses')
    <section aria-labelledby="operator-expense-history-heading">
        <div class="section-heading">
            <div>
                <h2 id="operator-expense-history-heading">Pengeluaran dan penggantian biaya</h2>
                <p class="muted">{{ $expenses->total() }} catatan</p>
            </div>
        </div>
        <div class="record-list">
            @forelse ($expenses as $expense)
                <article class="panel">
                    <div class="record-heading">
                        <div>
                            <h2>{{ $expense->category->name }} · {{ $expense->equipment?->code ?? 'Umum' }}</h2>
                            <p>{{ $expense->expense_date->translatedFormat('d M Y') }}</p>
                        </div>
                        <span class="badge {{ $expense->status === 'approved' ? 'badge-approved' : ($expense->status === 'rejected' ? 'badge-rejected' : 'badge-pending') }}">
                            {{ ['pending' => 'Menunggu persetujuan', 'approved' => 'Disetujui', 'rejected' => 'Ditolak'][$expense->status] }}
                        </span>
                    </div>
                    <p>{{ $expense->description }}</p>
                    <p><strong>Rp {{ number_format($expense->amount, 0, ',', '.') }}</strong></p>
                    @if ($expense->evidence_path)
                        <x-photo-evidence :record="$expense" type="expense" label="pengeluaran" />
                    @elseif ($expense->evidence_missing_reason)
                        <p class="evidence-note">Tanpa foto: {{ $expense->evidence_missing_reason }}</p>
                    @else
                        <p class="evidence-note">Bukti transaksi lama belum tersimpan.</p>
                    @endif
                    @if ($expense->review_note)<p class="review-note">Catatan Keuangan: {{ $expense->review_note }}</p>@endif
                    @if ($expense->paid_date)
                        <p class="muted">Dibayar {{ $expense->paid_date->translatedFormat('d M Y') }}</p>
                        @if ($expense->payment_evidence_path)
                            <x-photo-evidence :record="$expense" type="expense_payment" label="pembayaran pengeluaran" />
                        @else
                            <p class="evidence-note">Bukti pembayaran transaksi lama belum tersimpan.</p>
                        @endif
                    @endif
                </article>
            @empty
                <div class="panel empty-state"><strong>Belum ada pengeluaran</strong></div>
            @endforelse
        </div>
        <div class="pagination-wrap">{{ $expenses->links() }}</div>
    </section>
    @endif
@endsection
