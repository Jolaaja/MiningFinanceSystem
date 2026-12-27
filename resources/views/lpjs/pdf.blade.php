<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $lpj->lpj_number }}</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; background: #edf0eb; color: #1f2933; font-family: Arial, Helvetica, sans-serif; }
        .toolbar { position: sticky; top: 0; z-index: 10; display: flex; justify-content: space-between; align-items: center; padding: 12px 16px; background: #fff; border-bottom: 1px solid #dce2dc; }
        .toolbar button { border: 0; border-radius: 10px; padding: 10px 16px; background: #203e39; color: #fff; font-weight: 700; cursor: pointer; }
        .paper { width: 210mm; min-height: 297mm; margin: 16px auto; padding: 15mm; background: #fff; box-shadow: 0 8px 30px rgba(31,41,51,.12); }
        .header { text-align: center; border-bottom: 2px solid #dde4dd; padding-bottom: 14px; }
        .header h1 { margin: 8px 0 4px; font-size: 26px; }
        .header p { margin: 5px 0; color: #66706a; }
        h2 { margin: 20px 0 10px; font-size: 18px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border-bottom: 1px solid #dfe5df; padding: 9px 6px; text-align: left; }
        th { background: #f6f8f5; }
        th:last-child, td:last-child { text-align: right; }
        .badge { display: inline-block; border-radius: 999px; padding: 5px 10px; font-size: 12px; font-weight: 700; background: #eef6ef; color: #16843d; }
        .footer { margin-top: 18px; border-top: 1px solid #dfe5df; padding-top: 10px; color: #66706a; font-size: 11px; text-align: center; }
        @media (max-width: 800px) { .toolbar { position: static; } .paper { width: 100%; min-height: 0; margin: 0; padding: 18px; box-shadow: none; } }
        @media print { @page { size: A4 portrait; margin: 12mm; } body { background: #fff; } .toolbar { display: none; } .paper { width: auto; min-height: 0; margin: 0; padding: 0; box-shadow: none; } }
    </style>
</head>
<body>
    <div class="toolbar"><strong>Preview LPJ</strong><button type="button" onclick="window.print()">Unduh / Simpan PDF</button></div>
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
            <tbody>
                <tr><td>Jumlah bukti pengeluaran atau pembayaran tersedia</td><td>{{ $lpj->expenses->filter(fn ($expense) => $expense->evidence_path || $expense->payment_evidence_path)->count() }} lampiran</td></tr>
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
