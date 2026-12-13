@extends('layouts.app')

@section('title', 'Buku Kas')
@section('heading', 'Buku Kas')

@section('content')
    <div class="page-intro page-intro-between">
        <p class="muted">Pusat mutasi kas dan bank. Shortcut mengikuti periode yang dipilih, sehingga hasil, jumlah, dan unduhan selalu konsisten.</p>
        <div class="report-downloads">
            <a class="button button-primary" href="{{ route('reports.ledger.export', ['period' => $period, 'month' => $month, 'week_start' => $weekStart, 'ledger_view' => $ledgerView]) }}">↓ Unduh mutasi CSV</a>
        </div>
    </div>

    <details class="panel ledger-guide">
        <summary class="ledger-guide-summary">
            <span>
                <strong>Cara memakai Buku Kas</strong>
                <small>Ringkas: pilih shortcut, periksa mutasi, lalu rekonsiliasi.</small>
            </span>
            <span aria-hidden="true">⌄</span>
        </summary>
        <div class="ledger-guide-steps">
            <div class="ledger-guide-step">
                <span>1</span>
                <div><strong>Pilih shortcut</strong><small>Hari ini, tunai, bank, belum direkonsiliasi, atau butuh bukti.</small></div>
            </div>
            <div class="ledger-guide-step">
                <span>2</span>
                <div><strong>Periksa mutasi</strong><small>Cocokkan tanggal, metode, nominal, pihak, dan bukti.</small></div>
            </div>
            <div class="ledger-guide-step">
                <span>3</span>
                <div><strong>Tandai rekonsiliasi</strong><small>Catat siapa yang memeriksa dan kapan pengecekan dilakukan.</small></div>
            </div>
        </div>
    </details>

    <section class="panel ledger-shortcuts" aria-labelledby="ledger-shortcuts-heading">
        <div class="panel-heading">
            <div>
                <h3 id="ledger-shortcuts-heading">Shortcut cepat</h3>
                <p class="muted">Nominal dan jumlah transaksi mengikuti periode aktif.</p>
            </div>
            @if ($ledgerView)
                <a class="button button-quiet button-small" href="{{ route('reports.ledger', ['period' => $period, 'month' => $month, 'week_start' => $weekStart]) }}">Tampilkan semua</a>
            @endif
        </div>
        <div class="ledger-shortcut-grid">
            @foreach ([
                'today' => ['label' => 'Hari ini', 'hint' => 'Mutasi pada tanggal hari ini', 'icon' => '◷'],
                'cash' => ['label' => 'Tunai', 'hint' => 'Pemasukan atau pengeluaran tunai', 'icon' => 'Rp'],
                'bank' => ['label' => 'Bank / Transfer', 'hint' => 'Mutasi melalui transfer', 'icon' => '↗'],
                'unreconciled' => ['label' => 'Belum direkonsiliasi', 'hint' => 'Perlu ditandai setelah dicek', 'icon' => '✓'],
                'missing_evidence' => ['label' => 'Butuh bukti', 'hint' => 'Mutasi tanpa bukti tersimpan', 'icon' => '!'],
            ] as $view => $shortcut)
                <a class="ledger-shortcut {{ $ledgerView === $view ? 'active' : '' }}" href="{{ route('reports.ledger', ['period' => $period, 'month' => $month, 'week_start' => $weekStart, 'ledger_view' => $view]) }}" @if ($ledgerView === $view) aria-current="page" @endif>
                    <span class="ledger-shortcut-icon" aria-hidden="true">{{ $shortcut['icon'] }}</span>
                    <span>
                        <strong>{{ $shortcut['label'] }}</strong>
                        <small>{{ $shortcut['hint'] }}</small>
                    </span>
                    <span class="ledger-shortcut-meta">
                        <strong>Rp {{ number_format($ledgerShortcuts[$view]['amount'], 0, ',', '.') }}</strong>
                        <small>{{ number_format($ledgerShortcuts[$view]['count'], 0, ',', '.') }} transaksi</small>
                    </span>
                </a>
            @endforeach
        </div>
    </section>

    <section class="panel report-filter">
        <div class="period-filter-grid">
            <form method="GET" action="{{ route('reports.ledger') }}" class="filter-row">
                <input type="hidden" name="period" value="month">
                @if ($ledgerView)<input type="hidden" name="ledger_view" value="{{ $ledgerView }}">@endif
                <label for="month">Periode bulanan</label>
                <input id="month" name="month" type="month" value="{{ $month }}" required>
                <button class="button button-secondary button-small" type="submit">Tampilkan</button>
            </form>
            <form method="GET" action="{{ route('reports.ledger') }}" class="filter-row">
                <input type="hidden" name="period" value="week">
                @if ($ledgerView)<input type="hidden" name="ledger_view" value="{{ $ledgerView }}">@endif
                <label for="week_start">Periode mingguan</label>
                <input id="week_start" name="week_start" type="date" value="{{ $weekStart }}" required>
                <button class="button button-secondary button-small" type="submit">Tampilkan</button>
            </form>
        </div>
        <p class="form-hint">Periode aktif: {{ \Carbon\Carbon::parse($startDate)->translatedFormat('d M Y') }} – {{ \Carbon\Carbon::parse($endDate)->translatedFormat('d M Y') }}.</p>
    </section>

    <section class="stat-grid report-stats ledger-balance">
        <article class="stat-card">
            <div class="stat-icon icon-blue">↙</div>
            <div class="stat-label">Saldo awal</div>
            <div class="stat-value">Rp {{ number_format($openingBalance, 0, ',', '.') }}</div>
            <div class="stat-note">Saldo sebelum periode aktif</div>
        </article>
        <article class="stat-card">
            <div class="stat-icon icon-green">+</div>
            <div class="stat-label">Pemasukan periode</div>
            <div class="stat-value">Rp {{ number_format($periodIncoming, 0, ',', '.') }}</div>
            <div class="stat-note">Pembayaran pelanggan, pemasukan lain, dan pengembalian dana</div>
        </article>
        <article class="stat-card">
            <div class="stat-icon icon-amber">−</div>
            <div class="stat-label">Pengeluaran periode</div>
            <div class="stat-value">Rp {{ number_format($periodOutgoing, 0, ',', '.') }}</div>
            <div class="stat-note">Pengeluaran dibayar, pencairan dana, dan gaji</div>
        </article>
        <article class="stat-card">
            <div class="stat-icon icon-green">=</div>
            <div class="stat-label">Saldo akhir</div>
            <div class="stat-value">Rp {{ number_format($closingBalance, 0, ',', '.') }}</div>
            <div class="stat-note">Saldo awal + pemasukan − pengeluaran</div>
        </article>
    </section>

    <section class="panel ledger-transactions">
        <div class="panel-heading">
            <div>
                <h3>
                    @if ($ledgerView === 'today') Mutasi hari ini
                    @elseif ($ledgerView === 'cash') Mutasi tunai
                    @elseif ($ledgerView === 'bank') Mutasi bank / transfer
                    @elseif ($ledgerView === 'unreconciled') Belum direkonsiliasi
                    @elseif ($ledgerView === 'missing_evidence') Mutasi butuh bukti
                    @else Semua mutasi
                    @endif
                </h3>
                <p class="muted">{{ number_format($ledgerEntries->total(), 0, ',', '.') }} transaksi ditemukan.</p>
            </div>
        </div>
        @if ($ledgerEntries->isEmpty())
            <div class="empty-state">
                <span>▤</span>
                <strong>Belum ada mutasi untuk pilihan ini</strong>
                <p>Gunakan “Tampilkan semua” atau pilih periode lain.</p>
            </div>
        @else
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Tanggal</th><th>Mutasi</th><th>Metode</th><th>Bukti</th><th>Status rekonsiliasi</th><th>Jumlah</th></tr></thead>
                    <tbody>
                    @foreach ($ledgerEntries as $entry)
                        <tr>
                            <td>{{ $entry['date']->translatedFormat('d M Y') }}</td>
                            <td><strong>{{ $entry['description'] }}</strong><small>{{ $entry['party'] }}</small><small>{{ $entry['recorded_by'] ? 'Dicatat oleh '.$entry['recorded_by'] : 'Pencatat tidak tersedia' }}</small></td>
                            <td>{{ $entry['method'] ?? 'Belum dicatat' }}</td>
                            <td>
                                @if ($entry['evidence_path'])
                                    <span class="badge badge-approved">Bukti tersedia</span>
                                @else
                                    <span class="evidence-note">Bukti belum tersimpan</span>
                                @endif
                            </td>
                            <td>
                                @if ($entry['reconciled_at'])
                                    <span class="badge badge-approved">Sudah direkonsiliasi</span>
                                    <small>{{ $entry['reconciled_at']->translatedFormat('d M Y, H:i') }} · {{ $entry['reconciled_by'] ?? 'Keuangan' }}</small>
                                @else
                                    <span class="badge badge-pending">Belum direkonsiliasi</span>
                                    <form method="POST" action="{{ route('reports.ledger.reconcile') }}" class="ledger-reconcile-form">
                                        @csrf
                                        <input type="hidden" name="transaction_type" value="{{ $entry['transaction_type'] }}">
                                        <input type="hidden" name="transaction_id" value="{{ $entry['transaction_id'] }}">
                                        <label for="ledger-note-{{ $entry['key'] }}">Catatan pemeriksaan</label>
                                        <input id="ledger-note-{{ $entry['key'] }}" name="note" maxlength="1000" placeholder="Opsional">
                                        <button class="button button-small button-primary" type="submit">Tandai sudah dicek</button>
                                    </form>
                                @endif
                            </td>
                            <td class="amount">
                                <span class="badge {{ $entry['direction'] === 'incoming' ? 'badge-approved' : 'badge-rejected' }}">{{ $entry['direction'] === 'incoming' ? 'Masuk' : 'Keluar' }}</span>
                                <strong>Rp {{ number_format($entry['amount'], 0, ',', '.') }}</strong>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="pagination-wrap">{{ $ledgerEntries->links() }}</div>
        @endif
    </section>
@endsection
