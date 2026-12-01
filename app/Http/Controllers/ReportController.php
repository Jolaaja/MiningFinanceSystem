<?php

namespace App\Http\Controllers;

use App\Models\Expense;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function __invoke(Request $request): View
    {
        [$month, $startDate, $endDate] = $this->monthRange($request);
        $approvedExpenses = $this->expensesForPeriod($startDate, $endDate)
            ->where('status', Expense::STATUS_APPROVED);
        $paidExpenses = (clone $approvedExpenses)->whereNotNull('paid_date');

        return view('reports.index', [
            'month' => $month,
            'approvedTotal' => (clone $approvedExpenses)->sum('amount'),
            'paidTotal' => (clone $paidExpenses)->sum('amount'),
            'unpaidApprovedTotal' => (clone $approvedExpenses)->whereNull('paid_date')->sum('amount'),
            'pendingCount' => $this->expensesForPeriod($startDate, $endDate)
                ->where('status', Expense::STATUS_PENDING)
                ->count(),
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
        [$month, $startDate, $endDate] = $this->monthRange($request);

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
        }, "laporan-pengeluaran-{$month}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return array{string, string, string}
     */
    private function monthRange(Request $request): array
    {
        $validated = $request->validate([
            'month' => ['nullable', 'date_format:Y-m'],
        ]);
        $month = $validated['month'] ?? now()->format('Y-m');
        $start = CarbonImmutable::parse($month.'-01');

        return [$month, $start->startOfMonth()->toDateString(), $start->endOfMonth()->toDateString()];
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
