<?php $__env->startSection('title', 'Catat pengeluaran'); ?>
<?php $__env->startSection('heading', 'Catat pengeluaran'); ?>

<?php $__env->startSection('content'); ?>
    <div class="page-intro"><p class="muted">Pengajuan akan berstatus menunggu sampai diperiksa oleh tim keuangan.</p></div>
    <section class="panel form-panel">
        <form method="POST" action="<?php echo e(route('expenses.store')); ?>" enctype="multipart/form-data" class="form-stack">
            <?php echo csrf_field(); ?>
            <div class="form-grid">
                <div class="field">
                    <label for="expense_category_id">Kategori pengeluaran <span class="required">*</span></label>
                    <select id="expense_category_id" name="expense_category_id" required>
                        <option value="">Pilih kategori</option>
                        <?php $__currentLoopData = $categories; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $category): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($category->id); ?>" <?php if(old('expense_category_id') == $category->id): echo 'selected'; endif; ?>><?php echo e($category->name); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
                <div class="field">
                    <label for="equipment_id">Unit terkait <span class="optional">(opsional)</span></label>
                    <select id="equipment_id" name="equipment_id">
                        <option value="">Pengeluaran umum</option>
                        <?php $__currentLoopData = $equipment; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $unit): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($unit->id); ?>" <?php if(old('equipment_id') == $unit->id): echo 'selected'; endif; ?>><?php echo e($unit->code); ?> — <?php echo e($unit->name); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
                <div class="field">
                    <label for="amount">Jumlah (Rp) <span class="required">*</span></label>
                    <input id="amount" name="amount" type="number" min="1" step="1" value="<?php echo e(old('amount')); ?>" placeholder="Contoh: 250000" required>
                </div>
                <div class="field">
                    <label for="expense_date">Tanggal transaksi <span class="required">*</span></label>
                    <input id="expense_date" name="expense_date" type="date" max="<?php echo e(today()->toDateString()); ?>" value="<?php echo e(old('expense_date', today()->toDateString())); ?>" required>
                </div>
                <div class="field field-full">
                    <label for="description">Keterangan <span class="required">*</span></label>
                    <textarea id="description" name="description" rows="4" maxlength="2000" placeholder="Jelaskan kebutuhan atau rincian pengeluaran..." required><?php echo e(old('description')); ?></textarea>
                </div>
                <div class="field field-full">
                    <label for="evidence">Foto nota / bukti transaksi <span class="optional">(wajib jika tersedia · JPG, PNG, WebP maks. 5 MB)</span></label>
                    <input id="evidence" name="evidence" type="file" accept="image/jpeg,image/png,image/webp">
                </div>
                <div class="field field-full">
                    <label for="evidence_missing_reason">Alasan tanpa foto bukti <span class="optional">(wajib jika tidak mengunggah foto)</span></label>
                    <textarea id="evidence_missing_reason" name="evidence_missing_reason" rows="2" maxlength="500" placeholder="Contoh: transaksi tunai di lokasi tanpa nota"><?php echo e(old('evidence_missing_reason')); ?></textarea>
                </div>
            </div>
            <div class="form-actions"><a class="button button-quiet" href="<?php echo e(route('expenses.index')); ?>">Batal</a><button class="button button-primary" type="submit">Kirim untuk ditinjau <span>→</span></button></div>
        </form>
    </section>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH C:\laragon\www\MiningFinanceSystem\resources\views/expenses/create.blade.php ENDPATH**/ ?>