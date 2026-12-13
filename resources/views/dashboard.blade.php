@extends('layouts.app')

@section('title', 'Ringkasan')
@section('heading', 'Ringkasan operasional')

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
                    Verifikasi pendapatan perjalanan, catat pembayaran pelanggan, dan pantau laporan serta bukti operasional.
                @else
                    Kelola pesanan, kendaraan dan unit, lalu catat perjalanan serta aktivitas lapangan.
                @endif
            </p>
            <a class="text-link" href="{{ route('user-guide.index') }}">Lihat panduan penggunaan sesuai peran →</a>
        </div>
        <div class="dashboard-actions">
            @can('submit-deliveries')
                <a class="button button-primary dashboard-primary-action" href="{{ route('deliveries.create') }}"><svg class="button-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 7h12v10H3zM15 10h4l3 3v4h-7z"/><circle cx="7" cy="18" r="1.5"/><circle cx="18" cy="18" r="1.5"/></svg>Catat muat-bongkar</a>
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

    <details class="dashboard-stats" open data-dashboard-mobile-collapse>
        <summary class="dashboard-disclosure-summary">
            <span class="dashboard-disclosure-copy">
                <strong>Ringkasan cepat</strong>
                <small>{{ number_format($pendingExpenseCount + ($canViewOperationalRecords ? $pendingWorkLogCount + $pendingDeliveryCount : 0) + $pendingDeliveryReviewCount, 0, ',', '.') }} catatan perlu ditindaklanjuti</small>
            </span>
            <span class="dashboard-disclosure-chevron" aria-hidden="true">⌄</span>
        </summary>
        <section class="stat-grid" aria-label="Statistik ringkasan">
        @if ($canViewBusinessReports)
            <article class="stat-card">
                <div class="stat-icon icon-green"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3v18m5-14.5c0-1.4-2-2.5-5-2.5s-5 1.1-5 2.5 2 2.5 5 2.5 5 1.1 5 2.5-2 2.5-5 2.5-5 1.1-5 2.5 2 2.5 5 2.5 5-1.1 5-2.5"/></svg></div>
                <div class="stat-label">Pendapatan perjalanan disetujui · bulan ini</div>
                <div class="stat-value">Rp {{ number_format($approvedRevenueTotal, 0, ',', '.') }}</div>
                <div class="stat-note">Nilai usaha dari perjalanan yang diverifikasi Keuangan</div>
            </article>
            <article class="stat-card">
                <div class="stat-icon icon-blue"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 7h12v12"/><path d="m19 7-9 9-4-4-4 4"/><path d="M3 20h18"/></svg></div>
                <div class="stat-label">Uang masuk · bulan ini</div>
                <div class="stat-value">Rp {{ number_format($cashReceivedTotal, 0, ',', '.') }}</div>
                <div class="stat-note">Pembayaran pelanggan dan pengembalian sisa LPJ (Rp {{ number_format($fundReturnedTotal, 0, ',', '.') }})</div>
            </article>
        @endif
        <article class="stat-card">
            <div class="stat-icon icon-green"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 3.5h12v17l-3-1.8-3 1.8-3-1.8-3 1.8z"/><path d="M9 8h6m-6 4h6m-6 4h3"/></svg></div>
            <div class="stat-label">Pengeluaran disetujui · bulan ini</div>
            <div class="stat-value">Rp {{ number_format($approvedExpenseTotal, 0, ',', '.') }}</div>
            <div class="stat-note">Hanya transaksi yang telah disetujui</div>
        </article>
        <article class="stat-card">
            <div class="stat-icon icon-amber"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="8.5"/><path d="M12 7v5l3 2"/></svg></div>
            <div class="stat-label">{{ $canReview ? 'Menunggu tinjauan' : ($canViewOperationalRecords ? 'Perlu ditindaklanjuti' : 'Menunggu pemeriksaan Keuangan') }}</div>
            <div class="stat-value">{{ number_format($pendingExpenseCount + ($canViewOperationalRecords ? $pendingWorkLogCount + $pendingDeliveryCount : 0) + $pendingDeliveryReviewCount, 0, ',', '.') }} <span class="stat-unit">catatan</span></div>
            <div class="stat-note">
                @if (auth()->user()->role === 'owner')
                    {{ number_format($pendingExpenseCount, 0, ',', '.') }} pengeluaran menunggu
                @elseif ($canReview)
                    {{ number_format($pendingDeliveryReviewCount, 0, ',', '.') }} pendapatan perjalanan · {{ number_format($pendingExpenseCount, 0, ',', '.') }} pengeluaran
                @elseif ($canViewOperationalRecords)
                    {{ number_format($pendingDeliveryCount, 0, ',', '.') }} perjalanan belum selesai · {{ number_format($pendingExpenseCount, 0, ',', '.') }} pengeluaran · {{ number_format($pendingWorkLogCount, 0, ',', '.') }} aktivitas alat
                @else
                    {{ number_format($pendingDeliveryCount, 0, ',', '.') }} muat-bongkar · {{ number_format($pendingExpenseCount, 0, ',', '.') }} pengeluaran · {{ number_format($pendingWorkLogCount, 0, ',', '.') }} aktivitas alat
                @endif
            </div>
        </article>
        @can('view-operational-records')
            <article class="stat-card">
                <div class="stat-icon icon-blue"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M8 4h8l1 3 3 2v8h-3l-1 3H8l-1-3H4V9l3-2z"/><circle cx="12" cy="12" r="2.5"/></svg></div>
                <div class="stat-label">Unit aktif</div>
                <div class="stat-value">{{ number_format($activeEquipmentCount, 0, ',', '.') }} <span class="stat-unit">unit</span></div>
                <div class="stat-note">Alat yang tersedia untuk dicatat</div>
            </article>
            <article class="stat-card">
                <div class="stat-icon icon-purple"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 7h12v10H3zM15 10h4l3 3v4h-7z"/><circle cx="7" cy="18" r="1.5"/><circle cx="18" cy="18" r="1.5"/></svg></div>
                <div class="stat-label">Perjalanan hari ini</div>
                <div class="stat-value">{{ number_format($todayDeliveryCount, 0, ',', '.') }} <span class="stat-unit">catatan</span></div>
                <div class="stat-note">{{ number_format($todayWorkLogCount, 0, ',', '.') }} aktivitas alat dilaporkan hari ini</div>
            </article>
        @endcan
        </section>
    </details>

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
