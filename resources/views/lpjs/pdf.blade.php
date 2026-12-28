<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $lpj->lpj_number }}</title>
    <style>
        * { box-sizing: border-box; }
        @page { size: A4 portrait; margin: 12mm; }
        body { margin: 0; background: #fff; color: #1f2933; font-family: DejaVu Sans, Arial, Helvetica, sans-serif; font-size: 10pt; }
        .paper { width: auto; margin: 0; padding: 0; }
        .header { text-align: center; border-bottom: 2px solid #dde4dd; padding-bottom: 14px; }
        .header h1 { margin: 8px 0 4px; font-size: 26px; }
        .header p { margin: 5px 0; color: #66706a; }
        h2 { margin: 20px 0 10px; font-size: 18px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border-bottom: 1px solid #dfe5df; padding: 9px 6px; text-align: left; }
        tr { page-break-inside: avoid; }
        th { background: #f6f8f5; }
        th:last-child, td:last-child { text-align: right; }
        .footer { margin-top: 18px; border-top: 1px solid #dfe5df; padding-top: 10px; color: #66706a; font-size: 11px; text-align: center; }
    </style>
</head>
<body>
    <main class="paper">
        <header class="header">
            <h1>NKM</h1>
            <h1>LAPORAN PERTANGGUNGJAWABAN</h1>
            <p>{{ $lpj->lpj_type === 'daily' ? 'LPJ HARIAN' : 'LPJ BULANAN' }}</p>
            <p>{{ $lpj->lpj_type === 'daily'
                ? $lpj->period_start->translatedFormat('d F Y')
                : $lpj->period_start->translatedFormat('F Y') }}</p>
            <p>{{ $lpj->lpj_number }}</p>
        </header>

        <h2>A. Ringkasan Pengeluaran</h2>
        <table>
            <thead><tr><th>Keterangan</th><th>Nominal</th></tr></thead>
            <tbody>
                @foreach ($groups as $group)
                    <tr><td>{{ $group['category'] }} ({{ $group['count'] }} transaksi)</td><td>Rp {{ number_format($group['total'], 0, ',', '.') }}</td></tr>
                @endforeach
                <tr><th>Total Pengeluaran</th><th>Rp {{ number_format($lpj->total_expense, 0, ',', '.') }}</th></tr>
            </tbody>
        </table>

        <h2>B. Rincian Transaksi</h2>
        <table>
            <thead><tr><th>Tanggal</th><th>Keterangan</th><th>Nominal</th></tr></thead>
            <tbody>
                @foreach ($lpj->expenses as $expense)
                    <tr><td>{{ $expense->expense_date->translatedFormat('d M Y') }}</td><td>{{ $expense->category->name }} · {{ $expense->description }}</td><td>Rp {{ number_format($expense->pivot->expense_amount, 0, ',', '.') }}</td></tr>
                @endforeach
            </tbody>
        </table>

        <h2>C. Lampiran Bukti Pengeluaran</h2>
        <table>
            <thead><tr><th>Nomor pengeluaran</th><th>Bukti pengeluaran</th><th>Bukti pembayaran</th></tr></thead>
            <tbody>
                @foreach ($lpj->expenses as $expense)
                    <tr>
                        <td>{{ $expense->expenseNumber() }}</td>
                        <td>
                            @if ($expense->evidence_path)
                                <a href="{{ route('expenses.evidence', $expense) }}">Buka bukti</a>
                            @else
                                Tidak tersedia
                            @endif
                        </td>
                        <td>
                            @if ($expense->payment_evidence_path)
                                <a href="{{ route('expenses.payment-evidence', $expense) }}">Buka bukti</a>
                            @else
                                Tidak tersedia
                            @endif
                        </td>
                    </tr>
                @endforeach
                <tr><th colspan="2">Jumlah lampiran</th><th>{{ $lpj->expenses->sum(fn ($expense) => (int) filled($expense->evidence_path) + (int) filled($expense->payment_evidence_path)) }}</th></tr>
            </tbody>
        </table>

        <h2>D. Informasi LPJ</h2>
        <table>
            <tbody>
                <tr><td>Jenis</td><td>{{ $lpj->lpj_type === 'daily' ? 'Harian' : 'Bulanan' }}</td></tr>
                <tr><td>Periode</td><td>{{ $lpj->period_start->translatedFormat('d F Y') }} – {{ $lpj->period_end->translatedFormat('d F Y') }}</td></tr>
                <tr><td>Dibuat oleh</td><td>{{ $lpj->creator->name }}</td></tr>
                <tr><td>Status</td><td>{{ \App\Models\Lpj::statuses()[$lpj->status] }}</td></tr>
            </tbody>
        </table>
        <div class="footer">Dokumen otomatis oleh NKM Finance</div>
    </main>
</body>
</html>
