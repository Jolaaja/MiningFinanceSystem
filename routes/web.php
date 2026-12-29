<?php

use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\BudgetController;
use App\Http\Controllers\CustomerInvoiceController;
use App\Http\Controllers\CustomerInvoicePaymentAllocationController;
use App\Http\Controllers\CustomerInvoicePaymentController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DeliveryController;
use App\Http\Controllers\DeliveryOrderController;
use App\Http\Controllers\DeliveryOrderPaymentController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\EquipmentController;
use App\Http\Controllers\ExpenseCategoryController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\FinanceMasterController;
use App\Http\Controllers\FundRequestController;
use App\Http\Controllers\LedgerController;
use App\Http\Controllers\LpjController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OperatorHistoryController;
use App\Http\Controllers\OtherIncomeController;
use App\Http\Controllers\PayoutAccountController;
use App\Http\Controllers\PayrollController;
use App\Http\Controllers\PhotoEvidenceController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\UserGuideController;
use App\Http\Controllers\VehicleController;
use App\Http\Controllers\VehicleRevenueController;
use App\Http\Controllers\VehicleVisitController;
use App\Http\Controllers\WorkLogController;
use App\Http\Middleware\EnsureUserIsActive;
use App\Models\VehicleVisit;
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
    Route::get('/kendaraan-masuk', [VehicleVisitController::class, 'create'])
        ->middleware('can:record-vehicle-visits')
        ->name('vehicle-visits.create');
    Route::get('/kendaraan-masuk/dt', [VehicleVisitController::class, 'create'])
        ->middleware('can:record-vehicle-visits')
        ->defaults('vehicleType', VehicleVisit::VEHICLE_DUMP_TRUCK)
        ->name('vehicle-visits.dump-truck.create');
    Route::post('/kendaraan-masuk/dt', [VehicleVisitController::class, 'store'])
        ->middleware('can:record-vehicle-visits')
        ->defaults('vehicleType', VehicleVisit::VEHICLE_DUMP_TRUCK)
        ->name('vehicle-visits.dump-truck.store');
    Route::get('/kendaraan-masuk/cd', [VehicleVisitController::class, 'create'])
        ->middleware('can:record-vehicle-visits')
        ->defaults('vehicleType', VehicleVisit::VEHICLE_COLT_DIESEL)
        ->name('vehicle-visits.colt-diesel.create');
    Route::post('/kendaraan-masuk/cd', [VehicleVisitController::class, 'store'])
        ->middleware('can:record-vehicle-visits')
        ->defaults('vehicleType', VehicleVisit::VEHICLE_COLT_DIESEL)
        ->name('vehicle-visits.colt-diesel.store');
    Route::post('/kendaraan-masuk', [VehicleVisitController::class, 'store'])
        ->middleware('can:record-vehicle-visits')
        ->name('vehicle-visits.store');
    Route::put('/kendaraan-masuk/{vehicleVisit}/keluar', [VehicleVisitController::class, 'depart'])
        ->middleware('can:record-vehicle-visits')
        ->name('vehicle-visits.depart');
    Route::get('/riwayat-pesanan-unit', [VehicleRevenueController::class, 'index'])
        ->middleware('can:view-vehicle-history')
        ->name('vehicle-revenue.index');
    Route::get('/dokumentasi-kendaraan', [VehicleVisitController::class, 'documentation'])
        ->middleware('can:record-vehicle-visits')
        ->name('vehicle-documentation.index');
    Route::get('/riwayat-pesanan-unit/{vehicleVisit}/foto/{side}', [VehicleRevenueController::class, 'photo'])
        ->middleware('can:view-vehicle-history')
        ->name('vehicle-revenue.photo');
    Route::middleware('can:review-finance')->group(function (): void {
        Route::post('/riwayat-pesanan-unit/tarif', [VehicleRevenueController::class, 'storeRate'])->name('vehicle-revenue.rates.store');
        Route::post('/riwayat-pesanan-unit/tarif/salin', [VehicleRevenueController::class, 'copyRate'])->name('vehicle-revenue.rates.copy');
        Route::post('/riwayat-pesanan-unit/kunci-rekap', [VehicleRevenueController::class, 'lockRecap'])->name('vehicle-revenue.lock');
        Route::get('/riwayat-pesanan-unit/{vehicleVisit}/rincian', [VehicleRevenueController::class, 'show'])->name('vehicle-revenue.show');
    });
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::get('/panduan', UserGuideController::class)->name('user-guide.index');
    Route::get('/notifikasi', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('/notifikasi/jumlah-belum-dibaca', [NotificationController::class, 'unreadCount'])
        ->name('notifications.unread-count');
    Route::post('/notifikasi/baca-semua', [NotificationController::class, 'markAllAsRead'])
        ->name('notifications.read-all');
    Route::post('/notifikasi/{notification}/buka', [NotificationController::class, 'open'])
        ->name('notifications.open');

    Route::get('/riwayat-aktivitas', [AuditLogController::class, 'index'])
        ->middleware('can:review-finance')
        ->name('audit-logs.index');

    Route::middleware('can:view-delivery-orders')->group(function (): void {
        Route::get('/pesanan', [DeliveryOrderController::class, 'index'])->name('delivery-orders.index');
        Route::get('/pesanan/baru', [DeliveryOrderController::class, 'create'])
            ->middleware('can:manage-delivery-orders')
            ->name('delivery-orders.create');
        Route::post('/pesanan', [DeliveryOrderController::class, 'store'])
            ->middleware('can:manage-delivery-orders')
            ->name('delivery-orders.store');
        Route::get('/pesanan/{deliveryOrder}/edit', [DeliveryOrderController::class, 'edit'])
            ->middleware('can:manage-delivery-orders')
            ->name('delivery-orders.edit');
        Route::put('/pesanan/{deliveryOrder}', [DeliveryOrderController::class, 'update'])
            ->middleware('can:manage-delivery-orders')
            ->name('delivery-orders.update');
        Route::delete('/pesanan/{deliveryOrder}', [DeliveryOrderController::class, 'destroy'])
            ->middleware('can:manage-delivery-orders')
            ->name('delivery-orders.destroy');
        Route::get('/pesanan/{deliveryOrder}', [DeliveryOrderController::class, 'show'])->name('delivery-orders.show');
        Route::post('/pesanan/{deliveryOrder}/pembayaran', [DeliveryOrderPaymentController::class, 'store'])
            ->middleware('can:manage-customer-payments')
            ->name('delivery-order-payments.store');
    });
    Route::get('/pesanan/pembayaran/{payment}/bukti', [DeliveryOrderPaymentController::class, 'evidence'])
        ->middleware('can:manage-customer-payments')
        ->name('delivery-order-payments.evidence');
    Route::middleware('can:manage-customer-invoices')->group(function (): void {
        Route::get('/invoice-pelanggan', [CustomerInvoiceController::class, 'index'])->name('customer-invoices.index');
        Route::get('/invoice-pelanggan/baru', [CustomerInvoiceController::class, 'create'])->name('customer-invoices.create');
        Route::post('/invoice-pelanggan', [CustomerInvoiceController::class, 'store'])->name('customer-invoices.store');
        Route::post('/invoice-pelanggan/{customerInvoice}/pembayaran', [CustomerInvoicePaymentController::class, 'store'])
            ->name('customer-invoices.payments.store');
        Route::get('/invoice-pelanggan/{customerInvoice}/pembayaran/{payment}/bukti', [CustomerInvoicePaymentController::class, 'evidence'])
            ->name('customer-invoices.payments.evidence');
        Route::put('/invoice-pelanggan/{customerInvoice}/alokasi-pembayaran/{payment}', [CustomerInvoicePaymentAllocationController::class, 'update'])
            ->name('customer-invoices.allocations.update');
        Route::get('/invoice-pelanggan/{customerInvoice}', [CustomerInvoiceController::class, 'show'])
            ->name('customer-invoices.show');
    });
    Route::middleware('can:manage-customer-invoices')->group(function (): void {
        Route::get('/pembayaran-pelanggan', [CustomerInvoicePaymentController::class, 'index'])->name('customer-payments.index');
        Route::get('/pembayaran-pelanggan/catat', [CustomerInvoicePaymentController::class, 'create'])->name('customer-payments.create');
        Route::post('/pembayaran-pelanggan', [CustomerInvoicePaymentController::class, 'storeGeneral'])->name('customer-payments.store');
        Route::get('/pembayaran-pelanggan/{payment}', [CustomerInvoicePaymentController::class, 'show'])->name('customer-payments.show');
    });
    Route::get('/bukti-foto/{photoEvidence}/status', [PhotoEvidenceController::class, 'status'])
        ->name('photo-evidences.status');
    Route::put('/bukti-foto/{photoEvidence}', [PhotoEvidenceController::class, 'update'])
        ->name('photo-evidences.update');

    Route::middleware('can:view-operational-records')->group(function (): void {
        Route::get('/pengiriman', [DeliveryController::class, 'index'])->name('deliveries.index');
        Route::get('/pengiriman/baru', [DeliveryController::class, 'create'])
            ->middleware('can:submit-deliveries')
            ->name('deliveries.create');
        Route::get('/pengiriman/{delivery}', [DeliveryController::class, 'show'])->name('deliveries.show');
        Route::post('/pengiriman', [DeliveryController::class, 'store'])
            ->middleware('can:submit-deliveries')
            ->name('deliveries.store');
        Route::post('/pengiriman/{delivery}/selesai', [DeliveryController::class, 'complete'])
            ->middleware('can:submit-deliveries')
            ->name('deliveries.complete');
        Route::post('/pengiriman/{delivery}/selesaikan-catatan-lama', [DeliveryController::class, 'completeLegacy'])
            ->middleware('can:submit-deliveries')
            ->name('deliveries.legacy-complete');
        Route::post('/pengiriman/{delivery}/tinjau-pendapatan', [DeliveryController::class, 'review'])
            ->middleware('can:review-finance')
            ->name('deliveries.review');
        Route::post('/pengiriman/{delivery}/ajukan-ulang', [DeliveryController::class, 'resubmitCorrection'])
            ->middleware('can:submit-deliveries')
            ->name('deliveries.resubmit');
        Route::get('/pengiriman/{delivery}/status-foto', [DeliveryController::class, 'evidenceStatus'])
            ->name('deliveries.evidence-status');
        Route::get('/pengiriman/{delivery}/bukti/{evidenceType}', [DeliveryController::class, 'evidence'])
            ->name('deliveries.evidence');
        Route::put('/pengiriman/{delivery}/bukti/{evidenceType}', [DeliveryController::class, 'updateEvidence'])
            ->middleware('can:submit-deliveries')
            ->name('deliveries.evidence.update');
    });

    Route::get('/pengeluaran', [ExpenseController::class, 'index'])
        ->middleware('can:view-expenses')
        ->name('expenses.index');
    Route::get('/pengeluaran/riwayat', [ExpenseController::class, 'history'])
        ->middleware('can:view-expenses')
        ->name('expenses.history');
    Route::get('/pengeluaran/{expense}/detail', [ExpenseController::class, 'show'])
        ->middleware('can:view-expenses')
        ->name('expenses.show');
    Route::middleware('can:submit-expenses')->group(function (): void {
        Route::get('/pengeluaran/baru', [ExpenseController::class, 'create'])->name('expenses.create');
        Route::post('/pengeluaran', [ExpenseController::class, 'store'])->name('expenses.store');
        Route::get('/pengeluaran/{expense}/ubah', [ExpenseController::class, 'edit'])->name('expenses.edit');
        Route::put('/pengeluaran/{expense}', [ExpenseController::class, 'updatePending'])->name('expenses.update');
        Route::get('/pengeluaran/{expense}/ajukan-ulang', [ExpenseController::class, 'resubmit'])->name('expenses.resubmit');
        Route::post('/pengeluaran/{expense}/ajukan-ulang', [ExpenseController::class, 'storeResubmission'])
            ->name('expenses.resubmit.store');
    });
    Route::post('/pengeluaran/{expense}/tinjau', [ExpenseController::class, 'review'])
        ->middleware('can:approve-expenses')
        ->name('expenses.review');
    Route::post('/pengeluaran/{expense}/pembayaran', [ExpenseController::class, 'markPaid'])
        ->middleware('can:review-finance')
        ->name('expenses.payment.store');
    Route::get('/pengeluaran/{expense}/bukti', [ExpenseController::class, 'evidence'])
        ->middleware('can:view-expenses')
        ->name('expenses.evidence');
    Route::get('/pengeluaran/{expense}/bukti-pembayaran', [ExpenseController::class, 'paymentEvidence'])
        ->middleware('can:view-expenses')
        ->name('expenses.payment-evidence');

    Route::middleware('can:view-other-incomes')->group(function (): void {
        Route::get('/pemasukan-lain', [OtherIncomeController::class, 'index'])->name('other-incomes.index');
        Route::get('/pemasukan-lain/baru', [OtherIncomeController::class, 'create'])
            ->middleware('can:submit-other-incomes')
            ->name('other-incomes.create');
        Route::post('/pemasukan-lain', [OtherIncomeController::class, 'store'])
            ->middleware('can:submit-other-incomes')
            ->name('other-incomes.store');
        Route::post('/pemasukan-lain/{otherIncome}/tinjau', [OtherIncomeController::class, 'review'])
            ->middleware('can:review-finance')
            ->name('other-incomes.review');
        Route::get('/pemasukan-lain/{otherIncome}/bukti', [OtherIncomeController::class, 'evidence'])
            ->name('other-incomes.evidence');
    });

    Route::middleware('can:view-fund-requests')->group(function (): void {
        Route::get('/permintaan-dana', [FundRequestController::class, 'index'])->name('fund-requests.index');
        Route::get('/permintaan-dana/{fundRequest}/bukti', [FundRequestController::class, 'evidence'])
            ->name('fund-requests.evidence');
        Route::get('/permintaan-dana/{fundRequest}/bukti-pencairan', [FundRequestController::class, 'disbursementEvidence'])
            ->name('fund-requests.disbursement-evidence');
        Route::get('/permintaan-dana/{fundRequest}/bukti-pengembalian', [FundRequestController::class, 'returnEvidence'])
            ->name('fund-requests.return-evidence');
    });
    Route::middleware('can:view-lpj')->group(function (): void {
        Route::get('/lpj', [LpjController::class, 'index'])->name('lpjs.index');
        Route::get('/lpj/buat', [LpjController::class, 'create'])->name('lpjs.create');
        Route::post('/lpj', [LpjController::class, 'store'])->name('lpjs.store');
        Route::post('/lpj/{lpj}/ajukan', [LpjController::class, 'submit'])->name('lpjs.submit');
        Route::get('/lpj/{lpj}', [LpjController::class, 'show'])->name('lpjs.show');
        Route::get('/lpj/{lpj}/pdf', [LpjController::class, 'pdf'])->name('lpjs.pdf');
        Route::post('/lpj/{lpj}/ajukan-ulang', [LpjController::class, 'resubmit'])->name('lpjs.resubmit');
        Route::post('/lpj/{lpj}/tinjau', [LpjController::class, 'review'])
            ->middleware('can:approve-lpj')
            ->name('lpjs.review');
    });
    Route::middleware('can:request-operational-funds')->group(function (): void {
        Route::get('/permintaan-dana/baru', [FundRequestController::class, 'create'])->name('fund-requests.create');
        Route::post('/permintaan-dana', [FundRequestController::class, 'store'])->name('fund-requests.store');
        Route::post('/permintaan-dana/{fundRequest}/pertanggungjawaban', [FundRequestController::class, 'submitSettlement'])
            ->name('fund-requests.settlement.store');
        Route::get('/rekening-pencairan', [PayoutAccountController::class, 'edit'])->name('payout-account.edit');
        Route::put('/rekening-pencairan', [PayoutAccountController::class, 'update'])->name('payout-account.update');
    });
    Route::middleware('can:review-finance')->group(function (): void {
        Route::post('/permintaan-dana/{fundRequest}/tinjau', [FundRequestController::class, 'review'])
            ->name('fund-requests.review');
        Route::post('/permintaan-dana/{fundRequest}/pencairan', [FundRequestController::class, 'disburse'])
            ->name('fund-requests.disburse');
        Route::post('/permintaan-dana/{fundRequest}/verifikasi-pertanggungjawaban', [FundRequestController::class, 'verifySettlement'])
            ->name('fund-requests.settlement.verify');
    });
    Route::get('/pengguna/{user}/riwayat', [OperatorHistoryController::class, 'show'])
        ->middleware('can:view-operator-history')
        ->name('operator-history.show');

    Route::get('/laporan', ReportController::class)
        ->middleware('can:view-business-reports')
        ->name('reports.index');
    Route::put('/laporan/saldo-awal', [ReportController::class, 'updateOpeningBalance'])
        ->middleware('can:review-finance')
        ->name('reports.opening-balance.update');
    Route::get('/laporan/buku-kas', [LedgerController::class, 'index'])
        ->middleware('can:review-finance')
        ->name('reports.ledger');
    Route::post('/laporan/buku-kas/rekonsiliasi', [LedgerController::class, 'reconcile'])
        ->middleware('can:review-finance')
        ->name('reports.ledger.reconcile');
    Route::get('/laporan/buku-kas/unduh', [LedgerController::class, 'export'])
        ->middleware('can:review-finance')
        ->name('reports.ledger.export');
    Route::get('/laporan/unduh', [ReportController::class, 'export'])
        ->middleware('can:view-business-reports')
        ->name('reports.export');
    Route::get('/laporan/unduh-pemasukan', [ReportController::class, 'exportIncome'])
        ->middleware('can:view-business-reports')
        ->name('reports.income.export');
    Route::get('/laporan/unduh-dana-operasional', [ReportController::class, 'exportFundRequests'])
        ->middleware('can:view-business-reports')
        ->name('reports.fund-requests.export');
    Route::get('/laporan/preview-pdf', [ReportController::class, 'pdfPreview'])
        ->middleware('can:view-business-reports')
        ->name('reports.pdf-preview');

    Route::get('/anggaran', [BudgetController::class, 'index'])
        ->middleware('can:review-finance')
        ->name('budgets.index');
    Route::post('/anggaran', [BudgetController::class, 'store'])
        ->middleware('can:review-finance')
        ->name('budgets.store');
    Route::middleware('can:manage-payroll')->group(function (): void {
        Route::get('/karyawan', [EmployeeController::class, 'index'])->name('employees.index');
        Route::post('/karyawan', [EmployeeController::class, 'store'])->name('employees.store');
        Route::patch('/karyawan/{employee}', [EmployeeController::class, 'update'])->name('employees.update');

        Route::get('/penggajian', [PayrollController::class, 'index'])->name('payrolls.index');
        Route::get('/penggajian/baru', [PayrollController::class, 'create'])->name('payrolls.create');
        Route::post('/penggajian', [PayrollController::class, 'store'])->name('payrolls.store');
        Route::get('/penggajian/{payroll}', [PayrollController::class, 'show'])->name('payrolls.show');
        Route::get('/penggajian/{payroll}/ubah', [PayrollController::class, 'edit'])->name('payrolls.edit');
        Route::put('/penggajian/{payroll}', [PayrollController::class, 'update'])->name('payrolls.update');
        Route::post('/penggajian/{payroll}/pembayaran', [PayrollController::class, 'markPaid'])
            ->name('payrolls.payment.store');
        Route::get('/penggajian/{payroll}/bukti-pembayaran', [PayrollController::class, 'paymentEvidence'])
            ->name('payrolls.payment-evidence');
    });
    Route::get('/ringkasan-penggajian', [PayrollController::class, 'summary'])
        ->middleware('can:view-payroll-summary')
        ->name('payrolls.summary');
    Route::middleware('can:view-operational-records')->group(function (): void {
        Route::get('/aktivitas-alat', [WorkLogController::class, 'index'])->name('work-logs.index');
        Route::get('/aktivitas-alat/baru', [WorkLogController::class, 'create'])
            ->name('work-logs.create');
        Route::post('/aktivitas-alat', [WorkLogController::class, 'store'])
            ->middleware('can:submit-work-logs')
            ->name('work-logs.store');
        Route::get('/aktivitas-alat/{workLog}/selesai', [WorkLogController::class, 'finish'])
            ->middleware('can:submit-work-logs')
            ->name('work-logs.finish');
        Route::post('/aktivitas-alat/{workLog}/selesai', [WorkLogController::class, 'finishStore'])
            ->middleware('can:submit-work-logs')
            ->name('work-logs.finish.store');
        Route::get('/aktivitas-alat/{workLog}/ubah', [WorkLogController::class, 'edit'])
            ->middleware('can:submit-work-logs')
            ->name('work-logs.edit');
        Route::put('/aktivitas-alat/{workLog}', [WorkLogController::class, 'updatePending'])
            ->middleware('can:submit-work-logs')
            ->name('work-logs.update');
        Route::get('/aktivitas-alat/{workLog}/ajukan-ulang', [WorkLogController::class, 'resubmit'])
            ->middleware('can:submit-work-logs')
            ->name('work-logs.resubmit');
        Route::post('/aktivitas-alat/{workLog}/ajukan-ulang', [WorkLogController::class, 'storeResubmission'])
            ->middleware('can:submit-work-logs')
            ->name('work-logs.resubmit.store');
        Route::post('/aktivitas-alat/{workLog}/tinjau', [WorkLogController::class, 'review'])
            ->middleware('can:submit-work-logs')
            ->name('work-logs.review');
        Route::get('/aktivitas-alat/{workLog}/bukti', [WorkLogController::class, 'evidence'])->name('work-logs.evidence');
    });

    Route::middleware('can:manage-field-assets')->group(function (): void {
        Route::get('/kendaraan', [VehicleController::class, 'index'])->name('vehicles.index');
        Route::post('/kendaraan', [VehicleController::class, 'store'])->name('vehicles.store');
        Route::patch('/kendaraan/{vehicle}', [VehicleController::class, 'update'])->name('vehicles.update');
        Route::get('/unit', [EquipmentController::class, 'index'])->name('equipment.index');
        Route::post('/unit', [EquipmentController::class, 'store'])->name('equipment.store');
        Route::get('/unit/import-template', [EquipmentController::class, 'downloadImportTemplate'])
            ->name('equipment.import-template');
        Route::post('/unit/import/preview', [EquipmentController::class, 'previewImport'])
            ->name('equipment.import.preview');
        Route::post('/unit/import', [EquipmentController::class, 'importCsv'])
            ->name('equipment.import');
        Route::patch('/unit/{equipment}', [EquipmentController::class, 'update'])->name('equipment.update');
    });

    Route::middleware('can:review-finance')->group(function (): void {
        Route::get('/kategori-pengeluaran', [ExpenseCategoryController::class, 'index'])->name('expense-categories.index');
        Route::post('/kategori-pengeluaran', [ExpenseCategoryController::class, 'store'])->name('expense-categories.store');
        Route::patch('/kategori-pengeluaran/{expenseCategory}', [ExpenseCategoryController::class, 'update'])->name('expense-categories.update');
        Route::get('/data-master', [FinanceMasterController::class, 'index'])->name('finance-master.index');
    });

    Route::middleware('can:manage-users')->group(function (): void {
        Route::get('/pengguna', [UserController::class, 'index'])->name('users.index');
        Route::post('/pengguna', [UserController::class, 'store'])->name('users.store');
        Route::patch('/pengguna/{user}', [UserController::class, 'update'])->name('users.update');
        Route::delete('/pengguna/{user}', [UserController::class, 'destroy'])->name('users.destroy');
    });
});
