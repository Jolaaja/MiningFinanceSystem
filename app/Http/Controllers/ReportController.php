<?php

namespace App\Http\Controllers;

use App\Models\Delivery;
use App\Models\DeliveryOrderPayment;
use App\Models\Expense;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function __invoke(Request $request): View
    {
        [$period, $month, $weekStart, $startDate, $endDate] = $this->periodRange($request);
        $approvedExpenses = $this->expensesForPeriod($startDate, $endDate)
            ->where('status', Expense::STATUS_APPROVED);
        $paidExpenses = (clone $approvedExpenses)->whereNotNull('paid_date');
        $approvedDeliveries = Delivery::query()
            ->whereBetween('delivery_date', [$startDate, $endDate])
            ->where('status', Delivery::STATUS_APPROVED);
        $receivedPayments = DeliveryOrderPayment::query()
            ->whereBetween('payment_date', [$startDate, $endDate]);
        $approvedRevenueTotal = (clone $approvedDeliveries)->sum('revenue_amount');
        $approvedExpenseTotal = (clone $approvedExpenses)->sum('amount');

        return view('reports.index', [
            'month' => $month,
            'period' => $period,
            'weekStart' => $weekStart,
            'startDate' => $startDate,
            'endDate' => $endDate,
            'approvedTotal' => $approvedExpenseTotal,
            'paidTotal' => (clone $paidExpenses)->sum('amount'),
            'unpaidApprovedTotal' => (clone $approvedExpenses)->whereNull('paid_date')->sum('amount'),
            'pendingCount' => $this->expensesForPeriod($startDate, $endDate)
                ->where('status', Expense::STATUS_PENDING)
                ->count(),
            'approvedRevenueTotal' => $approvedRevenueTotal,
            'approvedDeliveryCount' => (clone $approvedDeliveries)->count(),
            'pendingDeliveryCount' => Delivery::query()
                ->whereBetween('delivery_date', [$startDate, $endDate])
                ->where('status', Delivery::STATUS_PENDING)
                ->count(),
            'cashReceivedTotal' => $receivedPayments->sum('amount'),
            'netOperatingResult' => $approvedRevenueTotal - $approvedExpenseTotal,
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
                ->with(['category', 'equipment', 'submitter', 'payer'])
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
                    'Referensi pembayaran',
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
                                $this->safeCell($expense->payment_reference ?? ''),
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

    /**
     * @return array{string, string, string, string, string}
     */
    private function periodRange(Request $request): array
    {
        $validated = $request->validate([
            'period' => ['nullable', Rule::in(['week', 'month'])],
            'month' => ['nullable', 'date_format:Y-m'],
            'week_start' => ['nullable', 'date_format:Y-m-d'],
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
        return Expense::query()->whereBetween('expense_date', [$startDate, $endDate]);
    }

    private function safeCell(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'".$value : $value;
    }
}
