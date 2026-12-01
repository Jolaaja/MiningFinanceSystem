<?php $__env->startSection('title', 'Ringkasan'); ?>
<?php $__env->startSection('heading', 'Ringkasan operasional'); ?>

<?php $__env->startSection('content'); ?>
    <section class="welcome-row">
        <div>
            <h2>Halo, <?php echo e(auth()->user()->name); ?> <span class="wave">✦</span></h2>
            <p class="muted"><?php echo e($canReview ? 'Pantau aktivitas unit dan pengeluaran perusahaan hari ini.' : 'Catat aktivitas alat dan pengeluaran operasional dengan mudah.'); ?></p>
        </div>
        <div class="action-row">
            <a class="button button-secondary" href="<?php echo e(route('work-logs.create')); ?>">＋ Catat aktivitas</a>
            <a class="button button-primary" href="<?php echo e(route('expenses.create')); ?>">＋ Catat pengeluaran</a>
        </div>
    </section>

    <section class="stat-grid" aria-label="Statistik ringkasan">
        <article class="stat-card">
            <div class="stat-icon icon-green">Rp</div>
            <div class="stat-label">Pengeluaran disetujui · bulan ini</div>
            <div class="stat-value">Rp <?php echo e(number_format($approvedExpenseTotal, 0, ',', '.')); ?></div>
            <div class="stat-note">Hanya transaksi yang telah disetujui</div>
        </article>
        <article class="stat-card">
            <div class="stat-icon icon-amber">◷</div>
            <div class="stat-label">Menunggu tinjauan</div>
            <div class="stat-value"><?php echo e(number_format($pendingExpenseCount, 0, ',', '.')); ?> <span class="stat-unit">pengajuan</span></div>
            <div class="stat-note">Pengeluaran yang belum diputuskan</div>
        </article>
        <article class="stat-card">
            <div class="stat-icon icon-blue">⚙</div>
            <div class="stat-label">Unit aktif</div>
            <div class="stat-value"><?php echo e(number_format($activeEquipmentCount, 0, ',', '.')); ?> <span class="stat-unit">unit</span></div>
            <div class="stat-note">Alat yang tersedia untuk dicatat</div>
        </article>
        <article class="stat-card">
            <div class="stat-icon icon-purple">▤</div>
            <div class="stat-label">Aktivitas hari ini</div>
            <div class="stat-value"><?php echo e(number_format($todayWorkLogCount, 0, ',', '.')); ?> <span class="stat-unit">catatan</span></div>
            <div class="stat-note">Laporan aktivitas alat</div>
        </article>
    </section>

    <section class="content-grid">
        <article class="panel">
            <div class="panel-heading">
                <div><h3>Pengeluaran terbaru</h3><p class="muted">Catatan yang paling baru dikirim</p></div>
                <a class="text-link" href="<?php echo e(route('expenses.index')); ?>">Lihat semua →</a>
            </div>
            <?php if($recentExpenses->isEmpty()): ?>
                <div class="empty-state"><span>↗</span><strong>Belum ada pengeluaran</strong><p>Pengajuan baru akan muncul di sini.</p></div>
            <?php else: ?>
                <div class="table-wrap">
                    <table>
                        <thead><tr><th>Tanggal &amp; keterangan</th><th>Unit</th><th>Jumlah</th><th>Status</th></tr></thead>
                        <tbody>
                        <?php $__currentLoopData = $recentExpenses; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $expense): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <tr>
                                <td><strong><?php echo e($expense->category->name); ?></strong><small><?php echo e($expense->expense_date->format('d M Y')); ?> · <?php echo e($expense->description); ?></small></td>
                                <td><?php echo e($expense->equipment?->code ?? 'Umum'); ?></td>
                                <td class="amount">Rp <?php echo e(number_format($expense->amount, 0, ',', '.')); ?></td>
                                <td><span class="badge badge-<?php echo e($expense->status); ?>"><?php echo e(['pending' => 'Menunggu', 'approved' => 'Disetujui', 'rejected' => 'Ditolak'][$expense->status]); ?></span></td>
                            </tr>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </article>
        <article class="panel">
            <div class="panel-heading">
                <div><h3>Aktivitas alat terbaru</h3><p class="muted">Laporan jam operasional</p></div>
                <a class="text-link" href="<?php echo e(route('work-logs.index')); ?>">Lihat semua →</a>
            </div>
            <?php if($recentWorkLogs->isEmpty()): ?>
                <div class="empty-state"><span>◷</span><strong>Belum ada aktivitas</strong><p>Laporan operator akan muncul di sini.</p></div>
            <?php else: ?>
                <div class="activity-list">
                <?php $__currentLoopData = $recentWorkLogs; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $log): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <div class="activity-item">
                        <span class="activity-dot"></span>
                        <div><strong><?php echo e($log->equipment->code); ?> · <?php echo e($log->equipment->name); ?></strong><small><?php echo e($log->work_date->format('d M Y')); ?> · <?php echo e(substr($log->start_time, 0, 5)); ?>–<?php echo e(substr($log->end_time, 0, 5)); ?> · <?php echo e($log->operator->name); ?></small></div>
                        <span class="badge badge-<?php echo e($log->status); ?>"><?php echo e(['pending' => 'Menunggu', 'approved' => 'Disetujui', 'rejected' => 'Ditolak'][$log->status]); ?></span>
                    </div>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </div>
            <?php endif; ?>
        </article>
    </section>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\laragon\www\MiningFinanceSystem\resources\views/dashboard.blade.php ENDPATH**/ ?>