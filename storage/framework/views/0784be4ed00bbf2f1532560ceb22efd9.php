<?php $__env->startSection('title', 'Laporan bulanan'); ?>
<?php $__env->startSection('heading', 'Laporan keuangan'); ?>

<?php $__env->startSection('content'); ?>
    <div class="page-intro page-intro-between">
        <p class="muted">Rekap pengeluaran, status pengajuan, kategori, dan unit per bulan.</p>
        <a class="button button-primary" href="<?php echo e(route('reports.export', ['month' => $month])); ?>">↓ Unduh CSV</a>
    </div>
    <section class="panel report-filter">
        <form method="GET" action="<?php echo e(route('reports.index')); ?>" class="filter-row">
            <label for="month">Periode laporan</label>
            <input id="month" name="month" type="month" value="<?php echo e($month); ?>" required>
            <button class="button button-secondary button-small" type="submit">Tampilkan</button>
        </form>
    </section>

    <section class="stat-grid report-stats">
        <article class="stat-card">
            <div class="stat-icon icon-green">Rp</div>
            <div class="stat-label">Total disetujui</div>
            <div class="stat-value">Rp <?php echo e(number_format($approvedTotal, 0, ',', '.')); ?></div>
            <div class="stat-note">Untuk periode <?php echo e(\Carbon\Carbon::parse($month.'-01')->translatedFormat('F Y')); ?></div>
        </article>
        <article class="stat-card">
            <div class="stat-icon icon-amber">◷</div>
            <div class="stat-label">Menunggu tinjauan</div>
            <div class="stat-value"><?php echo e(number_format($pendingCount, 0, ',', '.')); ?> <span class="stat-unit">pengajuan</span></div>
            <div class="stat-note">Belum masuk ke total disetujui</div>
        </article>
    </section>

    <section class="report-grid">
        <article class="panel">
            <div class="panel-heading"><div><h3>Pengeluaran per kategori</h3><p class="muted">Transaksi yang disetujui</p></div></div>
            <?php $__empty_1 = true; $__currentLoopData = $byCategory; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $item): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                <div class="report-line"><span><?php echo e($item->category->name); ?></span><strong>Rp <?php echo e(number_format($item->total, 0, ',', '.')); ?></strong></div>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                <p class="muted">Belum ada transaksi disetujui pada periode ini.</p>
            <?php endif; ?>
        </article>
        <article class="panel">
            <div class="panel-heading"><div><h3>Pengeluaran per unit</h3><p class="muted">Biaya yang dapat dikaitkan ke alat</p></div></div>
            <?php $__empty_1 = true; $__currentLoopData = $byEquipment; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $item): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                <div class="report-line"><span><?php echo e($item->equipment?->code ?? 'Pengeluaran umum'); ?></span><strong>Rp <?php echo e(number_format($item->total, 0, ',', '.')); ?></strong></div>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                <p class="muted">Belum ada transaksi disetujui pada periode ini.</p>
            <?php endif; ?>
        </article>
    </section>

    <section class="panel report-daily">
        <div class="panel-heading"><div><h3>Rekap harian</h3><p class="muted">Total transaksi yang disetujui per tanggal</p></div></div>
        <?php $__empty_1 = true; $__currentLoopData = $byDay; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $item): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
            <div class="report-line"><span><?php echo e(\Carbon\Carbon::parse($item->expense_date)->translatedFormat('d F Y')); ?></span><strong>Rp <?php echo e(number_format($item->total, 0, ',', '.')); ?></strong></div>
        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
            <p class="muted">Belum ada transaksi disetujui pada periode ini.</p>
        <?php endif; ?>
    </section>

    <section class="panel">
        <div class="panel-heading"><div><h3>Daftar transaksi</h3><p class="muted">Termasuk pengajuan menunggu dan ditolak</p></div></div>
        <?php if($expenses->isEmpty()): ?>
            <div class="empty-state"><span>▤</span><strong>Belum ada transaksi</strong><p>Data akan muncul setelah pengeluaran dicatat.</p></div>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Tanggal</th><th>Kategori &amp; keterangan</th><th>Unit</th><th>Pengaju</th><th>Jumlah</th><th>Status</th></tr></thead>
                    <tbody><?php $__currentLoopData = $expenses; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $expense): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <tr>
                            <td><?php echo e($expense->expense_date->format('d M Y')); ?></td>
                            <td><strong><?php echo e($expense->category->name); ?></strong><small><?php echo e($expense->description); ?></small></td>
                            <td><?php echo e($expense->equipment?->code ?? 'Umum'); ?></td>
                            <td><?php echo e($expense->submitter->name); ?></td>
                            <td class="amount">Rp <?php echo e(number_format($expense->amount, 0, ',', '.')); ?></td>
                            <td><span class="badge badge-<?php echo e($expense->status); ?>"><?php echo e(['pending' => 'Menunggu', 'approved' => 'Disetujui', 'rejected' => 'Ditolak'][$expense->status]); ?></span></td>
                        </tr>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?></tbody>
                </table>
            </div>
            <div class="pagination-wrap"><?php echo e($expenses->links()); ?></div>
        <?php endif; ?>
    </section>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\laragon\www\MiningFinanceSystem\resources\views/reports/index.blade.php ENDPATH**/ ?>