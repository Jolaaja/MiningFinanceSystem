<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Laporan Keuangan NKM</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; background: #eef1ed; color: #1f2933; font-family: Arial, Helvetica, sans-serif; }
        .toolbar { position: sticky; top: 0; z-index: 10; display: flex; justify-content: space-between; align-items: center; padding: 12px 16px; background: #fff; border-bottom: 1px solid #dce2dc; }
        .toolbar strong { font-size: 14px; }
        .toolbar button { border: 0; border-radius: 10px; padding: 10px 16px; background: #203e39; color: #fff; font-weight: 700; cursor: pointer; }
        .paper { width: 210mm; min-height: 297mm; margin: 16px auto; padding: 16mm; background: #fff; box-shadow: 0 8px 30px rgba(31,41,51,.12); }
        .header { text-align: center; border-bottom: 2px solid #dfe5df; padding-bottom: 14px; }
        .header .mark { display: inline-grid; place-items: center; width: 46px; height: 46px; margin-bottom: 6px; border: 2px solid #203e39; border-radius: 50%; font-size: 20px; font-weight: 800; }
        .header h1 { margin: 4px 0; font-size: 25px; }
        .header p { margin: 4px 0; color: #66706a; font-size: 13px; }
        h2 { margin: 22px 0 10px; font-size: 18px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border-bottom: 1px solid #dfe5df; padding: 9px 6px; text-align: left; }
        th { background: #f6f8f5; }
        th:last-child, td:last-child { text-align: right; }
        .summary td:last-child { font-weight: 800; }
        .income { color: #16843d; }
        .expense { color: #b42318; }
        .closing { font-size: 20px; }
        .notes { margin-top: 18px; color: #66706a; font-size: 12px; line-height: 1.55; }
        .footer { margin-top: 22px; border-top: 1px solid #dfe5df; padding-top: 10px; color: #66706a; font-size: 11px; text-align: center; }
        @media (max-width: 800px) {
            .paper { width: 100%; min-height: 0; margin: 0; padding: 18px; box-shadow: none; }
            .toolbar { position: static; }
        }
        @media print {
            @page { size: A4 portrait; margin: 12mm; }
            body { background: #fff; }
            .toolbar { display: none; }
            .paper { width: auto; min-height: 0; margin: 0; padding: 0; box-shadow: none; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <strong>Preview Dokumen PDF</strong>
        <button type="button" onclick="window.print()">Unduh / Simpan PDF</button>
    </div>
    <main class="paper">
        <header class="header">
            <div class="mark">NKM</div>
            <h1>LAPORAN KEUANGAN</h1>
            <p>Periode {{ \Carbon\Carbon::parse($startDate)->translatedFormat('d M Y') }} – {{ \Carbon\Carbon::parse($endDate)->translatedFormat('d M Y') }}</p>
        </header>

        <h2>A. RINGKASAN KEUANGAN</h2>
        <table class="summary">
            <tbody>
                <tr><td>Saldo awal</td><td>Rp {{ number_format($openingBalance, 0, ',', '.') }}</td></tr>
                <tr><td>Total pemasukan</td><td class="income">Rp {{ number_format($incomeTotal, 0, ',', '.') }}</td></tr>
                <tr><td>Total pengeluaran</td><td class="expense">Rp {{ number_format($expenseTotal, 0, ',', '.') }}</td></tr>
                <tr><td>Saldo akhir</td><td class="income closing">Rp {{ number_format($closingBalance, 0, ',', '.') }}</td></tr>
            </tbody>
        </table>

        <h2>B. RINCIAN PEMASUKAN</h2>
        <table>
            <thead><tr><th>Sumber pemasukan</th><th>Nominal</th></tr></thead>
            <tbody>
                @foreach ($operationalIncomeDetails as $detail)
                    <tr><td>{{ $detail['label'] }} <small>({{ $detail['count'] }} unit)</small></td><td>Rp {{ number_format($detail['amount'], 0, ',', '.') }}</td></tr>
                @endforeach
                @if ($approvedRevenueTotal > 0)
                    <tr><td>Pendapatan pesanan terverifikasi</td><td>Rp {{ number_format($approvedRevenueTotal, 0, ',', '.') }}</td></tr>
                @endif
                @if ($otherIncomeTotal > 0)
                    <tr><td>Pemasukan lain disetujui</td><td>Rp {{ number_format($otherIncomeTotal, 0, ',', '.') }}</td></tr>
                @endif
                <tr><th>Total pemasukan</th><th>Rp {{ number_format($incomeTotal, 0, ',', '.') }}</th></tr>
            </tbody>
        </table>

        <h2>C. RINCIAN PENGELUARAN</h2>
        <table>
            <thead><tr><th>Kategori pengeluaran</th><th>Nominal</th></tr></thead>
            <tbody>
                @forelse ($expenseDetails as $detail)
                    <tr><td>{{ $detail->category->name }}</td><td>Rp {{ number_format($detail->total, 0, ',', '.') }}</td></tr>
                @empty
                    <tr><td>Tidak ada pengeluaran disetujui</td><td>Rp 0</td></tr>
                @endforelse
                <tr><th>Total pengeluaran</th><th>Rp {{ number_format($expenseTotal, 0, ',', '.') }}</th></tr>
            </tbody>
        </table>

        <h2>D. POSISI SALDO</h2>
        <table>
            <tbody>
                <tr><td>Saldo awal periode</td><td>Rp {{ number_format($openingBalance, 0, ',', '.') }}</td></tr>
                <tr><td>Tambah pemasukan</td><td>Rp {{ number_format($incomeTotal, 0, ',', '.') }}</td></tr>
                <tr><td>Kurang pengeluaran</td><td>Rp {{ number_format($expenseTotal, 0, ',', '.') }}</td></tr>
                <tr><th>Saldo akhir periode</th><th>Rp {{ number_format($closingBalance, 0, ',', '.') }}</th></tr>
            </tbody>
        </table>

        <div class="notes">
            <strong>Keterangan:</strong>
            <ul>
                <li>Data pemasukan dan pengeluaran diambil otomatis dari transaksi yang tersedia pada aplikasi.</li>
                <li>Invoice yang belum dibayar tidak dihitung sebagai penerimaan kas.</li>
                <li>Pengeluaran yang belum disetujui tidak dihitung sebagai pengeluaran realisasi.</li>
                <li>Saldo akhir merupakan gabungan saldo tunai dan rekening bank berdasarkan mutasi yang telah diterima dan dibayarkan.</li>
            </ul>
        </div>
        <div class="footer">Dokumen otomatis oleh NKM Finance</div>
    </main>
</body>
</html>
