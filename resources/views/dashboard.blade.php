@extends('layouts.app')

@section('title', auth()->user()->role === 'finance' ? 'Dashboard Finance' : 'Ringkasan')
@section('heading', auth()->user()->role === 'finance' ? 'Dashboard Finance' : 'Ringkasan operasional')

@section('content')
    <section class="welcome-row">
        <div class="welcome-copy">
            <div class="welcome-heading">
                <span class="welcome-mascot"><x-operator-mascot /></span>
                <h2>Halo, {{ auth()->user()->name }} <span class="wave">✦</span></h2>
            </div>
            <p class="muted">
                @if (auth()->user()->role === 'owner')
                    Pantau pemasukan dan pengeluaran usaha, ajukan dana, dan kirim pertanggungjawaban melalui nomor pengajuan.
                @elseif ($canViewBusinessReports && ! $canReview)
                    Pantau catatan lapangan dan perkembangan usaha tanpa perlu memeriksa langsung.
                @elseif ($canReview)
                    Kondisi keuangan usaha ditampilkan per periode. Verifikasi pendapatan, catat pembayaran, dan pantau bukti operasional.
                @else
                    Kelola pesanan, kendaraan dan unit, lalu catat perjalanan serta aktivitas lapangan.
                @endif
            </p>
            <a class="text-link" href="{{ route('user-guide.index') }}">Lihat panduan penggunaan sesuai peran →</a>
        </div>
        <div class="dashboard-actions">
            @can('submit-deliveries')
                <a class="button button-primary dashboard-primary-action" href="{{ route('deliveries.create') }}"><svg class="button-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 7h12v10H3zM15 10h4l3 3v4h-7z"/><circle cx="7" cy="18" r="1.5"/><circle cx="18" cy="18" r="1.5"/></svg>Catat muat-bongkar</a>
            @elseif ($canReview)
                <a class="button button-primary dashboard-primary-action" href="{{ route('customer-invoices.create', ['source' => 'vehicle']) }}"><svg class="button-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3v18m5-14.5c0-1.4-2-2.5-5-2.5s-5 1.1-5 2.5 2 2.5 5 2.5 5 1.1 5 2.5-2 2.5-5 2.5-5 1.1-5 2.5 2 2.5 5 2.5 5-1.1 5-2.5"/></svg>Buat invoice DT/CD</a>
            @else
                <a class="button button-primary dashboard-primary-action" href="{{ route('expenses.create') }}"><svg class="button-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 3.5h12v17l-3-1.8-3 1.8-3-1.8-3 1.8z"/><path d="M9 8h6m-6 4h6"/></svg>{{ auth()->user()->role === 'owner' ? 'Catat pengeluaran Direktur' : 'Catat pengeluaran' }}</a>
            @endcan

            @can('submit-work-logs')
                <a class="button button-secondary dashboard-activity-action" href="{{ route('work-logs.create') }}"><svg class="button-icon" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="8.5"/><path d="M12 7v5l3 2"/></svg>Catat aktivitas</a>
            @endcan

            @if ($canManageOrders || $canViewDeliveryOrders || auth()->user()->can('submit-work-logs') || auth()->user()->can('submit-deliveries') || auth()->user()->can('request-operational-funds'))
                <details class="dashboard-action-disclosure" open data-dashboard-mobile-collapse>
                    <summary class="button button-secondary dashboard-action-summary">
                        Aksi lainnya
                        <span aria-hidden="true">⌄</span>
                    </summary>
                    <div class="dashboard-action-list">
                        @if ($canManageOrders)
                            <a class="button button-secondary" href="{{ route('delivery-orders.create') }}"><svg class="button-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5h16v14H4z"/><path d="M12 9v6m-3-3h6"/></svg>Catat pesanan</a>
                        @elseif ($canViewDeliveryOrders)
                            <a class="button button-secondary" href="{{ route('delivery-orders.index') }}">Pesanan pelanggan</a>
                        @endif
                        @can('submit-deliveries')
                            <a class="button button-secondary" href="{{ route('expenses.create') }}"><svg class="button-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 3.5h12v17l-3-1.8-3 1.8-3-1.8-3 1.8z"/><path d="M9 8h6m-6 4h6"/></svg>Catat pengeluaran</a>
                        @endcan
                        @can('request-operational-funds')
                            <a class="button button-secondary" href="{{ route('fund-requests.create') }}">Ajukan dana operasional</a>
                        @endcan
                    </div>
                </details>
            @endif
        </div>
    </section>

    @if (auth()->user()->role === 'operator')
        <section class="operator-dashboard-summary" aria-labelledby="operator-summary-heading">
            <div class="panel-heading">
                <div>
                    <h3 id="operator-summary-heading">Ringkasan lapangan</h3>
                    <p class="muted">Status pekerjaan dan catatan Anda · {{ today()->translatedFormat('d M Y') }}</p>
                </div>
            </div>

            <div class="stat-grid" aria-label="Ringkasan Manager Lapangan">
                <a class="stat-card stat-card-link" href="#operator-followups">
                    <div class="stat-icon icon-amber"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="8.5"/><path d="M12 7v5l3 2"/></svg></div>
                    <div class="stat-label">Perlu tindakan saya</div>
                    <div class="stat-value">{{ number_format($managerActionCount, 0, ',', '.') }} <span class="stat-unit">catatan</span></div>
                    <div class="stat-note">{{ number_format($managerActionCounts['deliveries'] + $managerActionCounts['work_logs'], 0, ',', '.') }} perjalanan / aktivitas · {{ number_format($managerActionCounts['rejected_expenses'] + $managerActionCounts['rejected_fund_requests'], 0, ',', '.') }} pengajuan ditolak · {{ number_format($managerActionCounts['lpj_due'], 0, ',', '.') }} LPJ perlu dikirim</div>
                    <span class="stat-link-hint">Lihat tugas saya <span aria-hidden="true">→</span></span>
                </a>

                <a class="stat-card stat-card-link" href="#operator-review-queue">
                    <div class="stat-icon icon-blue"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 5h14v14H5z"/><path d="M8 9h8M8 13h8M8 17h5"/></svg></div>
                    <div class="stat-label">Menunggu Keuangan</div>
                    <div class="stat-value">{{ number_format($managerReviewCount, 0, ',', '.') }} <span class="stat-unit">catatan</span></div>
                    <div class="stat-note">Perjalanan, pengeluaran, pencairan dana, dan LPJ yang diperiksa Keuangan</div>
                    <span class="stat-link-hint">Lihat status pemeriksaan <span aria-hidden="true">→</span></span>
                </a>

                <a class="stat-card stat-card-link" href="#operator-today">
                    <div class="stat-icon icon-purple"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 7h12v10H3zM15 10h4l3 3v4h-7z"/><circle cx="7" cy="18" r="1.5"/><circle cx="18" cy="18" r="1.5"/></svg></div>
                    <div class="stat-label">Operasional hari ini</div>
                    <div class="stat-value">{{ number_format($todayDeliveryCount + $todayWorkLogCount, 0, ',', '.') }} <span class="stat-unit">catatan</span></div>
                    <div class="stat-note">{{ number_format($todayDeliveryCount, 0, ',', '.') }} perjalanan · {{ number_format($todayWorkLogCount, 0, ',', '.') }} aktivitas alat</div>
                    <span class="stat-link-hint">Lihat kegiatan hari ini <span aria-hidden="true">→</span></span>
                </a>

                <a class="stat-card stat-card-link" href="{{ route('deliveries.create') }}">
                    <div class="stat-icon icon-green"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5h16v14H4z"/><path d="M12 9v6m-3-3h6"/></svg></div>
                    <div class="stat-label">Pesanan siap jalan</div>
                    <div class="stat-value">{{ number_format($managerReadyOrderCount, 0, ',', '.') }} <span class="stat-unit">pesanan</span></div>
                    <div class="stat-note">DP terpenuhi dan muatan masih tersedia</div>
                    <span class="stat-link-hint">Mulai perjalanan <span aria-hidden="true">→</span></span>
                </a>
            </div>

            <div class="operator-dashboard-summary-grid">
                <section class="panel operator-dashboard-queue" id="operator-followups" aria-labelledby="operator-followups-heading">
                    <div class="panel-heading">
                        <div>
                            <h3 id="operator-followups-heading">Perlu tindakan saya</h3>
                            <p class="muted">Catatan yang masih perlu dilanjutkan atau diperbaiki.</p>
                        </div>
                    </div>
                    <div class="operator-shortcut-grid operator-dashboard-task-grid">
                        @if ($managerActionCounts['deliveries'] > 0)
                            <a class="operator-shortcut" href="{{ route('deliveries.index') }}">
                                <span aria-hidden="true">MB</span>
                                <span><strong>Perjalanan</strong><small>Belum selesai atau perlu diperbaiki</small></span>
                                <span class="manager-task-count">{{ number_format($managerActionCounts['deliveries'], 0, ',', '.') }}</span>
                            </a>
                        @endif
                        @if ($managerActionCounts['work_logs'] > 0)
                            <a class="operator-shortcut" href="{{ route('work-logs.index') }}">
                                <span aria-hidden="true">AA</span>
                                <span><strong>Aktivitas alat</strong><small>Shift berjalan, menunggu konfirmasi, atau perlu diperbaiki</small></span>
                                <span class="manager-task-count">{{ number_format($managerActionCounts['work_logs'], 0, ',', '.') }}</span>
                            </a>
                        @endif
                        @if ($managerActionCounts['rejected_expenses'] > 0)
                            <a class="operator-shortcut" href="{{ route('expenses.index', ['status' => 'rejected']) }}">
                                <span aria-hidden="true">PG</span>
                                <span><strong>Pengeluaran ditolak</strong><small>Periksa catatan Keuangan</small></span>
                                <span class="manager-task-count">{{ number_format($managerActionCounts['rejected_expenses'], 0, ',', '.') }}</span>
                            </a>
                        @endif
                        @if ($managerActionCounts['lpj_due'] > 0)
                            <a class="operator-shortcut" href="{{ route('fund-requests.index', ['shortcut' => 'disbursed']) }}">
                                <span aria-hidden="true">LPJ</span>
                                <span><strong>LPJ perlu dikirim</strong><small>Dana sudah dicairkan</small></span>
                                <span class="manager-task-count">{{ number_format($managerActionCounts['lpj_due'], 0, ',', '.') }}</span>
                            </a>
                        @endif
                        @if ($managerActionCounts['rejected_fund_requests'] > 0)
                            <a class="operator-shortcut" href="{{ route('fund-requests.index', ['status' => 'rejected']) }}">
                                <span aria-hidden="true">DA</span>
                                <span><strong>Permintaan dana ditolak</strong><small>Buat pengajuan baru bila masih diperlukan</small></span>
                                <span class="manager-task-count">{{ number_format($managerActionCounts['rejected_fund_requests'], 0, ',', '.') }}</span>
                            </a>
                        @endif
                        @if ($managerActionCount === 0)
                            <p class="operator-dashboard-empty">Semua catatan lapangan sudah ditindaklanjuti.</p>
                        @endif
                    </div>
                </section>

                <section class="panel operator-dashboard-queue" id="operator-review-queue" aria-labelledby="operator-review-heading">
                    <div class="panel-heading">
                        <div>
                            <h3 id="operator-review-heading">Menunggu Keuangan</h3>
                            <p class="muted">Catatan sudah dikirim dan sedang menunggu pemeriksaan.</p>
                        </div>
                    </div>
                    <div class="operator-shortcut-grid operator-dashboard-task-grid">
                        @if ($managerReviewCounts['deliveries'] > 0)
                            <a class="operator-shortcut" href="{{ route('deliveries.index', ['status' => \App\Models\Delivery::STATUS_AWAITING_REVIEW]) }}">
                                <span aria-hidden="true">MB</span>
                                <span><strong>Perjalanan</strong><small>Menunggu verifikasi pendapatan</small></span>
                                <span class="manager-task-count">{{ number_format($managerReviewCounts['deliveries'], 0, ',', '.') }}</span>
                            </a>
                        @endif
                        @if ($managerReviewCounts['expenses'] > 0)
                            <a class="operator-shortcut" href="{{ route('expenses.index', ['status' => 'pending']) }}">
                                <span aria-hidden="true">PG</span>
                                <span><strong>Pengeluaran</strong><small>Menunggu persetujuan</small></span>
                                <span class="manager-task-count">{{ number_format($managerReviewCounts['expenses'], 0, ',', '.') }}</span>
                            </a>
                        @endif
                        @if ($managerReviewCounts['expenses_awaiting_payment'] > 0)
                            <a class="operator-shortcut" href="{{ route('expenses.index', ['shortcut' => 'unpaid']) }}">
                                <span aria-hidden="true">PG</span>
                                <span><strong>Pengeluaran disetujui</strong><small>Menunggu pembayaran</small></span>
                                <span class="manager-task-count">{{ number_format($managerReviewCounts['expenses_awaiting_payment'], 0, ',', '.') }}</span>
                            </a>
                        @endif
                        @if ($managerReviewCounts['fund_requests'] > 0)
                            <a class="operator-shortcut" href="{{ route('fund-requests.index', ['shortcut' => 'pending']) }}">
                                <span aria-hidden="true">DA</span>
                                <span><strong>Permintaan dana</strong><small>Menunggu persetujuan</small></span>
                                <span class="manager-task-count">{{ number_format($managerReviewCounts['fund_requests'], 0, ',', '.') }}</span>
                            </a>
                        @endif
                        @if ($managerReviewCounts['funds_awaiting_disbursement'] > 0)
                            <a class="operator-shortcut" href="{{ route('fund-requests.index', ['shortcut' => 'approved']) }}">
                                <span aria-hidden="true">DA</span>
                                <span><strong>Permintaan dana disetujui</strong><small>Menunggu pencairan</small></span>
                                <span class="manager-task-count">{{ number_format($managerReviewCounts['funds_awaiting_disbursement'], 0, ',', '.') }}</span>
                            </a>
                        @endif
                        @if ($managerReviewCounts['lpj'] > 0)
                            <a class="operator-shortcut" href="{{ route('fund-requests.index', ['shortcut' => 'settlement_submitted']) }}">
                                <span aria-hidden="true">LPJ</span>
                                <span><strong>Pertanggungjawaban</strong><small>Menunggu verifikasi</small></span>
                                <span class="manager-task-count">{{ number_format($managerReviewCounts['lpj'], 0, ',', '.') }}</span>
                            </a>
                        @endif
                        @if ($managerReviewCount === 0)
                            <p class="operator-dashboard-empty">Tidak ada catatan yang sedang menunggu Keuangan.</p>
                        @endif
                    </div>
                </section>

                <section class="panel operator-dashboard-queue operator-dashboard-today" id="operator-today" aria-labelledby="operator-today-heading">
                    <div class="panel-heading">
                        <div>
                            <h3 id="operator-today-heading">Operasional hari ini</h3>
                            <p class="muted">Buka catatan lapangan yang dibuat hari ini.</p>
                        </div>
                    </div>
                    <div class="operator-shortcut-grid operator-dashboard-task-grid">
                        <a class="operator-shortcut" href="{{ route('deliveries.index', ['date_from' => today()->toDateString(), 'date_to' => today()->toDateString()]) }}">
                            <span aria-hidden="true">MB</span>
                            <span><strong>Perjalanan</strong><small>Catatan muat-bongkar hari ini</small></span>
                            <span class="manager-task-count">{{ number_format($todayDeliveryCount, 0, ',', '.') }}</span>
                        </a>
                        <a class="operator-shortcut" href="{{ route('work-logs.index', ['date_from' => today()->toDateString(), 'date_to' => today()->toDateString()]) }}">
                            <span aria-hidden="true">AA</span>
                            <span><strong>Aktivitas alat</strong><small>Shift yang dicatat hari ini</small></span>
                            <span class="manager-task-count">{{ number_format($todayWorkLogCount, 0, ',', '.') }}</span>
                        </a>
                    </div>
                </section>
            </div>
        </section>

        <details class="panel operator-dashboard-guide">
            <summary class="operator-guide-summary">
                <span>
                    <strong>Cara memakai dashboard lapangan</strong>
                    <small>Ikuti urutan singkat ini agar catatan tidak tertinggal.</small>
                </span>
                <span aria-hidden="true">⌄</span>
            </summary>
            <div class="operator-guide-steps">
                <div>
                    <span>1</span>
                    <p><strong>Periksa pesanan</strong><small>Pastikan pesanan dan DP sudah siap sebelum perjalanan dimulai.</small></p>
                </div>
                <div>
                    <span>2</span>
                    <p><strong>Catat muat-bongkar</strong><small>Kirim foto mulai, tiba, dan serah-terima sesuai tahap perjalanan.</small></p>
                </div>
                <div>
                    <span>3</span>
                    <p><strong>Catat aktivitas dan pengeluaran</strong><small>Lengkapi jam alat serta bukti pengeluaran pada hari yang sama.</small></p>
                </div>
            </div>
        </details>

        <details class="panel operator-dashboard-shortcuts">
            <summary class="operator-guide-summary">
                <span>
                    <strong>Aksi lapangan lainnya</strong>
                    <small>Buka daftar pesanan atau mulai catatan operasional.</small>
                </span>
                <span aria-hidden="true">+</span>
            </summary>
            <div class="operator-shortcut-grid">
                <a class="operator-shortcut" href="{{ route('delivery-orders.index') }}">
                    <span aria-hidden="true">PS</span>
                    <span><strong>Pesanan pelanggan</strong><small>Periksa pesanan dan status DP</small></span>
                    <span aria-hidden="true">›</span>
                </a>
                <a class="operator-shortcut" href="{{ route('deliveries.create') }}">
                    <span aria-hidden="true">MB</span>
                    <span><strong>Catat muat-bongkar</strong><small>Mulai perjalanan dan kirim foto tahap</small></span>
                    <span aria-hidden="true">›</span>
                </a>
                <a class="operator-shortcut" href="{{ route('work-logs.create') }}">
                    <span aria-hidden="true">AA</span>
                    <span><strong>Aktivitas alat</strong><small>Mulai atau selesaikan shift alat</small></span>
                    <span aria-hidden="true">›</span>
                </a>
                <a class="operator-shortcut" href="{{ route('expenses.create') }}">
                    <span aria-hidden="true">PG</span>
                    <span><strong>Pengeluaran</strong><small>Ajukan biaya dengan bukti foto</small></span>
                    <span aria-hidden="true">›</span>
                </a>
            </div>
        </details>
    @endif

    @if (auth()->user()->role === 'owner')
        <details class="panel owner-dashboard-guide" open>
            <summary class="owner-guide-summary">
                <span>
                    <strong>Cara memakai dashboard Direktur</strong>
                    <small>Pantau usaha, ajukan dana, dan kirim LPJ tanpa mengubah transaksi Keuangan.</small>
                </span>
                <span aria-hidden="true">⌄</span>
            </summary>
            <div class="owner-guide-steps">
                <div>
                    <span>1</span>
                    <p><strong>Pantau laporan</strong><small>Buka laporan usaha untuk melihat pendapatan, pengeluaran, dan Selisih Usaha.</small></p>
                </div>
                <div>
                    <span>2</span>
                    <p><strong>Ajukan dana operasional</strong><small>Isi tujuan, kategori, jumlah, kebutuhan, dan rekening pencairan.</small></p>
                </div>
                <div>
                    <span>3</span>
                    <p><strong>Kirim pertanggungjawaban</strong><small>Unggah nota, isi pemakaian, dan kirim LPJ pada nomor pengajuan yang sama.</small></p>
                </div>
            </div>
        </details>

        <section class="panel owner-dashboard-shortcuts" aria-labelledby="owner-shortcuts-heading">
            <div class="panel-heading">
                <div>
                    <h3 id="owner-shortcuts-heading">Shortcut Direktur</h3>
                    <p class="muted">Akses cepat untuk laporan, pengeluaran, dana, dan LPJ.</p>
                </div>
            </div>
            <div class="owner-shortcut-grid">
                <a class="owner-shortcut" href="{{ route('reports.index') }}">
                    <span aria-hidden="true">RP</span>
                    <span><strong>Laporan usaha</strong><small>Pantau pendapatan dan pengeluaran</small></span>
                    <span aria-hidden="true">›</span>
                </a>
                <a class="owner-shortcut" href="{{ route('expenses.create') }}">
                    <span aria-hidden="true">PG</span>
                    <span><strong>Pengeluaran Direktur</strong><small>Catat biaya operasional Direktur</small></span>
                    <span aria-hidden="true">›</span>
                </a>
                <a class="owner-shortcut" href="{{ route('fund-requests.create') }}">
                    <span aria-hidden="true">DA</span>
                    <span><strong>Ajukan dana</strong><small>Mulai pengajuan dana operasional</small></span>
                    <span aria-hidden="true">›</span>
                </a>
                <a class="owner-shortcut" href="{{ route('fund-requests.index') }}">
                    <span aria-hidden="true">LPJ</span>
                    <span><strong>LPJ saya</strong><small>Periksa status dan kirim pertanggungjawaban</small></span>
                    <span aria-hidden="true">›</span>
                </a>
            </div>
        </section>
    @endif

    @if ($canReview)
        <section class="panel finance-period-filter" aria-labelledby="finance-period-heading">
            <div class="finance-period-heading">
                <div>
                    <h3 id="finance-period-heading">Periode ringkasan</h3>
                    <p class="muted">{{ $periodRangeLabel }}</p>
                </div>
                <div class="period-filter-links" aria-label="Pilih periode dashboard">
                    <a class="period-filter-link {{ $period === 'day' ? 'active' : '' }}" href="{{ route('dashboard', ['period' => 'day']) }}" @if ($period === 'day') aria-current="page" @endif>Hari ini</a>
                    <a class="period-filter-link {{ $period === 'week' ? 'active' : '' }}" href="{{ route('dashboard', ['period' => 'week']) }}" @if ($period === 'week') aria-current="page" @endif>Minggu ini</a>
                    <a class="period-filter-link {{ $period === 'month' ? 'active' : '' }}" href="{{ route('dashboard', ['period' => 'month']) }}" @if ($period === 'month') aria-current="page" @endif>Bulan ini</a>
                    <details class="period-custom-filter" @if ($period === 'custom') open @endif>
                        <summary class="period-filter-link {{ $period === 'custom' ? 'active' : '' }}">Periode khusus</summary>
                        <form method="GET" action="{{ route('dashboard') }}" class="period-custom-form">
                            <input type="hidden" name="period" value="custom">
                            <label for="finance-date-from">Dari tanggal</label>
                            <input id="finance-date-from" name="date_from" type="date" value="{{ $periodDateFrom }}" required>
                            <label for="finance-date-to">Sampai tanggal</label>
                            <input id="finance-date-to" name="date_to" type="date" value="{{ $periodDateTo }}" required>
                            <button class="button button-secondary button-small" type="submit">Terapkan</button>
                        </form>
                    </details>
                </div>
            </div>
        </section>
    @endif

    @unless (auth()->user()->role === 'operator')
    <details class="dashboard-stats" open data-dashboard-mobile-collapse>
        <summary class="dashboard-disclosure-summary">
            <span class="dashboard-disclosure-copy">
                <strong>Ringkasan cepat</strong>
                <small>
                    @if ($canReview)
                        {{ number_format($pendingApprovalCount + $pendingLpjCount + $unpaidInvoiceCount, 0, ',', '.') }} aktivitas perlu ditindaklanjuti
                    @else
                        {{ number_format($pendingExpenseCount + ($canViewOperationalRecords ? $pendingWorkLogCount + $pendingDeliveryCount : 0) + $pendingDeliveryReviewCount, 0, ',', '.') }} catatan perlu ditindaklanjuti
                    @endif
                </small>
            </span>
            <span class="dashboard-disclosure-chevron" aria-hidden="true">⌄</span>
        </summary>
        <section class="stat-grid" aria-label="Statistik ringkasan">
        @if ($canReview)
            <a class="stat-card stat-card-link" href="{{ route('vehicle-revenue.index') }}">
                <div class="stat-icon icon-green"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3v18m5-14.5c0-1.4-2-2.5-5-2.5s-5 1.1-5 2.5 2 2.5 5 2.5 5 1.1 5 2.5-2 2.5-5 2.5-5 1.1-5 2.5 2 2.5 5 2.5 5-1.1 5-2.5"/></svg></div>
                <div class="stat-label">Pemasukan DT/CD · {{ $periodShortLabel }}</div>
                <div class="stat-value">Rp {{ number_format($periodVehicleRevenue, 0, ',', '.') }}</div>
                <div class="stat-note">{{ number_format($todayVehicleCompletedCount, 0, ',', '.') }} kendaraan selesai hari ini · {{ number_format($todayVehicleOpenCount, 0, ',', '.') }} belum keluar</div>
                <span class="stat-link-hint">Buka data operasional <span aria-hidden="true">→</span></span>
            </a>
            <a class="stat-card stat-card-link" href="{{ route('reports.index') }}">
                <div class="stat-icon icon-green"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 3.5h12v17l-3-1.8-3 1.8-3-1.8-3 1.8z"/><path d="M9 8h6m-6 4h6m-6 4h3"/></svg></div>
                <div class="stat-label">Pengeluaran disetujui · {{ $periodShortLabel }}</div>
                <div class="stat-value">Rp {{ number_format($approvedExpenseTotal, 0, ',', '.') }}</div>
                <div class="stat-note">Biaya operasional yang telah disetujui</div>
                <span class="stat-link-hint">Lihat rincian <span aria-hidden="true">→</span></span>
            </a>
            <a class="stat-card stat-card-link" href="{{ route('customer-invoices.index', ['status' => 'unpaid']) }}">
                <div class="stat-icon icon-amber"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 5h14v14H5z"/><path d="M8 9h8M8 13h5"/></svg></div>
                <div class="stat-label">Invoice belum lunas</div>
                <div class="stat-value">{{ number_format($unpaidInvoiceCount, 0, ',', '.') }} <span class="stat-unit">invoice</span></div>
                <div class="stat-note">Riwayat, rincian, cetak, dan pembayaran</div>
                <span class="stat-link-hint">Buka daftar invoice <span aria-hidden="true">→</span></span>
            </a>
            <a class="stat-card stat-card-link" href="{{ route('customer-payments.index') }}">
                <div class="stat-icon icon-blue"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 7h12v12"/><path d="m19 7-9 9-4-4-4 4"/><path d="M3 20h18"/></svg></div>
                <div class="stat-label">Pembayaran pelanggan · {{ $periodShortLabel }}</div>
                <div class="stat-value">Rp {{ number_format($cashReceivedTotal, 0, ',', '.') }}</div>
                <div class="stat-note">Catatan pembayaran transfer dan tunai</div>
                <span class="stat-link-hint">Buka riwayat pembayaran <span aria-hidden="true">→</span></span>
            </a>
        @elseif ($canViewBusinessReports)
            <a class="stat-card stat-card-link" href="{{ route('reports.index') }}">
                <div class="stat-icon icon-green"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3v18m5-14.5c0-1.4-2-2.5-5-2.5s-5 1.1-5 2.5 2 2.5 5 2.5 5 1.1 5 2.5-2 2.5-5 2.5-5 1.1-5 2.5 2 2.5 5 2.5 5-1.1 5-2.5"/></svg></div>
                <div class="stat-label">Pendapatan perjalanan disetujui · bulan ini</div>
                <div class="stat-value">Rp {{ number_format($approvedRevenueTotal, 0, ',', '.') }}</div>
                <div class="stat-note">Nilai usaha dari perjalanan yang diverifikasi Keuangan</div>
                <span class="stat-link-hint">Lihat rincian <span aria-hidden="true">→</span></span>
            </a>
            <a class="stat-card stat-card-link" href="{{ route('reports.index') }}">
                <div class="stat-icon icon-blue"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 7h12v12"/><path d="m19 7-9 9-4-4-4 4"/><path d="M3 20h18"/></svg></div>
                <div class="stat-label">Uang masuk · bulan ini</div>
                <div class="stat-value">Rp {{ number_format($cashReceivedTotal, 0, ',', '.') }}</div>
                <div class="stat-note">Pembayaran pelanggan dan pengembalian sisa LPJ (Rp {{ number_format($fundReturnedTotal, 0, ',', '.') }})</div>
                <span class="stat-link-hint">Lihat rincian <span aria-hidden="true">&#8594;</span></span>
            </a>
        @endif
        @unless ($canReview)
            <a class="stat-card stat-card-link" href="{{ $canViewBusinessReports ? route('reports.index') : route('expenses.index', ['status' => 'approved']) }}">
                <div class="stat-icon icon-green"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 3.5h12v17l-3-1.8-3 1.8-3-1.8-3 1.8z"/><path d="M9 8h6m-6 4h6m-6 4h3"/></svg></div>
                <div class="stat-label">Pengeluaran disetujui · bulan ini</div>
                <div class="stat-value">Rp {{ number_format($approvedExpenseTotal, 0, ',', '.') }}</div>
                <div class="stat-note">Hanya transaksi yang telah disetujui</div>
                <span class="stat-link-hint">Lihat rincian <span aria-hidden="true">&#8594;</span></span>
            </a>
        @endunless
        <a class="stat-card stat-card-link" href="{{ $canReview || $canViewBusinessReports ? route('reports.index') : route('deliveries.index') }}">
            <div class="stat-icon icon-amber"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="8.5"/><path d="M12 7v5l3 2"/></svg></div>
            <div class="stat-label">{{ $canReview ? 'Menunggu tinjauan' : ($canViewOperationalRecords ? 'Perlu ditindaklanjuti' : 'Menunggu pemeriksaan Keuangan') }}</div>
            <div class="stat-value">
                @if ($canReview)
                    {{ number_format($pendingApprovalCount + $pendingLpjCount + $unpaidInvoiceCount, 0, ',', '.') }}
                @else
                    {{ number_format($pendingExpenseCount + ($canViewOperationalRecords ? $pendingWorkLogCount + $pendingDeliveryCount : 0) + $pendingDeliveryReviewCount, 0, ',', '.') }}
                @endif
                <span class="stat-unit">catatan</span>
            </div>
            <div class="stat-note">
                @if (auth()->user()->role === 'owner')
                    {{ number_format($pendingExpenseCount, 0, ',', '.') }} pengeluaran menunggu
                @elseif ($canReview)
                    {{ number_format($pendingApprovalCount, 0, ',', '.') }} pengajuan menunggu approval · {{ number_format($pendingLpjCount, 0, ',', '.') }} LPJ belum selesai · {{ number_format($unpaidInvoiceCount, 0, ',', '.') }} invoice belum lunas
                @elseif ($canViewOperationalRecords)
                    {{ number_format($pendingDeliveryCount, 0, ',', '.') }} perjalanan belum selesai · {{ number_format($pendingExpenseCount, 0, ',', '.') }} pengeluaran · {{ number_format($pendingWorkLogCount, 0, ',', '.') }} aktivitas alat
                @else
                    {{ number_format($pendingDeliveryCount, 0, ',', '.') }} muat-bongkar · {{ number_format($pendingExpenseCount, 0, ',', '.') }} pengeluaran · {{ number_format($pendingWorkLogCount, 0, ',', '.') }} aktivitas alat
                @endif
            </div>
            <span class="stat-link-hint">{{ $canReview || $canViewBusinessReports ? 'Lihat ringkasan' : 'Lihat perjalanan' }} <span aria-hidden="true">&#8594;</span></span>
        </a>
        @can('view-operational-records')
            <a class="stat-card stat-card-link" href="{{ route('equipment.index', ['status' => 'active']) }}">
                <div class="stat-icon icon-blue"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M8 4h8l1 3 3 2v8h-3l-1 3H8l-1-3H4V9l3-2z"/><circle cx="12" cy="12" r="2.5"/></svg></div>
                <div class="stat-label">Unit aktif</div>
                <div class="stat-value">{{ number_format($activeEquipmentCount, 0, ',', '.') }} <span class="stat-unit">unit</span></div>
                <div class="stat-note">Alat yang tersedia untuk dicatat</div>
                <span class="stat-link-hint">Lihat unit <span aria-hidden="true">→</span></span>
            </a>
            <a class="stat-card stat-card-link" href="{{ route('deliveries.index') }}">
                <div class="stat-icon icon-purple"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 7h12v10H3zM15 10h4l3 3v4h-7z"/><circle cx="7" cy="18" r="1.5"/><circle cx="18" cy="18" r="1.5"/></svg></div>
                <div class="stat-label">Perjalanan hari ini</div>
                <div class="stat-value">{{ number_format($todayDeliveryCount, 0, ',', '.') }} <span class="stat-unit">catatan</span></div>
                <div class="stat-note">{{ number_format($todayWorkLogCount, 0, ',', '.') }} aktivitas alat dilaporkan hari ini</div>
                <span class="stat-link-hint">Lihat perjalanan <span aria-hidden="true">→</span></span>
            </a>
        @endcan
        </section>
    </details>
    @endunless

    @if ($canViewBusinessReports && $budgetAlerts->isNotEmpty())
        <section class="panel" aria-labelledby="budget-alerts-heading">
            <div class="panel-heading">
                <div>
                    <h3 id="budget-alerts-heading">Perhatian anggaran bulan ini</h3>
                    <p class="muted">Dihitung dari pengeluaran yang sudah disetujui. Peringatan tidak memblokir pengajuan.</p>
                </div>
                @if ($canReview)
                    <a class="text-link" href="{{ route('budgets.index', ['month' => now()->format('Y-m')]) }}">Kelola anggaran →</a>
                @endif
            </div>
            @foreach ($budgetAlerts as $status)
                <div class="alert {{ $status['status'] === 'exceeded' ? 'alert-error' : 'alert-info' }}" role="status">
                    <strong>{{ $status['status'] === 'exceeded' ? 'Anggaran terlampaui' : ($status['status'] === 'limit_reached' ? 'Batas anggaran tercapai' : 'Mendekati batas anggaran') }} · {{ $status['budget']->category->name }}</strong>
                    <p>
                        Terpakai {{ $status['percentage'] }}% (Rp {{ number_format($status['actual'], 0, ',', '.') }})
                        dari Rp {{ number_format($status['budget']->amount, 0, ',', '.') }}.
                    </p>
                </div>
            @endforeach
        </section>
    @endif

    <details class="dashboard-recent" open data-dashboard-mobile-collapse>
        <summary class="dashboard-disclosure-summary">
            <span class="dashboard-disclosure-copy">
                <strong>Catatan terbaru</strong>
                <small>Perjalanan, pengeluaran, dan aktivitas sesuai peran Anda</small>
            </span>
            <span class="dashboard-disclosure-chevron" aria-hidden="true">⌄</span>
        </summary>
        <section class="content-grid">
        @can('submit-deliveries')
        <article class="panel">
            <div class="panel-heading">
                <div><h3>Muat-bongkar terbaru</h3><p class="muted">Catatan perjalanan dan jumlah yang dikirim dari lapangan</p></div>
                <a class="text-link" href="{{ route('deliveries.index') }}">Lihat semua →</a>
            </div>
            @if ($recentDeliveries->isEmpty())
                <div class="empty-state"><span>▤</span><strong>Belum ada catatan perjalanan</strong><p>Perjalanan yang dicatat dari lapangan akan muncul di sini.</p></div>
            @else
                <div class="record-list">
                    @foreach ($recentDeliveries as $delivery)
                        <div class="panel">
                            <div class="record-heading">
                                <div>
                                    <h2>{{ $delivery->order->customer_name }} · {{ $delivery->vehicle_plate }}</h2>
                                    <p class="muted">{{ $delivery->order->material_name }} · {{ $delivery->delivery_date->format('d M Y') }} · {{ $delivery->submitter->name }}</p>
                                </div>
                                <span class="badge {{ $delivery->statusBadgeClass() }}">{{ $delivery->statusLabel() }}</span>
                            </div>
                            <div class="order-metrics">
                                <div><span>Muat</span><strong>{{ number_format((float) $delivery->loaded_quantity, 2, ',', '.') }} {{ $delivery->order->unitLabel() }}</strong></div>
                                <div><span>Bongkar</span><strong>{{ number_format((float) $delivery->unloaded_quantity, 2, ',', '.') }} {{ $delivery->order->unitLabel() }}</strong></div>
                                <div>
                                    <span>Pendapatan perjalanan</span>
                                    <strong>
                                        @if ($delivery->status === \App\Models\Delivery::STATUS_APPROVED)
                                            Rp {{ number_format((int) $delivery->revenue_amount, 0, ',', '.') }}
                                        @elseif ($delivery->status === \App\Models\Delivery::STATUS_AWAITING_REVIEW)
                                            Menunggu verifikasi
                                        @elseif ($delivery->status === \App\Models\Delivery::STATUS_REJECTED)
                                            Perlu diperbaiki
                                        @else
                                            Belum final
                                        @endif
                                    </strong>
                                </div>
                                <div><span>Sopir/operator</span><strong>{{ $delivery->driver_name }}</strong></div>
                            </div>
                            @if ($delivery->note)
                                <p class="muted">Catatan: {{ $delivery->note }}</p>
                            @endif
                            @if ($delivery->review_note)
                                <p class="review-note">Catatan pemeriksaan: {{ $delivery->review_note }}</p>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endif
        </article>
        @endcan
        <article class="panel">
            <div class="panel-heading">
                <div><h3>Pengeluaran terbaru</h3><p class="muted">Catatan yang paling baru dikirim</p></div>
                <a class="text-link" href="{{ route('expenses.index') }}">Lihat semua →</a>
            </div>
            @if ($recentExpenses->isEmpty())
                <div class="empty-state"><span>↗</span><strong>Belum ada pengeluaran</strong><p>Pengajuan baru akan muncul di sini.</p></div>
            @else
                <div class="table-wrap">
                    <table>
                        <thead><tr><th>Tanggal &amp; keterangan</th><th>Unit</th><th>Jumlah</th><th>Status</th></tr></thead>
                        <tbody>
                        @foreach ($recentExpenses as $expense)
                            <tr>
                                <td><strong>{{ $expense->category->name }}</strong><small>{{ $expense->expense_date->format('d M Y') }} · {{ $expense->description }}</small></td>
                                <td>{{ $expense->equipment?->code ?? 'Umum' }}</td>
                                <td class="amount">Rp {{ number_format($expense->amount, 0, ',', '.') }}</td>
                                <td><span class="badge badge-{{ $expense->status }}">{{ ['pending' => 'Menunggu', 'approved' => 'Disetujui', 'rejected' => 'Ditolak'][$expense->status] }}</span></td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </article>
        @can('view-operational-records')
        <article class="panel">
            <div class="panel-heading">
                <div><h3>Aktivitas alat terbaru</h3><p class="muted">Laporan jam operasional</p></div>
                <a class="text-link" href="{{ route('work-logs.index') }}">Lihat semua →</a>
            </div>
            @if ($recentWorkLogs->isEmpty())
                <div class="empty-state"><span>◷</span><strong>Belum ada aktivitas</strong><p>Laporan operator akan muncul di sini.</p></div>
            @else
                <div class="activity-list">
                @foreach ($recentWorkLogs as $log)
                    <div class="activity-item">
                        <span class="activity-dot"></span>
                        <div>
                            <strong>{{ $log->equipment->code }} · {{ $log->equipment->name }}</strong>
                            <small>
                                {{ $log->work_date->format('d M Y') }} · Mulai {{ substr($log->start_time, 0, 5) }}
                                @if ($log->end_time !== null)
                                    – {{ $log->endDate()->format('d M Y') }} {{ substr($log->end_time, 0, 5) }} · {{ $log->durationLabel() }}
                                @else
                                    · aktivitas sedang berjalan
                                @endif
                                · {{ $log->operator->name }}
                            </small>
                        </div>
                        <span class="badge badge-{{ $log->status }}">{{ ['in_progress' => 'Sedang berjalan', 'pending' => 'Menunggu', 'approved' => 'Disetujui', 'rejected' => 'Ditolak'][$log->status] }}</span>
                    </div>
                @endforeach
                </div>
            @endif
        </article>
        @endcan
        </section>
    </details>
@endsection
