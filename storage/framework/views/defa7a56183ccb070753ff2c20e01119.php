<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?php echo e(csrf_token()); ?>">
    <title><?php echo $__env->yieldContent('title', 'Dashboard'); ?> - <?php echo e(config('app.name')); ?></title>
    <?php echo app('Illuminate\Foundation\Vite')(['resources/css/app.css', 'resources/js/app.js']); ?>
</head>
<body>
    <div class="app-shell">
        <aside class="sidebar">
            <a class="brand" href="<?php echo e(route('dashboard')); ?>">
                <span class="brand-mark">MF</span>
                <span><strong>Mining Finance</strong><small>Operations &amp; finance</small></span>
            </a>
            <div class="sidebar-label">MENU UTAMA</div>
            <nav class="main-nav" aria-label="Navigasi utama">
                <a class="<?php echo e(request()->routeIs('dashboard') ? 'active' : ''); ?>" href="<?php echo e(route('dashboard')); ?>"><span>▦</span> Ringkasan</a>
                <a class="<?php echo e(request()->routeIs('expenses.*') ? 'active' : ''); ?>" href="<?php echo e(route('expenses.index')); ?>"><span>↗</span> Pengeluaran</a>
                <a class="<?php echo e(request()->routeIs('work-logs.*') ? 'active' : ''); ?>" href="<?php echo e(route('work-logs.index')); ?>"><span>◷</span> Aktivitas alat</a>
                <?php if (app(\Illuminate\Contracts\Auth\Access\Gate::class)->check('review-finance')): ?>
                    <a class="<?php echo e(request()->routeIs('reports.*') ? 'active' : ''); ?>" href="<?php echo e(route('reports.index')); ?>"><span>▤</span> Laporan</a>
                    <a class="<?php echo e(request()->routeIs('equipment.*') ? 'active' : ''); ?>" href="<?php echo e(route('equipment.index')); ?>"><span>⚙</span> Data unit</a>
                <?php endif; ?>
            </nav>
            <div class="sidebar-bottom">
                <div class="user-card">
                    <div class="avatar"><?php echo e(strtoupper(substr(auth()->user()->name, 0, 1))); ?></div>
                    <div class="user-meta"><strong><?php echo e(auth()->user()->name); ?></strong><small><?php echo e(['admin' => 'Administrator', 'finance' => 'Keuangan', 'operator' => 'Operator'][auth()->user()->role] ?? 'Pengguna'); ?></small></div>
                </div>
                <form method="POST" action="<?php echo e(route('logout')); ?>">
                    <?php echo csrf_field(); ?>
                    <button class="logout-button" type="submit">Keluar dari akun</button>
                </form>
            </div>
        </aside>

        <main class="main-content">
            <header class="topbar">
                <div>
                    <span class="eyebrow">SISTEM OPERASIONAL TAMBANG</span>
                    <h1><?php echo $__env->yieldContent('heading', 'Ringkasan'); ?></h1>
                </div>
                <div class="topbar-date"><?php echo e(now()->translatedFormat('l, d F Y')); ?></div>
            </header>

            <?php if(session('success')): ?>
                <div class="alert alert-success" role="status"><?php echo e(session('success')); ?></div>
            <?php endif; ?>
            <?php if($errors->any()): ?>
                <div class="alert alert-error" role="alert">
                    <strong>Data belum dapat disimpan.</strong>
                    <ul><?php $__currentLoopData = $errors->all(); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $error): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><li><?php echo e($error); ?></li><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?></ul>
                </div>
            <?php endif; ?>

            <?php echo $__env->yieldContent('content'); ?>
        </main>
    </div>
</body>
</html>
<?php /**PATH C:\laragon\www\MiningFinanceSystem\resources\views/layouts/app.blade.php ENDPATH**/ ?>