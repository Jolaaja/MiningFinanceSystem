<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EquipmentController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\WorkLogController;
use App\Http\Middleware\EnsureUserIsActive;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard');

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])
        ->middleware('throttle:login')
        ->name('login.store');
});

Route::middleware(['auth', EnsureUserIsActive::class])->group(function (): void {
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::get('/notifikasi', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('/notifikasi/jumlah-belum-dibaca', [NotificationController::class, 'unreadCount'])
        ->name('notifications.unread-count');
    Route::post('/notifikasi/baca-semua', [NotificationController::class, 'markAllAsRead'])
        ->name('notifications.read-all');
    Route::post('/notifikasi/{notification}/buka', [NotificationController::class, 'open'])
        ->name('notifications.open');

    Route::get('/pengeluaran', [ExpenseController::class, 'index'])->name('expenses.index');
    Route::get('/pengeluaran/baru', [ExpenseController::class, 'create'])->name('expenses.create');
    Route::post('/pengeluaran', [ExpenseController::class, 'store'])->name('expenses.store');
    Route::get('/pengeluaran/{expense}/ajukan-ulang', [ExpenseController::class, 'resubmit'])->name('expenses.resubmit');
    Route::post('/pengeluaran/{expense}/ajukan-ulang', [ExpenseController::class, 'storeResubmission'])->name('expenses.resubmit.store');
    Route::post('/pengeluaran/{expense}/tinjau', [ExpenseController::class, 'review'])
        ->middleware('can:review-finance')
        ->name('expenses.review');
    Route::get('/pengeluaran/{expense}/bukti', [ExpenseController::class, 'evidence'])->name('expenses.evidence');
    Route::get('/laporan', ReportController::class)
        ->middleware('can:review-finance')
        ->name('reports.index');
    Route::get('/laporan/unduh', [ReportController::class, 'export'])
        ->middleware('can:review-finance')
        ->name('reports.export');

    Route::get('/aktivitas-alat', [WorkLogController::class, 'index'])->name('work-logs.index');
    Route::get('/aktivitas-alat/baru', [WorkLogController::class, 'create'])->name('work-logs.create');
    Route::post('/aktivitas-alat', [WorkLogController::class, 'store'])->name('work-logs.store');
    Route::get('/aktivitas-alat/{workLog}/ajukan-ulang', [WorkLogController::class, 'resubmit'])->name('work-logs.resubmit');
    Route::post('/aktivitas-alat/{workLog}/ajukan-ulang', [WorkLogController::class, 'storeResubmission'])->name('work-logs.resubmit.store');
    Route::post('/aktivitas-alat/{workLog}/tinjau', [WorkLogController::class, 'review'])
        ->middleware('can:review-finance')
        ->name('work-logs.review');
    Route::get('/aktivitas-alat/{workLog}/bukti', [WorkLogController::class, 'evidence'])->name('work-logs.evidence');

    Route::middleware('can:review-finance')->group(function (): void {
        Route::get('/unit', [EquipmentController::class, 'index'])->name('equipment.index');
        Route::post('/unit', [EquipmentController::class, 'store'])->name('equipment.store');
    });

    Route::middleware('can:manage-users')->group(function (): void {
        Route::get('/pengguna', [UserController::class, 'index'])->name('users.index');
        Route::post('/pengguna', [UserController::class, 'store'])->name('users.store');
        Route::patch('/pengguna/{user}', [UserController::class, 'update'])->name('users.update');
    });
});
