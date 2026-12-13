<?php

namespace App\Http\Controllers;

use App\Models\CustomerInvoicePayment;
use App\Models\DeliveryOrderPayment;
use App\Models\Expense;
use App\Models\FundRequest;
use App\Models\LedgerReconciliation;
use App\Models\OtherIncome;
use App\Models\Payroll;
use App\Models\User;
use App\Services\LedgerEntryService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LedgerController extends Controller
{
    public function __construct(private LedgerEntryService $ledgerEntries) {}

    public function index(Request $request): View
    {
        abort_unless($request->user()->canReviewFinance(), 403);
        [$period, $month, $weekStart, $startDate, $endDate] = $this->periodRange($request);
        $ledgerView = $request->validate([
            'ledger_view' => ['nullable', Rule::in(['today', 'cash', 'bank', 'unreconciled', 'missing_evidence'])],
        ])['ledger_view'] ?? null;
        $start = CarbonImmutable::parse($startDate)->startOfDay();
        $end = CarbonImmutable::parse($endDate)->endOfDay();
        $allEntries = $this->ledgerEntries->entriesForPeriod($start, $end);
        $filteredEntries = $this->ledgerEntries->filter($allEntries, $ledgerView);
        $page = max(1, $request->integer('page'));
        $perPage = 25;
        $entries = new LengthAwarePaginator(
            $filteredEntries->forPage($page, $perPage)->values(),
            $filteredEntries->count(),
            $perPage,
            $page,
            [
                'path' => route('reports.ledger'),
                'query' => $request->query(),
            ],
        );
        $openingBalance = $this->ledgerEntries->openingBalance($start);
        $periodIncoming = (int) $allEntries
            ->where('direction', 'incoming')
            ->sum('amount');
        $periodOutgoing = (int) $allEntries
            ->where('direction', 'outgoing')
            ->sum('amount');
        $summaries = $this->ledgerEntries->summaries($allEntries);

        return view('reports.ledger', [
            'period' => $period,
            'month' => $month,
            'weekStart' => $weekStart,
            'startDate' => $startDate,
            'endDate' => $endDate,
            'ledgerView' => $ledgerView,
            'ledgerEntries' => $entries,
            'ledgerShortcuts' => $summaries,
            'openingBalance' => $openingBalance,
            'periodIncoming' => $periodIncoming,
            'periodOutgoing' => $periodOutgoing,
            'closingBalance' => $openingBalance + $periodIncoming - $periodOutgoing,
            'ledgerCashTotal' => $summaries['cash']['amount'],
            'ledgerBankTotal' => $summaries['bank']['amount'],
            'ledgerUnreconciledCount' => $summaries['unreconciled']['count'],
            'ledgerMissingEvidenceCount' => $summaries['missing_evidence']['count'],
        ]);
    }

    public function reconcile(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'transaction_type' => ['required', Rule::in([
                LedgerEntryService::TYPE_CUSTOMER_PAYMENT,
                LedgerEntryService::TYPE_MANUAL_INVOICE_PAYMENT,
                LedgerEntryService::TYPE_OTHER_INCOME,
                LedgerEntryService::TYPE_FUND_RETURN,
                LedgerEntryService::TYPE_EXPENSE_PAYMENT,
                LedgerEntryService::TYPE_FUND_DISBURSEMENT,
                LedgerEntryService::TYPE_PAYROLL_PAYMENT,
            ])],
            'transaction_id' => ['required', 'integer', 'min:1'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $transaction = $this->resolveTransaction(
            $validated['transaction_type'],
            (int) $validated['transaction_id'],
        );

        if ($transaction === null) {
            throw ValidationException::withMessages([
                'transaction_id' => 'Transaksi yang dipilih tidak ditemukan.',
            ]);
        }

        DB::transaction(function () use ($validated, $user): void {
            LedgerReconciliation::query()->updateOrCreate(
                [
                    'transaction_type' => $validated['transaction_type'],
                    'transaction_id' => (int) $validated['transaction_id'],
                ],
                [
                    'reconciled_by' => $user->id,
                    'reconciled_at' => now(),
                    'note' => filled($validated['note'] ?? null) ? trim($validated['note']) : null,
                ],
            );
        });

        return back()
            ->with('success', 'Transaksi berhasil ditandai telah direkonsiliasi.');
    }

    public function export(Request $request): StreamedResponse
    {
        [$period, $month, $weekStart, $startDate, $endDate] = $this->periodRange($request);
        $ledgerView = $request->validate([
            'ledger_view' => ['nullable', Rule::in(['today', 'cash', 'bank', 'unreconciled', 'missing_evidence'])],
        ])['ledger_view'] ?? null;
        $start = CarbonImmutable::parse($startDate)->startOfDay();
        $end = CarbonImmutable::parse($endDate)->endOfDay();
        $entries = $this->ledgerEntries->filter(
            $this->ledgerEntries->entriesForPeriod($start, $end),
            $ledgerView,
        );

        return response()->streamDownload(function () use ($entries): void {
            $stream = fopen('php://output', 'wb');

            if ($stream === false) {
                throw new RuntimeException('Tidak dapat membuka aliran unduhan Buku Kas.');
            }

            try {
                fwrite($stream, "\xEF\xBB\xBF");
                fputcsv($stream, [
                    'Tanggal',
                    'Jenis',
                    'Keterangan',
                    'Pihak',
                    'Metode',
                    'Arah',
                    'Jumlah (Rp)',
                    'Status rekonsiliasi',
                    'Tanggal rekonsiliasi',
                    'Dicatat oleh',
                    'Catatan rekonsiliasi',
                ], ',', '"', '\\');

                foreach ($entries as $entry) {
                    fputcsv($stream, [
                        $entry['date']->format('Y-m-d'),
                        $entry['transaction_type'],
                        $entry['description'],
                        $entry['party'],
                        $entry['method'] ?? 'Belum dicatat',
                        $entry['direction'] === 'incoming' ? 'Masuk' : 'Keluar',
                        $entry['amount'],
                        $entry['reconciled_at'] === null ? 'Belum direkonsiliasi' : 'Sudah direkonsiliasi',
                        $entry['reconciled_at']?->format('Y-m-d H:i:s') ?? '',
                        $entry['recorded_by'] ?? '',
                        $entry['reconciliation_note'] ?? '',
                    ], ',', '"', '\\');
                }
            } finally {
                fclose($stream);
            }
        }, 'buku-kas-'.$period.'-'.$startDate.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function resolveTransaction(string $transactionType, int $transactionId): ?object
    {
        return match ($transactionType) {
            LedgerEntryService::TYPE_CUSTOMER_PAYMENT => DeliveryOrderPayment::query()->find($transactionId),
            LedgerEntryService::TYPE_MANUAL_INVOICE_PAYMENT => CustomerInvoicePayment::query()->find($transactionId),
            LedgerEntryService::TYPE_OTHER_INCOME => OtherIncome::query()
                ->where('status', OtherIncome::STATUS_APPROVED)
                ->find($transactionId),
            LedgerEntryService::TYPE_FUND_RETURN,
            LedgerEntryService::TYPE_FUND_DISBURSEMENT => FundRequest::query()
                ->when(
                    $transactionType === LedgerEntryService::TYPE_FUND_RETURN,
                    fn ($query) => $query
                        ->where('status', FundRequest::STATUS_SETTLED)
                        ->where('returned_amount', '>', 0),
                    fn ($query) => $query->where('disbursed_amount', '>', 0),
                )
                ->find($transactionId),
            LedgerEntryService::TYPE_EXPENSE_PAYMENT => Expense::query()
                ->where('status', Expense::STATUS_APPROVED)
                ->whereNotNull('paid_date')
                ->find($transactionId),
            LedgerEntryService::TYPE_PAYROLL_PAYMENT => Payroll::query()
                ->where('status', Payroll::STATUS_PAID)
                ->whereNotNull('paid_date')
                ->find($transactionId),
            default => null,
        };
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
}
