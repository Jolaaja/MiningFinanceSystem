@extends('layouts.app')

@section('title', 'Pemasukan lainnya')
@section('heading', 'Pemasukan lainnya')

@section('content')
    <div class="page-intro page-intro-between">
        <p class="muted">Catat penerimaan di luar pesanan pelanggan. Pemasukan baru masuk ke laporan kas setelah disetujui Keuangan.</p>
        @if ($canSubmit)
            <a class="button button-primary" href="{{ route('other-incomes.create') }}">＋ Catat pemasukan</a>
        @endif
    </div>

    <details class="panel finance-feature-guide" open>
        <summary class="finance-guide-summary">
            <span>
                <strong>Cara memakai Pemasukan lainnya</strong>
                <small>Catat penerimaan di luar pesanan, lalu tunggu atau lakukan tinjauan Keuangan.</small>
            </span>
            <span aria-hidden="true">⌄</span>
        </summary>
        <div class="finance-guide-steps">
            <div>
                <span>1</span>
                <p><strong>Catat pemasukan</strong><small>Isi jenis, sumber, pihak penerima, tanggal, jumlah, dan bukti foto.</small></p>
            </div>
            <div>
                <span>2</span>
                <p><strong>Periksa status</strong><small>Pemasukan menunggu tinjauan sebelum masuk laporan kas.</small></p>
            </div>
            <div>
                <span>3</span>
                <p><strong>Ikuti keputusan</strong><small>Jika ditolak, buat catatan baru dan sebutkan nomor PM sebelumnya.</small></p>
            </div>
        </div>
    </details>

    <section class="panel finance-shortcuts" aria-labelledby="other-income-shortcuts-heading">
        <div class="panel-heading">
            <div>
                <h3 id="other-income-shortcuts-heading">Shortcut pemasukan lainnya</h3>
                <p class="muted">Buka catatan berdasarkan status pemeriksaan.</p>
            </div>
        </div>
        <div class="finance-shortcut-grid">
            @foreach ([
                'all' => ['label' => 'Semua', 'hint' => 'Seluruh pemasukan lain', 'icon' => 'ALL'],
                'pending' => ['label' => 'Menunggu tinjauan', 'hint' => 'Belum disetujui atau ditolak', 'icon' => '◷'],
                'approved' => ['label' => 'Disetujui', 'hint' => 'Sudah masuk laporan kas', 'icon' => '✓'],
                'rejected' => ['label' => 'Ditolak', 'hint' => 'Perlu catatan baru', 'icon' => '×'],
            ] as $status => $item)
                <a class="finance-shortcut {{ ($filters['status'] ?? null) === $status || ($status === 'all' && ! isset($filters['status'])) ? 'active' : '' }}" href="{{ route('other-incomes.index', ['status' => $status === 'all' ? null : $status, 'q' => $filters['q'] ?? null]) }}">
                    <span aria-hidden="true">{{ $item['icon'] }}</span>
                    <span><strong>{{ $item['label'] }}</strong><small>{{ $item['hint'] }}</small></span>
                    <span class="finance-shortcut-count">{{ number_format($statusCounts[$status], 0, ',', '.') }}</span>
                </a>
            @endforeach
        </div>
    </section>

    <section class="panel report-filter">
        <form method="GET" action="{{ route('other-incomes.index') }}" class="filter-row" role="search" aria-label="Cari dan saring pemasukan lainnya">
            <div class="field filter-search">
                <label for="income-search">Cari pemasukan</label>
                <input id="income-search" name="q" type="search" value="{{ $filters['q'] ?? '' }}" maxlength="100" placeholder="Nomor PM-000001, sumber, penerima, keterangan, atau pengaju">
            </div>
            <div class="field">
                <label for="income-status">Status</label>
                <select id="income-status" name="status">
                    <option value="">Semua status</option>
                    @foreach ($statuses as $value => $label)
                        <option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="filter-actions">
                <button class="button button-primary" type="submit">Terapkan penyaringan</button>
                @if ($hasFilters)
                    <a class="button button-quiet" href="{{ route('other-incomes.index') }}">Hapus penyaringan</a>
                @endif
            </div>
        </form>
    </section>

    <section class="panel">
        @if ($incomes->isEmpty())
            <div class="empty-state">
                @if ($hasFilters)
                    <span>⌕</span>
                    <strong>Tidak ada pemasukan yang cocok</strong>
                    <p>Coba ubah kata pencarian atau status, lalu terapkan penyaringan lagi.</p>
                    <a class="button button-quiet" href="{{ route('other-incomes.index') }}">Hapus penyaringan</a>
                @else
                    <span>↗</span>
                    <strong>Belum ada pemasukan lain</strong>
                    <p>Penerimaan yang bukan pembayaran pesanan akan tercatat di sini setelah diajukan.</p>
                    @if ($canSubmit)
                        <a class="button button-primary" href="{{ route('other-incomes.create') }}">Catat pemasukan pertama</a>
                    @endif
                @endif
            </div>
        @else
            <div class="table-wrap mobile-card-table-wrap">
                <table class="mobile-card-table">
                    <thead><tr><th>Tanggal</th><th>Jenis &amp; keterangan</th><th>Diterima dari</th><th>Jumlah</th><th>Status</th><th>Bukti / tindakan</th></tr></thead>
                    <tbody>
                    @foreach ($incomes as $income)
                        <tr id="other-income-{{ $income->id }}">
                            <td><span class="mobile-table-label" aria-hidden="true">Tanggal</span>{{ $income->income_date->translatedFormat('d M Y') }}<small>{{ $income->incomeNumber() }}</small></td>
                            <td class="mobile-card-wide"><span class="mobile-table-label" aria-hidden="true">Rincian</span><strong>{{ $incomeTypes[$income->income_type] ?? $income->income_type }}</strong><small>{{ $income->source }}</small><small>{{ $income->description }}</small></td>
                            <td><span class="mobile-table-label" aria-hidden="true">Diterima dari</span>{{ $income->received_from ?: 'Tidak dicatat' }}<small>Diajukan {{ $income->submitter?->name ?? 'akun dihapus' }}</small></td>
                            <td class="amount"><span class="mobile-table-label" aria-hidden="true">Jumlah</span>Rp {{ number_format($income->amount, 0, ',', '.') }}</td>
                            <td>
                                <span class="mobile-table-label" aria-hidden="true">Status</span>
                                <span class="badge badge-{{ $income->status }}">{{ $statuses[$income->status] }}</span>
                                @if ($income->review_note)<small class="review-note">{{ $income->review_note }}</small>@endif
                                @if ($income->reviewer)<small>Ditinjau {{ $income->reviewer->name }}</small>@endif
                            </td>
                            <td class="mobile-card-actions">
                                <span class="mobile-table-label" aria-hidden="true">Bukti / tindakan</span>
                                <x-photo-evidence :record="$income" type="other_income" label="pemasukan lain" />
                                @if ($canReview && $income->status === \App\Models\OtherIncome::STATUS_PENDING)
                                    <form method="POST" action="{{ route('other-incomes.review', $income) }}" class="review-form">
                                        @csrf
                                        <label class="sr-only" for="income-review-note-{{ $income->id }}">Catatan penolakan (wajib jika menolak)</label>
                                        <input id="income-review-note-{{ $income->id }}" name="review_note" maxlength="1000" placeholder="Catatan penolakan (wajib jika menolak)">
                                        <button class="button button-small button-primary" name="status" value="approved">Setujui</button>
                                        <button class="button button-small button-danger" name="status" value="rejected">Tolak</button>
                                    </form>
                                @elseif ($income->status === \App\Models\OtherIncome::STATUS_REJECTED && $canSubmit)
                                    <small class="evidence-note">Jika mengajukan koreksi, buat catatan baru dan sebutkan {{ $income->incomeNumber() }} pada keterangannya.</small>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="pagination-wrap">{{ $incomes->links() }}</div>
        @endif
    </section>
@endsection
