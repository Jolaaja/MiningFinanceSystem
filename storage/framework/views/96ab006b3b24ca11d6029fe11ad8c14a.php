<?php $__env->startSection('title', 'Pengeluaran'); ?>
<?php $__env->startSection('heading', 'Pengeluaran operasional'); ?>

<?php $__env->startSection('content'); ?>
    <div class="page-intro page-intro-between">
        <p class="muted">Catat biaya lapangan dan pantau status persetujuannya.</p>
        <a class="button button-primary" href="<?php echo e(route('expenses.create')); ?>">＋ Catat pengeluaran</a>
    </div>
    <section class="panel">
        <form method="GET" class="filter-row">
            <label for="status-filter">Status</label>
            <select id="status-filter" name="status" onchange="this.form.submit()">
                <option value="">Semua status</option>
                <?php $__currentLoopData = $statuses; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $value => $label): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <option value="<?php echo e($value); ?>" <?php if(request('status') === $value): echo 'selected'; endif; ?>><?php echo e($label); ?></option>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
            </select>
            <?php if(request('status')): ?><a class="text-link" href="<?php echo e(route('expenses.index')); ?>">Hapus filter</a><?php endif; ?>
        </form>
        <?php if($expenses->isEmpty()): ?>
            <div class="empty-state"><span>↗</span><strong>Belum ada data pengeluaran</strong><p>Mulai dengan mencatat pengeluaran pertama.</p></div>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Tanggal</th><th>Kategori &amp; keterangan</th><th>Unit</th><th>Pengaju</th><th>Jumlah</th><th>Status</th><th>Bukti / tindakan</th></tr></thead>
                    <tbody>
                    <?php $__currentLoopData = $expenses; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $expense): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <tr>
                            <td><?php echo e($expense->expense_date->format('d M Y')); ?></td>
                            <td><strong><?php echo e($expense->category->name); ?></strong><small><?php echo e($expense->description); ?></small><?php if($expense->evidence_missing_reason): ?><small class="evidence-note">Tanpa bukti: <?php echo e($expense->evidence_missing_reason); ?></small><?php endif; ?></td>
                            <td><?php echo e($expense->equipment?->code ?? 'Umum'); ?></td>
                            <td><?php echo e($expense->submitter->name); ?></td>
                            <td class="amount">Rp <?php echo e(number_format($expense->amount, 0, ',', '.')); ?></td>
                            <td><span class="badge badge-<?php echo e($expense->status); ?>"><?php echo e($statuses[$expense->status]); ?></span><?php if($expense->review_note): ?><small class="review-note"><?php echo e($expense->review_note); ?></small><?php endif; ?></td>
                            <td>
                                <div class="table-actions">
                                    <?php if($expense->evidence_path): ?><a class="text-link" href="<?php echo e(route('expenses.evidence', $expense)); ?>" target="_blank" rel="noopener">Lihat bukti</a><?php endif; ?>
                                    <?php if($canReview && $expense->status === 'pending'): ?>
                                        <form method="POST" action="<?php echo e(route('expenses.review', $expense)); ?>" class="review-form">
                                            <?php echo csrf_field(); ?>
                                            <input name="review_note" maxlength="1000" placeholder="Catatan jika ditolak">
                                            <button class="button button-small button-primary" name="status" value="approved">Setujui</button>
                                            <button class="button button-small button-danger" name="status" value="rejected">Tolak</button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </tbody>
                </table>
            </div>
            <div class="pagination-wrap"><?php echo e($expenses->links()); ?></div>
        <?php endif; ?>
    </section>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\laragon\www\MiningFinanceSystem\resources\views/expenses/index.blade.php ENDPATH**/ ?>