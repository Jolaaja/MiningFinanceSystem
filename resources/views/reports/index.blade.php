@extends('layouts.app')

@section('title', $section === 'ledger' ? 'Buku Kas' : 'Laporan Keuangan')
@section('heading', $section === 'ledger' ? 'Buku Kas' : 'Laporan Keuangan')

@section('content')
    <div class="page-intro page-intro-between">
        <p class="muted">Laporan bulanan mengurangi Selisih Usaha dengan beban gaji bruto berdasarkan bulan payroll (gaji pokok + penghasilan tambahan, tanpa mengurangi potongan; tetap dihitung meski belum dibayar). Laporan mingguan tidak memasukkan gaji.</p>
        <div class="report-downloads">
            <a class="button button-primary" href="{{ route('reports.pdf-preview', ['period' => $period, 'month' => $month, 'week_start' => $weekStart, 'date_from' => $period === 'custom' ? $startDate : null, 'date_to' => $period === 'custom' ? $endDate : null]) }}" target="_blank" rel="noopener">↓ Unduh PDF Laporan</a>
            <a class="button button-primary" href="{{ route('reports.export', ['period' => $period, 'month' => $month, 'week_start' => $weekStart]) }}">↓ CSV biaya operasional</a>
            <a class="button button-secondary" href="{{ route('reports.income.export', ['period' => $period, 'month' => $month, 'week_start' => $weekStart]) }}">↓ CSV pemasukan &amp; pembayaran</a>
            <a class="button button-secondary" href="{{ route('reports.fund-requests.export', ['period' => $period, 'month' => $month, 'week_start' => $weekStart]) }}">↓ CSV aktivitas Dana Operasional</a>
        </div>
    </div>

    <details class="panel finance-feature-guide" open>
        <summary class="finance-guide-summary">
            <span>
                <strong>Cara memakai Laporan Keuangan</strong>
                <small>Mulai dari ringkasan, pilih periode, lalu buka rincian yang dibutuhkan.</small>
            </span>
            <span aria-hidden="true">⌄</span>
        </summary>
        <div class="finance-guide-steps">
            <div>
                <span>1</span>
                <p><strong>Pilih periode</strong><small>Gunakan laporan bulanan atau mingguan sesuai kebutuhan.</small></p>
            </div>
            <div>
                <span>2</span>
                <p><strong>Baca ringkasan</strong><small>Cocokkan pendapatan, pengeluaran, gaji, uang masuk, dan Selisih Usaha.</small></p>
            </div>
            <div>
                <span>3</span>
                <p><strong>Buka rincian atau unduh</strong><small>Gunakan shortcut untuk loncat ke bagian, lalu unduh CSV yang sesuai.</small></p>
            </div>
        </div>
    </details>

    <section class="panel finance-shortcuts" aria-labelledby="report-shortcuts-heading">
        <div class="panel-heading">
            <div>
                <h3 id="report-shortcuts-heading">Shortcut laporan</h3>
                <p class="muted">Loncat langsung ke bagian laporan yang ingin diperiksa.</p>
            </div>
        </div>
        <div class="finance-shortcut-grid finance-shortcut-grid-wide">
            <a class="finance-shortcut" href="#report-summary">
                <span aria-hidden="true">Σ</span>
                <span><strong>Ringkasan usaha</strong><small>Pendapatan, biaya, gaji, dan Selisih Usaha</small></span>
                <span aria-hidden="true">›</span>
            </a>
            <a class="finance-shortcut" href="#report-income">
                <span aria-hidden="true">+</span>
                <span><strong>Pemasukan</strong><small>Perjalanan, pembayaran, dan pemasukan lain</small></span>
                <span aria-hidden="true">›</span>
            </a>
            <a class="finance-shortcut" href="#report-expenses">
                <span aria-hidden="true">−</span>
                <span><strong>Pengeluaran</strong><small>Biaya operasional dan daftar transaksi</small></span>
                <span aria-hidden="true">›</span>
            </a>
            <a class="finance-shortcut" href="#report-fund">
                <span aria-hidden="true">LPJ</span>
                <span><strong>Dana Operasional</strong><small>Pencairan, pemakaian, dan pengembalian</small></span>
                <span aria-hidden="true">›</span>
            </a>
            <a class="finance-shortcut" href="#report-details">
                <span aria-hidden="true">↕</span>
                <span><strong>Rincian transaksi</strong><small>Daftar perjalanan, pembayaran, dan pengeluaran</small></span>
                <span aria-hidden="true">›</span>
            </a>
            <a class="finance-shortcut" href="{{ route('reports.ledger') }}">
                <span aria-hidden="true">BK</span>
                <span><strong>Buku Kas</strong><small>Buka mutasi kas dan bank secara terpisah</small></span>
                <span aria-hidden="true">›</span>
            </a>
        </div>
    </section>

    <section class="panel report-filter">
        <div class="period-filter-grid">
            <form method="GET" action="{{ route('reports.index') }}" class="filter-row">
                <input type="hidden" name="period" value="month">
                <label for="month">Laporan bulanan</label>
                <input id="month" name="month" type="month" value="{{ $month }}" required>
                <button class="button button-secondary button-small" type="submit">Tampilkan</button>
            </form>
            <form method="GET" action="{{ route('reports.index') }}" class="filter-row">
                <input type="hidden" name="period" value="week">
                <label for="week_start">Laporan mingguan</label>
                <input id="week_start" name="week_start" type="date" value="{{ $weekStart }}" required>
                <button class="button button-secondary button-small" type="submit">Tampilkan</button>
            </form>
            <form method="GET" action="{{ route('reports.index') }}" class="filter-row">
                <input type="hidden" name="period" value="custom">
                <label for="report-date-from">Periode khusus</label>
                <input id="report-date-from" name="date_from" type="date" value="{{ $period === 'custom' ? $startDate : '' }}" required>
                <input id="report-date-to" name="date_to" type="date" value="{{ $period === 'custom' ? $endDate : '' }}" required>
                <button class="button button-secondary button-small" type="submit">Tampilkan</button>
            </form>
        </div>
        <p class="form-hint">Periode yang dipilih: {{ \Carbon\Carbon::parse($startDate)->translatedFormat('d M Y') }} – {{ \Carbon\Carbon::parse($endDate)->translatedFormat('d M Y') }}.</p>
    </section>

    @can('review-finance')
        <section class="panel report-filter">
            <div class="panel-heading">
                <div>
                    <h3>Saldo awal sebelum sistem digunakan</h3>
                    <p class="muted">Isi saldo kas dan bank pada tanggal mulai. Laporan berikutnya menghitung saldo awal dari nilai ini dan mutasi setelahnya.</p>
                </div>
            </div>
            <form method="POST" action="{{ route('reports.opening-balance.update') }}" class="filter-row">
                @csrf
                @method('PUT')
                <label for="opening_balance">Saldo awal (Rp)</label>
                <input id="opening_balance" name="opening_balance" type="number" min="0" step="1" value="{{ old('opening_balance', $financialSetting?->opening_balance) }}" required>
                <label for="effective_date">Tanggal mulai berlaku</label>
                <input id="effective_date" name="effective_date" type="date" value="{{ old('effective_date', $financialSetting?->effective_date?->format('Y-m-d')) }}" required>
                <button class="button button-secondary button-small" type="submit">Simpan saldo awal</button>
            </form>
        </section>
    @endcan

    <section class="stat-grid report-stats" id="report-summary">
        <article class="stat-card">
            <div class="stat-icon icon-blue">↙</div>
            <div class="stat-label">Saldo awal</div>
            <div class="stat-value">Rp {{ number_format($openingBalance, 0, ',', '.') }}</div>
            <div class="stat-note">Saldo sebelum periode</div>
        </article>
        <article class="stat-card">
            <div class="stat-icon icon-green">+</div>
            <div class="stat-label">Penerimaan kas</div>
            <div class="stat-value">Rp {{ number_format($cashIncomingTotal, 0, ',', '.') }}</div>
            <div class="stat-note">Pembayaran diterima, pemasukan lain, dan pengembalian dana</div>
        </article>
        <article class="stat-card">
            <div class="stat-icon icon-amber">−</div>
            <div class="stat-label">Pengeluaran kas</div>
            <div class="stat-value">Rp {{ number_format($cashOutgoingTotal, 0, ',', '.') }}</div>
            <div class="stat-note">Pengeluaran dibayar, gaji, dan pencairan dana</div>
        </article>
        <article class="stat-card">
            <div class="stat-icon icon-green">=</div>
            <div class="stat-label">Saldo akhir</div>
            <div class="stat-value">Rp {{ number_format($closingBalance, 0, ',', '.') }}</div>
            <div class="stat-note">Saldo awal + kas masuk − kas keluar</div>
        </article>
        <article class="stat-card">
            <div class="stat-icon icon-green">Rp</div>
            <div class="stat-label">Biaya operasional disetujui</div>
            <div class="stat-value">Rp {{ number_format($approvedTotal, 0, ',', '.') }}</div>
            <div class="stat-note">Pengeluaran operasional; tidak termasuk gaji</div>
        </article>
        <article class="stat-card">
            <div class="stat-icon icon-green">✓</div>
            <div class="stat-label">Operasional sudah dibayar</div>
            <div class="stat-value">Rp {{ number_format($paidTotal, 0, ',', '.') }}</div>
            <div class="stat-note">Pengeluaran operasional dengan pembayaran tercatat</div>
        </article>
        <article class="stat-card">
            <div class="stat-icon icon-amber">◷</div>
            <div class="stat-label">Operasional belum dibayar</div>
            <div class="stat-value">Rp {{ number_format($unpaidApprovedTotal, 0, ',', '.') }}</div>
            <div class="stat-note">Pengeluaran operasional disetujui, belum dibayar</div>
        </article>
        <article class="stat-card">
            <div class="stat-icon icon-amber">◷</div>
            <div class="stat-label">Menunggu tinjauan</div>
            <div class="stat-value">{{ number_format($pendingCount, 0, ',', '.') }} <span class="stat-unit">pengajuan</span></div>
            <div class="stat-note">Belum masuk ke total disetujui</div>
        </article>
        <article class="stat-card">
            <div class="stat-icon icon-purple">Rp</div>
            <div class="stat-label">Beban gaji bruto</div>
            <div class="stat-value">Rp {{ number_format($payrollCostTotal, 0, ',', '.') }}</div>
            <div class="stat-note">
                @if ($period === 'month')
                    {{ number_format($payrollCount, 0, ',', '.') }} payroll · gaji pokok Rp {{ number_format($payrollBaseSalaryTotal, 0, ',', '.') }} + tambahan Rp {{ number_format($payrollEarningTotal, 0, ',', '.') }}
                @else
                    Payroll bulanan tidak dimasukkan ke laporan mingguan
                @endif
            </div>
            @if ($period === 'month')
                @can('manage-payroll')
                    <a class="text-link" href="{{ route('payrolls.index', ['month' => $month]) }}">Lihat rincian dan status pembayaran</a>
                @endcan
                @can('view-payroll-summary')
                    <a class="text-link" href="{{ route('payrolls.summary', ['month' => $month]) }}">Lihat ringkasan penggajian</a>
                @endcan
            @endif
        </article>
        <article class="stat-card">
            <div class="stat-icon icon-green">↗</div>
            <div class="stat-label">Pendapatan perjalanan disetujui Keuangan</div>
            <div class="stat-value">Rp {{ number_format($approvedRevenueTotal, 0, ',', '.') }}</div>
            <div class="stat-note">{{ number_format($approvedDeliveryCount, 0, ',', '.') }} perjalanan diverifikasi pada periode ini</div>
        </article>
        <article class="stat-card">
            <div class="stat-icon icon-blue">↓</div>
            <div class="stat-label">Uang masuk</div>
            <div class="stat-value">Rp {{ number_format($cashReceivedTotal, 0, ',', '.') }}</div>
            <div class="stat-note">Pembayaran pelanggan, pemasukan lain disetujui, dan pengembalian sisa LPJ</div>
        </article>
        <article class="stat-card">
            <div class="stat-icon icon-blue">↗</div>
            <div class="stat-label">Pemasukan lain disetujui</div>
            <div class="stat-value">Rp {{ number_format($otherIncomeTotal, 0, ',', '.') }}</div>
            <div class="stat-note">Penerimaan di luar pesanan pelanggan; tidak menambah nilai perjalanan</div>
        </article>
        <article class="stat-card">
            <div class="stat-icon {{ $netOperatingResult >= 0 ? 'icon-green' : 'icon-amber' }}">±</div>
            <div class="stat-label">Selisih usaha</div>
            <div class="stat-value">Rp {{ number_format($netOperatingResult, 0, ',', '.') }}</div>
            <div class="stat-note">Pendapatan terverifikasi − biaya operasional disetujui − beban gaji bruto bulanan</div>
        </article>
        <article class="stat-card">
            <div class="stat-icon icon-amber">◷</div>
            <div class="stat-label">Muat-bongkar menunggu</div>
            <div class="stat-value">{{ number_format($pendingDeliveryCount, 0, ',', '.') }} <span class="stat-unit">catatan</span></div>
            <div class="stat-note">Belum masuk pendapatan terverifikasi</div>
        </article>
    </section>

    <section class="panel" id="report-fund">
        <div class="panel-heading">
            <div>
                <h3>Dana Operasional</h3>
                <p class="muted">Pencairan dicatat satu kali di sini. Pengembalian yang diverifikasi juga masuk ke total uang masuk.</p>
            </div>
            @can('review-finance')
                <a class="button button-secondary" href="{{ route('fund-requests.index', ['lpj_month' => $month]) }}">Monitoring LPJ bulanan</a>
            @endcan
        </div>
        <div class="report-grid">
            <div class="report-line">
                <span>Dana dicairkan pada periode ini<small>{{ number_format($fundDisbursementCount, 0, ',', '.') }} permintaan</small></span>
                <strong>Rp {{ number_format($fundDisbursedTotal, 0, ',', '.') }}</strong>
            </div>
            <div class="report-line">
                <span>Pemakaian dikirim pada periode ini<small>{{ number_format($fundSettlementSubmissionCount, 0, ',', '.') }} pertanggungjawaban</small></span>
                <strong>Rp {{ number_format($fundSettlementSubmittedSpentTotal, 0, ',', '.') }}</strong>
            </div>
            <div class="report-line">
                <span>Pemakaian diverifikasi pada periode ini<small>{{ number_format($fundSettlementVerificationCount, 0, ',', '.') }} pertanggungjawaban selesai</small></span>
                <strong>Rp {{ number_format($fundSettlementVerifiedSpentTotal, 0, ',', '.') }}</strong>
            </div>
            <div class="report-line">
                <span>Dana dikembalikan dan diverifikasi pada periode ini<small>Dicatat saat Keuangan menutup pertanggungjawaban</small></span>
                <strong>Rp {{ number_format($fundSettlementVerifiedReturnedTotal, 0, ',', '.') }}</strong>
            </div>
            <div class="report-line">
                <span>Belum mengirim pertanggungjawaban<small>{{ number_format($fundAwaitingSettlementCount, 0, ',', '.') }} permintaan masih terbuka saat ini</small></span>
                <strong>Rp {{ number_format($fundAwaitingSettlementTotal, 0, ',', '.') }}</strong>
            </div>
            <div class="report-line">
                <span>Menunggu verifikasi<small>{{ number_format($fundAwaitingVerificationCount, 0, ',', '.') }} pertanggungjawaban · perkiraan sisa Rp {{ number_format($fundAwaitingVerificationExpectedReturnTotal, 0, ',', '.') }}</small></span>
                <strong>Rp {{ number_format($fundAwaitingVerificationSpentTotal, 0, ',', '.') }}</strong>
            </div>
        </div>
        <p class="form-hint">Ringkasan periode mengikuti tanggal pencairan, pengiriman pertanggungjawaban, atau verifikasi. Status terbuka menunjukkan posisi saat ini. Pemakaian LPJ tidak ditambahkan lagi ke pengeluaran; dana yang dicairkan telah tercatat di bagian ini.</p>
    </section>

    <section class="report-grid" id="report-income">
        <article class="panel">
            <div class="panel-heading"><div><h3>Pemasukan operasional DT/CD</h3><p class="muted">Kendaraan selesai keluar dikalikan tarif efektif tanggal transaksi. Unit tanpa tarif belum masuk nilai pemasukan.</p></div></div>
            @forelse ($operationalIncomeDetails as $item)
                <div class="report-line">
                    <span>
                        {{ $item['label'] }}
                        <small>{{ number_format($item['count'], 0, ',', '.') }} unit selesai</small>
                        @if ($item['unpriced_count'] > 0)
                            <small><span class="badge badge-pending">Tarif belum tersedia: {{ number_format($item['unpriced_count'], 0, ',', '.') }} unit</span></small>
                        @endif
                    </span>
                    <strong>Rp {{ number_format($item['amount'], 0, ',', '.') }}</strong>
                </div>
            @empty
                <p class="muted">Belum ada pemasukan operasional DT/CD pada periode ini.</p>
            @endforelse
            <div class="report-line"><span><strong>Total pemasukan operasional</strong></span><strong>Rp {{ number_format($operationalIncomeTotal, 0, ',', '.') }}</strong></div>
        </article>
        <article class="panel">
            <div class="panel-heading"><div><h3>Pendapatan per kendaraan</h3><p class="muted">Hanya perjalanan yang disetujui Keuangan</p></div></div>
            @forelse ($byVehicle as $item)
                <div class="report-line"><span>{{ $item->vehicle_plate }}<small>{{ number_format($item->trip_count, 0, ',', '.') }} perjalanan</small></span><strong>Rp {{ number_format($item->total, 0, ',', '.') }}</strong></div>
            @empty
                <p class="muted">Belum ada pendapatan perjalanan yang disetujui pada periode ini.</p>
            @endforelse
        </article>
        <article class="panel">
            <div class="panel-heading"><div><h3>Pendapatan perjalanan per hari</h3><p class="muted">Dikelompokkan berdasarkan tanggal perjalanan</p></div></div>
            @forelse ($byRevenueDay as $item)
                <div class="report-line"><span>{{ \Carbon\Carbon::parse($item->delivery_date)->translatedFormat('d F Y') }}</span><strong>Rp {{ number_format($item->total, 0, ',', '.') }}</strong></div>
            @empty
                <p class="muted">Belum ada pendapatan perjalanan yang disetujui pada periode ini.</p>
            @endforelse
        </article>
    </section>

    @can('review-finance')
        <section class="panel">
            <div class="panel-heading">
                <div>
                    <h3>Rincian pendapatan terverifikasi</h3>
                    <p class="muted">Hanya perjalanan yang telah disetujui Keuangan yang tercantum. Pembayaran tetap dicatat terpisah.</p>
                </div>
            </div>
            @if ($deliveryRevenueDetails->isEmpty())
                <div class="empty-state"><span>↗</span><strong>Belum ada pendapatan terverifikasi</strong><p>Rincian perjalanan muncul setelah Keuangan menyetujui nilai pendapatannya.</p></div>
            @else
                <div class="table-wrap">
                    <table>
                        <thead><tr><th>Tanggal</th><th>Pesanan</th><th>Kendaraan</th><th>Jumlah ditagihkan</th><th>Tarif per satuan</th><th>Nilai perjalanan</th></tr></thead>
                        <tbody>@foreach ($deliveryRevenueDetails as $delivery)
                            <tr>
                                <td>{{ $delivery->delivery_date->translatedFormat('d M Y') }}</td>
                                <td><strong>{{ $delivery->order->orderNumber() }}</strong><small>{{ $delivery->order->customer_name }}</small><small>{{ $delivery->order->material_name }}</small></td>
                                <td>{{ $delivery->vehicle_plate }}<small>{{ $delivery->driver_name ?? 'Pengemudi belum dicatat' }}</small></td>
                                <td>
                                    @if ($delivery->billable_quantity !== null)
                                        {{ number_format((float) $delivery->billable_quantity, 2, ',', '.') }} {{ $delivery->order->unitLabel() }}
                                    @else
                                        <span class="muted">Jumlah belum tercatat</span>
                                    @endif
                                </td>
                                <td>Rp {{ number_format($delivery->unit_price, 0, ',', '.') }}<small>/ {{ $delivery->order->unitLabel() }}</small></td>
                                <td class="amount">Rp {{ number_format($delivery->revenue_amount, 0, ',', '.') }}</td>
                            </tr>
                        @endforeach</tbody>
                    </table>
                </div>
                <div class="pagination-wrap">{{ $deliveryRevenueDetails->links() }}</div>
            @endif
        </section>

        <section class="panel">
            <div class="panel-heading">
                <div>
                    <h3>Pembayaran pelanggan</h3>
                    <p class="muted">Uang yang dicatat diterima pada periode ini; tidak termasuk pengembalian sisa LPJ.</p>
                </div>
            </div>
            @if ($deliveryPaymentDetails->isEmpty())
                <div class="empty-state"><span>↓</span><strong>Belum ada pembayaran pelanggan</strong><p>Pembayaran pelanggan yang dicatat pada periode ini akan muncul di sini.</p></div>
            @else
                <div class="table-wrap">
                    <table>
                        <thead><tr><th>Tanggal diterima</th><th>Pesanan</th><th>Metode</th><th>Bukti</th><th>Dicatat oleh</th><th>Jumlah diterima</th></tr></thead>
                        <tbody>@foreach ($deliveryPaymentDetails as $payment)
                            <tr>
                                <td>{{ $payment->payment_date->translatedFormat('d M Y') }}</td>
                                <td><strong>{{ $payment->order->orderNumber() }}</strong><small>{{ $payment->order->customer_name }}</small></td>
                                <td>{{ $payment->paymentMethodLabel() }}</td>
                                <td>
                                    @if ($payment->payment_evidence_path)
                                        <x-photo-evidence :record="$payment" type="delivery_order_payment" label="pembayaran pelanggan" />
                                    @else
                                        <span class="evidence-note">Transaksi lama · bukti belum tersimpan</span>
                                    @endif
                                </td>
                                <td>{{ $payment->recorder?->name ?? 'Pencatat dihapus' }}</td>
                                <td class="amount">Rp {{ number_format($payment->amount, 0, ',', '.') }}</td>
                            </tr>
                        @endforeach</tbody>
                    </table>
                </div>
                <div class="pagination-wrap">{{ $deliveryPaymentDetails->links() }}</div>
            @endif
        </section>

        <section class="panel">
            <div class="panel-heading">
                <div>
                    <h3>Pemasukan lain yang disetujui</h3>
                    <p class="muted">Penerimaan di luar pesanan pelanggan. Nilai ini masuk ke kas, bukan ke penjualan perjalanan.</p>
                </div>
                <a class="button button-secondary" href="{{ route('other-incomes.index', ['status' => 'approved']) }}">Lihat semua pemasukan lain</a>
            </div>
            @if ($otherIncomeDetails->isEmpty())
                <div class="empty-state"><span>↗</span><strong>Belum ada pemasukan lain disetujui</strong><p>Pemasukan lain yang disetujui pada periode ini akan muncul di sini.</p></div>
            @else
                <div class="table-wrap">
                    <table>
                        <thead><tr><th>Tanggal</th><th>Asal pemasukan</th><th>Diterima dari</th><th>Bukti</th><th>Dicatat oleh</th><th>Jumlah</th></tr></thead>
                        <tbody>@foreach ($otherIncomeDetails as $income)
                            <tr id="other-income-{{ $income->id }}">
                                <td>{{ $income->income_date->translatedFormat('d M Y') }}<small>{{ $income->incomeNumber() }}</small></td>
                                <td><strong>{{ $income->incomeTypeLabel() }}</strong><small>{{ $income->source }}</small><small>{{ $income->description }}</small></td>
                                <td>{{ $income->received_from ?: 'Tidak dicatat' }}</td>
                                <td><x-photo-evidence :record="$income" type="other_income" label="pemasukan lain" /></td>
                                <td>{{ $income->submitter?->name ?? 'Pencatat dihapus' }}</td>
                                <td class="amount">Rp {{ number_format($income->amount, 0, ',', '.') }}</td>
                            </tr>
                        @endforeach</tbody>
                    </table>
                </div>
                <div class="pagination-wrap">{{ $otherIncomeDetails->links() }}</div>
            @endif
        </section>
    @endcan

    <section class="report-grid" id="report-expenses">
        <article class="panel">
            <div class="panel-heading"><div><h3>Pengeluaran per kategori</h3><p class="muted">Transaksi yang disetujui</p></div></div>
            @forelse ($byCategory as $item)
                <div class="report-line"><span>{{ $item->category->name }}</span><strong>Rp {{ number_format($item->total, 0, ',', '.') }}</strong></div>
            @empty
                <p class="muted">Belum ada transaksi disetujui pada periode ini.</p>
            @endforelse
        </article>
        <article class="panel">
            <div class="panel-heading"><div><h3>Pengeluaran per unit</h3><p class="muted">Biaya yang dapat dikaitkan ke alat</p></div></div>
            @forelse ($byEquipment as $item)
                <div class="report-line"><span>{{ $item->equipment?->code ?? 'Pengeluaran umum' }}</span><strong>Rp {{ number_format($item->total, 0, ',', '.') }}</strong></div>
            @empty
                <p class="muted">Belum ada transaksi disetujui pada periode ini.</p>
            @endforelse
        </article>
    </section>

    <section class="panel report-daily">
        <div class="panel-heading"><div><h3>Rekap harian</h3><p class="muted">Total transaksi yang disetujui per tanggal</p></div></div>
        @forelse ($byDay as $item)
            <div class="report-line"><span>{{ \Carbon\Carbon::parse($item->expense_date)->translatedFormat('d F Y') }}</span><strong>Rp {{ number_format($item->total, 0, ',', '.') }}</strong></div>
        @empty
            <p class="muted">Belum ada transaksi disetujui pada periode ini.</p>
        @endforelse
    </section>

    <section class="panel" id="report-details">
        <div class="panel-heading"><div><h3>Daftar transaksi</h3><p class="muted">Termasuk pengajuan menunggu dan ditolak</p></div></div>
        @if ($expenses->isEmpty())
            <div class="empty-state"><span>▤</span><strong>Belum ada transaksi</strong><p>Data akan muncul setelah pengeluaran dicatat.</p></div>
        @else
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Tanggal</th><th>Kategori &amp; keterangan</th><th>Unit</th><th>Pengaju</th><th>Jumlah</th><th>Persetujuan</th><th>Pembayaran</th></tr></thead>
                    <tbody>@foreach ($expenses as $expense)
                        <tr>
                            <td>{{ $expense->expense_date->format('d M Y') }}</td>
                            <td><strong>{{ $expense->category->name }}</strong><small>{{ $expense->description }}</small></td>
                            <td>{{ $expense->equipment?->code ?? 'Umum' }}</td>
                            <td>{{ $expense->submitter->name }}</td>
                            <td class="amount">Rp {{ number_format($expense->amount, 0, ',', '.') }}</td>
                            <td><span class="badge badge-{{ $expense->status }}">{{ ['pending' => 'Menunggu', 'approved' => 'Disetujui', 'rejected' => 'Ditolak'][$expense->status] }}</span></td>
                            <td>
                                @if ($expense->status === 'approved' && $expense->paid_date)
                                    <span class="badge badge-approved">Sudah dibayar</span>
                                    <small>{{ $expense->paid_date->format('d M Y') }} · {{ $expense->payer?->name ?? 'Pencatat dihapus' }}</small>
                                    @if ($expense->payment_evidence_path)
                                        <x-photo-evidence :record="$expense" type="expense_payment" label="pembayaran pengeluaran" />
                                    @else
                                        <small class="evidence-note">Bukti pembayaran transaksi lama belum tersimpan.</small>
                                    @endif
                                @elseif ($expense->status === 'approved')
                                    <span class="badge badge-pending">Belum dibayar</span>
                                @else
                                    <span class="muted">-</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach</tbody>
                </table>
            </div>
            <div class="pagination-wrap">{{ $expenses->links() }}</div>
        @endif
    </section>
@endsection
