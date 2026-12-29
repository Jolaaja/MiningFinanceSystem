<?php

namespace App\Http\Controllers;

use App\Models\Delivery;
use App\Models\DeliveryOrderPayment;
use App\Models\Expense;
use App\Models\FinancialSetting;
use App\Models\FundRequest;
use App\Models\OtherIncome;
use App\Models\Payroll;
use App\Models\PayrollItem;
use App\Models\User;
use App\Models\VehicleRate;
use App\Models\VehicleVisit;
use App\Services\AuditTrail;
use App\Services\LedgerEntryService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function __construct(private LedgerEntryService $ledgerEntries) {}

    public function __invoke(Request $request): View|RedirectResponse
    {
        if ($request->query('section') === 'ledger') {
            return redirect()->route('reports.ledger', $request->query());
        }

        [$period, $month, $weekStart, $startDate, $endDate] = $this->periodRange($request);
        $section = 'report';
        /** @var User $user */
        $user = $request->user();

        $periodStart = CarbonImmutable::parse($startDate)->startOfDay();
        $periodEnd = CarbonImmutable::parse($endDate)->endOfDay();
        $approvedExpenses = $this->expensesForPeriod($startDate, $endDate)
            ->where('status', Expense::STATUS_APPROVED);
        $paidExpenses = (clone $approvedExpenses)->whereNotNull('paid_date');
        $approvedDeliveries = Delivery::query()
            ->whereDate('delivery_date', '>=', $startDate)
            ->whereDate('delivery_date', '<=', $endDate)
            ->where('status', Delivery::STATUS_APPROVED);
        $receivedPayments = DeliveryOrderPayment::query()
            ->whereDate('payment_date', '>=', $startDate)
            ->whereDate('payment_date', '<=', $endDate);
        $approvedOtherIncomes = OtherIncome::query()
            ->where('status', OtherIncome::STATUS_APPROVED)
            ->whereDate('income_date', '>=', $startDate)
            ->whereDate('income_date', '<=', $endDate);
        $canReviewFinance = $user->canReviewFinance();
        $deliveryRevenueDetails = $canReviewFinance
            ? (clone $approvedDeliveries)
                ->with('order')
                ->latest('delivery_date')
                ->latest('id')
                ->paginate(25, ['*'], 'report_deliveries_page')
                ->withQueryString()
            : null;
        $deliveryPaymentDetails = $canReviewFinance
            ? (clone $receivedPayments)
                ->with(['order', 'recorder', 'photoEvidences.lastUploader'])
                ->latest('payment_date')
                ->latest('id')
                ->paginate(25, ['*'], 'report_payments_page')
                ->withQueryString()
            : null;
        $otherIncomeDetails = $canReviewFinance
            ? (clone $approvedOtherIncomes)
                ->with(['submitter', 'reviewer', 'photoEvidences.lastUploader'])
                ->latest('income_date')
                ->latest('id')
                ->paginate(25, ['*'], 'report_other_incomes_page')
                ->withQueryString()
            : null;
        $approvedRevenueTotal = (clone $approvedDeliveries)->sum('revenue_amount');
        $approvedExpenseTotal = (clone $approvedExpenses)->sum('amount');
        $operationalIncomeDetails = $this->operationalIncomeDetails($startDate, $endDate);
        $operationalIncomeTotal = (int) $operationalIncomeDetails->sum('amount');
        $incomeTotal = $operationalIncomeTotal
            + (int) (clone $approvedOtherIncomes)->sum('amount')
            + (int) $approvedRevenueTotal;
        $expenseTotal = (int) $approvedExpenseTotal;
        $openingBalance = $this->ledgerEntries->openingBalance($periodStart);
        $cashTotals = $this->ledgerEntries->movementTotals(
            $this->ledgerEntries->entriesForPeriod($periodStart, $periodEnd),
        );
        $cashIncomingTotal = $cashTotals['incoming'];
        $cashOutgoingTotal = $cashTotals['outgoing'];
        $closingBalance = $openingBalance + $cashIncomingTotal - $cashOutgoingTotal;
        $payrollCount = 0;
        $payrollBaseSalaryTotal = 0;
        $payrollEarningTotal = 0;

        if ($period === 'month') {
            $payrollMonthStart = $periodStart->startOfMonth()->toDateString();
            $nextPayrollMonthStart = $periodStart->startOfMonth()->addMonth()->toDateString();
            $monthlyPayrolls = Payroll::query()
                ->where('payroll_month', '>=', $payrollMonthStart)
                ->where('payroll_month', '<', $nextPayrollMonthStart);
            $payrollCount = (clone $monthlyPayrolls)->count();
            $payrollBaseSalaryTotal = (int) (clone $monthlyPayrolls)->sum('base_salary_amount');
            $payrollEarningTotal = (int) PayrollItem::query()
                ->where('item_type', PayrollItem::TYPE_EARNING)
                ->whereHas(
                    'payroll',
                    fn (Builder $query) => $query
                        ->where('payroll_month', '>=', $payrollMonthStart)
                        ->where('payroll_month', '<', $nextPayrollMonthStart),
                )
                ->sum('amount');
        }

        $payrollCostTotal = $payrollBaseSalaryTotal + $payrollEarningTotal;
        $fundDisbursementSummary = FundRequest::query()
            ->whereBetween('disbursed_at', [$periodStart, $periodEnd])
            ->selectRaw('COUNT(*) as request_count, COALESCE(SUM(disbursed_amount), 0) as total')
            ->first();
        $fundSettlementSubmissionSummary = FundRequest::query()
            ->whereBetween('settlement_submitted_at', [$periodStart, $periodEnd])
            ->selectRaw('COUNT(*) as request_count, COALESCE(SUM(spent_amount), 0) as total')
            ->first();
        $fundSettlementVerificationSummary = FundRequest::query()
            ->whereBetween('settlement_verified_at', [$periodStart, $periodEnd])
            ->selectRaw(
                'COUNT(*) as request_count, COALESCE(SUM(spent_amount), 0) as spent_total, COALESCE(SUM(returned_amount), 0) as returned_total',
            )
            ->first();
        $fundRequestsAwaitingSettlement = FundRequest::query()
            ->where('status', FundRequest::STATUS_DISBURSED)
            ->selectRaw('COUNT(*) as request_count, COALESCE(SUM(disbursed_amount), 0) as total')
            ->first();
        $fundRequestsAwaitingVerification = FundRequest::query()
            ->where('status', FundRequest::STATUS_SETTLEMENT_SUBMITTED)
            ->selectRaw(
                'COUNT(*) as request_count, COALESCE(SUM(spent_amount), 0) as spent_total, COALESCE(SUM(disbursed_amount - spent_amount), 0) as expected_return_total',
            )
            ->first();

        return view('reports.index', [
            'section' => $section,
            'financialSetting' => FinancialSetting::query()->first(),
            'month' => $month,
            'period' => $period,
            'weekStart' => $weekStart,
            'startDate' => $startDate,
            'endDate' => $endDate,
            'approvedTotal' => $approvedExpenseTotal,
            'payrollCount' => $payrollCount,
            'payrollBaseSalaryTotal' => $payrollBaseSalaryTotal,
            'payrollEarningTotal' => $payrollEarningTotal,
            'payrollCostTotal' => $payrollCostTotal,
            'paidTotal' => (clone $paidExpenses)->sum('amount'),
            'unpaidApprovedTotal' => (clone $approvedExpenses)->whereNull('paid_date')->sum('amount'),
            'pendingCount' => $this->expensesForPeriod($startDate, $endDate)
                ->where('status', Expense::STATUS_PENDING)
                ->count(),
            'approvedRevenueTotal' => $approvedRevenueTotal,
            'operationalIncomeDetails' => $operationalIncomeDetails,
            'operationalIncomeTotal' => $operationalIncomeTotal,
            'incomeTotal' => $incomeTotal,
            'expenseTotal' => $expenseTotal,
            'openingBalance' => $openingBalance,
            'closingBalance' => $closingBalance,
            'approvedDeliveryCount' => (clone $approvedDeliveries)->count(),
            'deliveryRevenueDetails' => $deliveryRevenueDetails,
            'deliveryPaymentDetails' => $deliveryPaymentDetails,
            'otherIncomeDetails' => $otherIncomeDetails,
            'otherIncomeTotal' => (int) (clone $approvedOtherIncomes)->sum('amount'),
            'pendingDeliveryCount' => Delivery::query()
                ->whereDate('delivery_date', '>=', $startDate)
                ->whereDate('delivery_date', '<=', $endDate)
                ->whereIn('status', [
                    Delivery::STATUS_PENDING,
                    Delivery::STATUS_AWAITING_REVIEW,
                    Delivery::STATUS_REJECTED,
                ])
                ->count(),
            'cashIncomingTotal' => $cashIncomingTotal,
            'cashOutgoingTotal' => $cashOutgoingTotal,
            'cashReceivedTotal' => $cashIncomingTotal,
            'netOperatingResult' => $approvedRevenueTotal - $approvedExpenseTotal - $payrollCostTotal,
            'fundDisbursedTotal' => (int) $fundDisbursementSummary->total,
            'fundDisbursementCount' => (int) $fundDisbursementSummary->request_count,
            'fundSettlementSubmittedSpentTotal' => (int) $fundSettlementSubmissionSummary->total,
            'fundSettlementSubmissionCount' => (int) $fundSettlementSubmissionSummary->request_count,
            'fundSettlementVerifiedSpentTotal' => (int) $fundSettlementVerificationSummary->spent_total,
            'fundSettlementVerifiedReturnedTotal' => (int) $fundSettlementVerificationSummary->returned_total,
            'fundSettlementVerificationCount' => (int) $fundSettlementVerificationSummary->request_count,
            'fundAwaitingSettlementTotal' => (int) $fundRequestsAwaitingSettlement->total,
            'fundAwaitingSettlementCount' => (int) $fundRequestsAwaitingSettlement->request_count,
            'fundAwaitingVerificationSpentTotal' => (int) $fundRequestsAwaitingVerification->spent_total,
            'fundAwaitingVerificationExpectedReturnTotal' => (int) $fundRequestsAwaitingVerification->expected_return_total,
            'fundAwaitingVerificationCount' => (int) $fundRequestsAwaitingVerification->request_count,
            'byVehicle' => (clone $approvedDeliveries)
                ->selectRaw('vehicle_plate, COUNT(*) as trip_count, SUM(revenue_amount) as total')
                ->groupBy('vehicle_plate')
                ->orderByDesc('total')
                ->get(),
            'byRevenueDay' => (clone $approvedDeliveries)
                ->selectRaw('delivery_date, SUM(revenue_amount) as total')
                ->groupBy('delivery_date')
                ->orderBy('delivery_date')
                ->get(),
            'expenses' => $this->expensesForPeriod($startDate, $endDate)
                ->with(['category', 'equipment', 'submitter', 'payer', 'photoEvidences.lastUploader'])
                ->latest('expense_date')
                ->latest('id')
                ->paginate(25)
                ->withQueryString(),
            'byCategory' => (clone $approvedExpenses)
                ->selectRaw('expense_category_id, SUM(amount) as total')
                ->groupBy('expense_category_id')
                ->with('category')
                ->orderByDesc('total')
                ->get(),
            'byEquipment' => (clone $approvedExpenses)
                ->selectRaw('equipment_id, SUM(amount) as total')
                ->groupBy('equipment_id')
                ->with('equipment')
                ->orderByDesc('total')
                ->get(),
            'byDay' => (clone $approvedExpenses)
                ->selectRaw('expense_date, SUM(amount) as total')
                ->groupBy('expense_date')
                ->orderBy('expense_date')
                ->get(),
        ]);
    }

    public function updateOpeningBalance(Request $request, AuditTrail $auditTrail): RedirectResponse
    {
        $validated = $request->validate([
            'opening_balance' => ['required', 'integer', 'min:0', 'max:999999999999999'],
            'effective_date' => ['required', 'date_format:Y-m-d'],
        ]);
        /** @var User $user */
        $user = $request->user();
        $setting = FinancialSetting::query()->firstOrNew(['id' => 1]);
        $previousValues = [
            'opening_balance' => $setting->exists ? (int) $setting->opening_balance : null,
            'effective_date' => $setting->exists ? $setting->effective_date?->toDateString() : null,
        ];
        $setting->fill([
            'opening_balance' => (int) $validated['opening_balance'],
            'effective_date' => $validated['effective_date'],
        ]);
        $setting->save();

        $auditTrail->record(
            $user,
            'financial_setting.opening_balance_updated',
            $setting,
            'Saldo awal keuangan diperbarui.',
            [
                'opening_balance' => [
                    'from' => $previousValues['opening_balance'],
                    'to' => (int) $setting->opening_balance,
                ],
                'effective_date' => [
                    'from' => $previousValues['effective_date'],
                    'to' => $setting->effective_date?->toDateString(),
                ],
            ],
        );

        return back()->with('success', 'Saldo awal berhasil disimpan.');
    }

    public function pdfPreview(Request $request): View
    {
        [$period, $month, $weekStart, $startDate, $endDate] = $this->periodRange($request);
        $start = CarbonImmutable::parse($startDate)->startOfDay();
        $end = CarbonImmutable::parse($endDate)->endOfDay();
        $cashEntries = $this->ledgerEntries->entriesForPeriod($start, $end);
        $cashIncomeEntries = $cashEntries->where('direction', 'incoming')->values();
        $cashExpenseEntries = $cashEntries->where('direction', 'outgoing')->values();
        $cashTotals = $this->ledgerEntries->movementTotals($cashEntries);
        $openingBalance = $this->ledgerEntries->openingBalance($start);
        $closingBalance = $openingBalance + $cashTotals['incoming'] - $cashTotals['outgoing'];

        return view('reports.pdf', [
            'period' => $period,
            'month' => $month,
            'weekStart' => $weekStart,
            'startDate' => $startDate,
            'endDate' => $endDate,
            'cashIncomeEntries' => $cashIncomeEntries,
            'cashExpenseEntries' => $cashExpenseEntries,
            'cashIncomingTotal' => $cashTotals['incoming'],
            'cashOutgoingTotal' => $cashTotals['outgoing'],
            'openingBalance' => $openingBalance,
            'closingBalance' => $closingBalance,
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        [$period, $month, $weekStart, $startDate, $endDate] = $this->periodRange($request);

        return response()->streamDownload(function () use ($startDate, $endDate): void {
            $stream = fopen('php://output', 'wb');

            if ($stream === false) {
                throw new RuntimeException('Tidak dapat membuka aliran unduhan laporan.');
            }

            try {
                fwrite($stream, "\xEF\xBB\xBF");
                fputcsv($stream, [
                    'Tanggal',
                    'Kategori',
                    'Kode unit',
                    'Pengaju',
                    'Keterangan',
                    'Jumlah (Rp)',
                    'Status',
                    'Tanggal pembayaran',
                    'Dicatat oleh',
                    'Alasan tanpa bukti',
                    'Catatan tinjauan',
                ], ',', '"', '\\');

                $maximumId = $this->expensesForPeriod($startDate, $endDate)->max('id');

                $this->expensesForPeriod($startDate, $endDate)
                    ->where('id', '<=', $maximumId ?? 0)
                    ->with(['category', 'equipment', 'submitter', 'payer'])
                    ->orderBy('expense_date')
                    ->orderBy('id')
                    ->chunk(250, function ($expenses) use ($stream): void {
                        foreach ($expenses as $expense) {
                            fputcsv($stream, [
                                $expense->expense_date->format('Y-m-d'),
                                $this->safeCell($expense->category->name),
                                $this->safeCell($expense->equipment?->code ?? 'Umum'),
                                $this->safeCell($expense->submitter->name),
                                $this->safeCell($expense->description),
                                $expense->amount,
                                ['pending' => 'Menunggu', 'approved' => 'Disetujui', 'rejected' => 'Ditolak'][$expense->status],
                                $expense->paid_date?->format('Y-m-d') ?? '',
                                $this->safeCell($expense->payer?->name ?? ''),
                                $this->safeCell($expense->evidence_missing_reason ?? ''),
                                $this->safeCell($expense->review_note ?? ''),
                            ], ',', '"', '\\');
                        }
                    });
            } finally {
                fclose($stream);
            }
        }, $period === 'month'
            ? "laporan-pengeluaran-{$month}.csv"
            : "laporan-pengeluaran-mingguan-{$weekStart}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function exportIncome(Request $request): StreamedResponse
    {
        [$period, $month, $weekStart, $startDate, $endDate] = $this->periodRange($request);
        $periodStart = CarbonImmutable::parse($startDate)->startOfDay();
        $periodEnd = CarbonImmutable::parse($endDate)->endOfDay();

        return response()->streamDownload(function () use ($startDate, $endDate, $periodStart, $periodEnd): void {
            $stream = fopen('php://output', 'wb');

            if ($stream === false) {
                throw new RuntimeException('Tidak dapat membuka aliran unduhan laporan pemasukan.');
            }

            try {
                fwrite($stream, "\xEF\xBB\xBF");
                fputcsv($stream, [
                    'Jenis transaksi',
                    'Tanggal',
                    'Nomor transaksi terkait',
                    'Pelanggan / pihak',
                    'Material / sumber',
                    'Kendaraan',
                    'Jumlah ditagihkan',
                    'Jumlah (Rp)',
                    'Referensi',
                    'Metode pembayaran',
                    'Status',
                ], ',', '"', '\\');

                $deliveries = Delivery::query()
                    ->whereDate('delivery_date', '>=', $startDate)
                    ->whereDate('delivery_date', '<=', $endDate)
                    ->where('status', Delivery::STATUS_APPROVED);
                $maximumDeliveryId = (clone $deliveries)->max('id');

                $deliveries
                    ->where('id', '<=', $maximumDeliveryId ?? 0)
                    ->with('order')
                    ->orderBy('delivery_date')
                    ->orderBy('id')
                    ->chunk(250, function ($deliveries) use ($stream): void {
                        foreach ($deliveries as $delivery) {
                            fputcsv($stream, [
                                'Pendapatan perjalanan terverifikasi',
                                $delivery->delivery_date->format('Y-m-d'),
                                $delivery->order->orderNumber(),
                                $this->safeCell($delivery->order->customer_name),
                                $this->safeCell($delivery->order->material_name),
                                $this->safeCell($delivery->vehicle_plate),
                                $delivery->billable_quantity,
                                $delivery->revenue_amount,
                                $this->safeCell($delivery->ticket_reference ?? ''),
                                '',
                                'Disetujui Keuangan',
                            ], ',', '"', '\\');
                        }
                    });

                $payments = DeliveryOrderPayment::query()
                    ->whereDate('payment_date', '>=', $startDate)
                    ->whereDate('payment_date', '<=', $endDate);
                $maximumPaymentId = (clone $payments)->max('id');

                $payments
                    ->where('id', '<=', $maximumPaymentId ?? 0)
                    ->with('order')
                    ->orderBy('payment_date')
                    ->orderBy('id')
                    ->chunk(250, function ($payments) use ($stream): void {
                        foreach ($payments as $payment) {
                            fputcsv($stream, [
                                'Pembayaran pelanggan diterima',
                                $payment->payment_date->format('Y-m-d'),
                                $payment->order->orderNumber(),
                                $this->safeCell($payment->order->customer_name),
                                $this->safeCell($payment->order->material_name),
                                '',
                                '',
                                $payment->amount,
                                '',
                                $payment->paymentMethodLabel(),
                                'Diterima',
                            ], ',', '"', '\\');
                        }
                    });

                $otherIncomes = OtherIncome::query()
                    ->where('status', OtherIncome::STATUS_APPROVED)
                    ->whereDate('income_date', '>=', $startDate)
                    ->whereDate('income_date', '<=', $endDate);
                $maximumOtherIncomeId = (clone $otherIncomes)->max('id');

                $otherIncomes
                    ->where('id', '<=', $maximumOtherIncomeId ?? 0)
                    ->orderBy('income_date')
                    ->orderBy('id')
                    ->chunk(250, function ($otherIncomes) use ($stream): void {
                        foreach ($otherIncomes as $income) {
                            fputcsv($stream, [
                                'Pemasukan lain disetujui',
                                $income->income_date->format('Y-m-d'),
                                $income->incomeNumber(),
                                $this->safeCell($income->received_from ?? ''),
                                $this->safeCell($income->incomeTypeLabel()),
                                '',
                                '',
                                $income->amount,
                                $this->safeCell($income->source.': '.$income->description),
                                '',
                                'Disetujui',
                            ], ',', '"', '\\');
                        }
                    });

                $returnedFunds = FundRequest::query()
                    ->where('status', FundRequest::STATUS_SETTLED)
                    ->whereBetween('settlement_verified_at', [$periodStart, $periodEnd]);
                $maximumReturnedFundId = (clone $returnedFunds)->max('id');

                $returnedFunds
                    ->where('id', '<=', $maximumReturnedFundId ?? 0)
                    ->with(['requester', 'category'])
                    ->orderBy('settlement_verified_at')
                    ->orderBy('id')
                    ->chunk(250, function ($returnedFunds) use ($stream): void {
                        foreach ($returnedFunds as $fundRequest) {
                            fputcsv($stream, [
                                'Pengembalian sisa dana LPJ',
                                $fundRequest->settlement_verified_at?->format('Y-m-d') ?? '',
                                $fundRequest->requestNumber(),
                                $this->safeCell($fundRequest->requester->name),
                                $this->safeCell($fundRequest->category->name),
                                '',
                                '',
                                $fundRequest->returned_amount,
                                $this->safeCell($fundRequest->return_reference ?? ''),
                                '',
                                'Diverifikasi',
                            ], ',', '"', '\\');
                        }
                    });
            } finally {
                fclose($stream);
            }
        }, $period === 'month'
            ? "laporan-pemasukan-pembayaran-{$month}.csv"
            : "laporan-pemasukan-pembayaran-mingguan-{$weekStart}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function exportFundRequests(Request $request): StreamedResponse
    {
        [$period, $month, $weekStart, $startDate, $endDate] = $this->periodRange($request);
        $periodStart = CarbonImmutable::parse($startDate)->startOfDay();
        $periodEnd = CarbonImmutable::parse($endDate)->endOfDay();

        return response()->streamDownload(function () use ($periodStart, $periodEnd): void {
            $stream = fopen('php://output', 'wb');

            if ($stream === false) {
                throw new RuntimeException('Tidak dapat membuka aliran unduhan Dana Operasional.');
            }

            try {
                fwrite($stream, "\xEF\xBB\xBF");
                fputcsv($stream, [
                    'Nomor pengajuan',
                    'Tanggal pengajuan',
                    'Tanggal dibutuhkan',
                    'Pemohon',
                    'Kategori',
                    'Unit',
                    'Tujuan',
                    'Jumlah diminta (Rp)',
                    'Jumlah disetujui (Rp)',
                    'Tanggal pencairan',
                    'Metode pencairan',
                    'Referensi pencairan',
                    'Jumlah dicairkan (Rp)',
                    'Tanggal pertanggungjawaban',
                    'Pemakaian dilaporkan (Rp)',
                    'Tanggal verifikasi',
                    'Jumlah dikembalikan (Rp)',
                    'Referensi pengembalian',
                    'Status saat ini',
                    'Catatan tinjauan',
                    'Catatan pertanggungjawaban',
                ], ',', '"', '\\');

                $fundRequests = FundRequest::query()
                    ->where(function (Builder $query) use ($periodStart, $periodEnd): void {
                        $query
                            ->whereBetween('created_at', [$periodStart, $periodEnd])
                            ->orWhereBetween('reviewed_at', [$periodStart, $periodEnd])
                            ->orWhereBetween('disbursed_at', [$periodStart, $periodEnd])
                            ->orWhereBetween('settlement_submitted_at', [$periodStart, $periodEnd])
                            ->orWhereBetween('settlement_verified_at', [$periodStart, $periodEnd]);
                    });
                $maximumId = (clone $fundRequests)->max('id');

                $fundRequests
                    ->where('id', '<=', $maximumId ?? 0)
                    ->with(['requester', 'category', 'equipment'])
                    ->orderBy('created_at')
                    ->orderBy('id')
                    ->chunk(250, function ($fundRequests) use ($stream): void {
                        foreach ($fundRequests as $fundRequest) {
                            fputcsv($stream, [
                                $fundRequest->requestNumber(),
                                $fundRequest->created_at?->format('Y-m-d H:i:s') ?? '',
                                $fundRequest->needed_by->format('Y-m-d'),
                                $this->safeCell($fundRequest->requester->name),
                                $this->safeCell($fundRequest->category->name),
                                $this->safeCell($fundRequest->equipment?->code ?? 'Umum'),
                                $this->safeCell($fundRequest->purpose),
                                $fundRequest->requested_amount,
                                $fundRequest->approved_amount,
                                $fundRequest->disbursed_at?->format('Y-m-d'),
                                $this->disbursementMethodLabel($fundRequest->disbursement_method),
                                $this->safeCell($fundRequest->disbursement_reference ?? ''),
                                $fundRequest->disbursed_amount,
                                $fundRequest->settlement_submitted_at?->format('Y-m-d'),
                                $fundRequest->spent_amount,
                                $fundRequest->settlement_verified_at?->format('Y-m-d'),
                                $fundRequest->returned_amount,
                                $this->safeCell($fundRequest->return_reference ?? ''),
                                $this->fundRequestStatusLabel($fundRequest->status),
                                $this->safeCell($fundRequest->review_note ?? ''),
                                $this->safeCell($fundRequest->settlement_note ?? ''),
                            ], ',', '"', '\\');
                        }
                    });
            } finally {
                fclose($stream);
            }
        }, $period === 'month'
            ? "laporan-dana-operasional-{$month}.csv"
            : "laporan-dana-operasional-mingguan-{$weekStart}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return array{string, string, string, string, string}
     */
    private function periodRange(Request $request): array
    {
        $validated = $request->validate([
            'period' => ['nullable', Rule::in(['week', 'month', 'custom'])],
            'month' => ['nullable', 'date_format:Y-m'],
            'week_start' => ['nullable', 'date_format:Y-m-d'],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
        ]);
        $period = $validated['period'] ?? 'month';
        $month = $validated['month'] ?? now()->format('Y-m');
        $weekStart = CarbonImmutable::parse($validated['week_start'] ?? now()->startOfWeek()->toDateString())
            ->startOfWeek(CarbonImmutable::MONDAY);

        if ($period === 'week') {
            return [
                $period,
                $month,
                $weekStart->toDateString(),
                $weekStart->toDateString(),
                $weekStart->endOfWeek(CarbonImmutable::SUNDAY)->toDateString(),
            ];
        }
        if ($period === 'custom') {
            if (! isset($validated['date_from']) || ! isset($validated['date_to'])) {
                throw ValidationException::withMessages([
                    'date_from' => 'Tanggal mulai dan tanggal akhir wajib diisi.',
                ]);
            }

            return [
                $period,
                $month,
                $weekStart->toDateString(),
                $validated['date_from'],
                $validated['date_to'],
            ];
        }

        $monthStart = CarbonImmutable::parse($month.'-01');

        return [
            $period,
            $month,
            $weekStart->toDateString(),
            $monthStart->startOfMonth()->toDateString(),
            $monthStart->endOfMonth()->toDateString(),
        ];
    }

    private function expensesForPeriod(string $startDate, string $endDate): Builder
    {
        return Expense::query()
            ->whereDate('expense_date', '>=', $startDate)
            ->whereDate('expense_date', '<=', $endDate);
    }

    /**
     * @return Collection<int, array{label: string, count: int, unpriced_count: int, amount: int}>
     */
    private function operationalIncomeDetails(string $startDate, string $endDate): Collection
    {
        $visits = VehicleVisit::query()
            ->whereBetween('arrived_at', [
                CarbonImmutable::parse($startDate)->startOfDay(),
                CarbonImmutable::parse($endDate)->endOfDay(),
            ])
            ->whereNotNull('departed_at')
            ->get();

        $details = collect();
        foreach (VehicleVisit::vehicleTypes() as $type => $label) {
            $typeVisits = $visits->where('vehicle_type', $type);
            if ($typeVisits->isEmpty()) {
                continue;
            }

            $amount = 0;
            $unpricedCount = 0;
            foreach ($typeVisits as $visit) {
                $rate = VehicleRate::effectiveForCustomerOn(
                    $visit->customer_name,
                    $visit->vehicle_type,
                    $visit->arrived_at->toDateString(),
                );

                if ($rate === null) {
                    $unpricedCount++;

                    continue;
                }

                $amount += $rate->rate;
            }

            $details->push([
                'label' => 'Operasional '.$label,
                'count' => $typeVisits->count(),
                'unpriced_count' => $unpricedCount,
                'amount' => $amount,
            ]);
        }

        return $details;
    }

    private function fundRequestStatusLabel(string $status): string
    {
        return match ($status) {
            FundRequest::STATUS_PENDING => 'Menunggu persetujuan',
            FundRequest::STATUS_APPROVED => 'Disetujui · belum dicairkan',
            FundRequest::STATUS_REJECTED => 'Ditolak',
            FundRequest::STATUS_DISBURSED => 'Dana dicairkan',
            FundRequest::STATUS_SETTLEMENT_SUBMITTED => 'Menunggu verifikasi',
            FundRequest::STATUS_SETTLED => 'Selesai',
            default => $status,
        };
    }

    private function disbursementMethodLabel(?string $method): string
    {
        return match ($method) {
            null => '',
            FundRequest::DISBURSEMENT_TRANSFER => 'Transfer',
            FundRequest::DISBURSEMENT_CASH => 'Tunai',
            default => $method,
        };
    }

    private function safeCell(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'".$value : $value;
    }
}
