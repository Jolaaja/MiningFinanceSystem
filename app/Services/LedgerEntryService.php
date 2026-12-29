<?php

namespace App\Services;

use App\Models\CustomerInvoicePayment;
use App\Models\DeliveryOrderPayment;
use App\Models\Expense;
use App\Models\FinancialSetting;
use App\Models\FundRequest;
use App\Models\LedgerReconciliation;
use App\Models\OtherIncome;
use App\Models\Payroll;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class LedgerEntryService
{
    public const TYPE_CUSTOMER_PAYMENT = 'customer_payment';

    public const TYPE_MANUAL_INVOICE_PAYMENT = 'manual_invoice_payment';

    public const TYPE_OTHER_INCOME = 'other_income';

    public const TYPE_FUND_RETURN = 'fund_return';

    public const TYPE_EXPENSE_PAYMENT = 'expense_payment';

    public const TYPE_FUND_DISBURSEMENT = 'fund_disbursement';

    public const TYPE_PAYROLL_PAYMENT = 'payroll_payment';

    public function entriesForPeriod(CarbonImmutable $start, CarbonImmutable $end): Collection
    {
        $entries = collect();
        $reconciliations = LedgerReconciliation::query()
            ->with('reconciler')
            ->get()
            ->keyBy(fn (LedgerReconciliation $record): string => $record->transaction_type.':'.$record->transaction_id);

        DeliveryOrderPayment::query()
            ->whereDate('payment_date', '>=', $start->toDateString())
            ->whereDate('payment_date', '<=', $end->toDateString())
            ->with(['order', 'recorder'])
            ->get()
            ->each(function (DeliveryOrderPayment $payment) use ($entries, $reconciliations): void {
                $entries->push($this->entry(
                    self::TYPE_CUSTOMER_PAYMENT,
                    $payment->id,
                    $payment->payment_date,
                    'incoming',
                    (int) $payment->amount,
                    $payment->payment_method,
                    'Pembayaran pelanggan '.$payment->order->orderNumber(),
                    $payment->order->customer_name,
                    $payment->payment_evidence_path,
                    $payment->recorder?->name,
                    $reconciliations,
                ));
            });

        CustomerInvoicePayment::query()
            ->whereDate('payment_date', '>=', $start->toDateString())
            ->whereDate('payment_date', '<=', $end->toDateString())
            ->with(['invoice.order', 'recorder'])
            ->get()
            ->each(function (CustomerInvoicePayment $payment) use ($entries, $reconciliations): void {
                $invoice = $payment->invoice;
                $entries->push($this->entry(
                    self::TYPE_MANUAL_INVOICE_PAYMENT,
                    $payment->id,
                    $payment->payment_date,
                    'incoming',
                    (int) $payment->amount,
                    $payment->payment_method,
                    'Pembayaran invoice '.$invoice->invoiceNumber(),
                    $invoice->customer_name ?? $invoice->order?->customer_name ?? 'Pelanggan',
                    $payment->payment_evidence_path,
                    $payment->recorder?->name,
                    $reconciliations,
                ));
            });

        OtherIncome::query()
            ->where('status', OtherIncome::STATUS_APPROVED)
            ->whereDate('income_date', '>=', $start->toDateString())
            ->whereDate('income_date', '<=', $end->toDateString())
            ->with('submitter')
            ->get()
            ->each(function (OtherIncome $income) use ($entries, $reconciliations): void {
                $entries->push($this->entry(
                    self::TYPE_OTHER_INCOME,
                    $income->id,
                    $income->income_date,
                    'incoming',
                    (int) $income->amount,
                    null,
                    'Pemasukan lain '.$income->incomeNumber(),
                    $income->received_from ?: $income->source,
                    $income->evidence_path,
                    $income->submitter?->name,
                    $reconciliations,
                ));
            });

        FundRequest::query()
            ->where('status', FundRequest::STATUS_SETTLED)
            ->where('returned_amount', '>', 0)
            ->whereBetween('settlement_verified_at', [$start->startOfDay(), $end->endOfDay()])
            ->with(['requester', 'category'])
            ->get()
            ->each(function (FundRequest $request) use ($entries, $reconciliations): void {
                $entries->push($this->entry(
                    self::TYPE_FUND_RETURN,
                    $request->id,
                    $request->settlement_verified_at,
                    'incoming',
                    (int) $request->returned_amount,
                    null,
                    'Pengembalian sisa '.$request->requestNumber(),
                    $request->requester->name,
                    $request->return_evidence_path,
                    $request->settlementVerifier?->name,
                    $reconciliations,
                ));
            });

        Expense::query()
            ->where('status', Expense::STATUS_APPROVED)
            ->whereNotNull('paid_date')
            ->whereDate('paid_date', '>=', $start->toDateString())
            ->whereDate('paid_date', '<=', $end->toDateString())
            ->with(['category', 'submitter', 'payer'])
            ->get()
            ->each(function (Expense $expense) use ($entries, $reconciliations): void {
                $entries->push($this->entry(
                    self::TYPE_EXPENSE_PAYMENT,
                    $expense->id,
                    $expense->paid_date,
                    'outgoing',
                    (int) $expense->amount,
                    $expense->payment_method,
                    'Pembayaran pengeluaran '.$expense->category->name,
                    $expense->submitter->name,
                    $expense->payment_evidence_path,
                    $expense->payer?->name,
                    $reconciliations,
                ));
            });

        FundRequest::query()
            ->where('disbursed_amount', '>', 0)
            ->whereBetween('disbursed_at', [$start->startOfDay(), $end->endOfDay()])
            ->with(['requester', 'category'])
            ->get()
            ->each(function (FundRequest $request) use ($entries, $reconciliations): void {
                $entries->push($this->entry(
                    self::TYPE_FUND_DISBURSEMENT,
                    $request->id,
                    $request->disbursed_at,
                    'outgoing',
                    (int) $request->disbursed_amount,
                    $request->disbursement_method,
                    'Pencairan dana '.$request->requestNumber(),
                    $request->requester->name,
                    $request->disbursement_evidence_path,
                    $request->disburser?->name,
                    $reconciliations,
                ));
            });

        Payroll::query()
            ->where('status', Payroll::STATUS_PAID)
            ->whereNotNull('paid_date')
            ->whereDate('paid_date', '>=', $start->toDateString())
            ->whereDate('paid_date', '<=', $end->toDateString())
            ->with(['items', 'payer'])
            ->get()
            ->each(function (Payroll $payroll) use ($entries, $reconciliations): void {
                $entries->push($this->entry(
                    self::TYPE_PAYROLL_PAYMENT,
                    $payroll->id,
                    $payroll->paid_date,
                    'outgoing',
                    $payroll->netAmount(),
                    $payroll->payment_method,
                    'Pembayaran gaji '.$payroll->employee_name,
                    $payroll->employee_name,
                    $payroll->payment_evidence_path,
                    $payroll->payer?->name,
                    $reconciliations,
                ));
            });

        return $entries
            ->sortByDesc(fn (array $entry): string => $entry['date']->toIso8601String().'-'.$entry['transaction_id'])
            ->values();
    }

    public function openingBalance(CarbonImmutable $start): int
    {
        $setting = FinancialSetting::query()->first();

        if ($setting === null) {
            return $this->historicalOpeningBalance($start);
        }

        $effectiveDate = CarbonImmutable::parse($setting->effective_date)->startOfDay();

        if ($start->startOfDay()->lessThan($effectiveDate)) {
            return $this->historicalOpeningBalance($start);
        }

        return (int) $setting->opening_balance
            + $this->historicalOpeningBalance($start)
            - $this->historicalOpeningBalance($effectiveDate);
    }

    private function historicalOpeningBalance(CarbonImmutable $start): int
    {
        $incoming = DeliveryOrderPayment::query()->where('payment_date', '<', $start->toDateString())->sum('amount')
            + CustomerInvoicePayment::query()->where('payment_date', '<', $start->toDateString())->sum('amount')
            + OtherIncome::query()
                ->where('status', OtherIncome::STATUS_APPROVED)
                ->where('income_date', '<', $start->toDateString())
                ->sum('amount')
            + FundRequest::query()
                ->where('status', FundRequest::STATUS_SETTLED)
                ->where('returned_amount', '>', 0)
                ->where('settlement_verified_at', '<', $start->startOfDay())
                ->sum('returned_amount');
        $outgoing = Expense::query()
            ->where('status', Expense::STATUS_APPROVED)
            ->whereNotNull('paid_date')
            ->where('paid_date', '<', $start->toDateString())
            ->sum('amount')
            + FundRequest::query()
                ->where('disbursed_amount', '>', 0)
                ->where('disbursed_at', '<', $start->startOfDay())
                ->sum('disbursed_amount')
            + Payroll::query()
                ->where('status', Payroll::STATUS_PAID)
                ->whereNotNull('paid_date')
                ->where('paid_date', '<', $start->toDateString())
                ->with('items')
                ->get()
                ->sum(fn (Payroll $payroll): int => $payroll->netAmount());

        return (int) $incoming - (int) $outgoing;
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $entries
     * @return array{incoming: int, outgoing: int}
     */
    public function movementTotals(Collection $entries): array
    {
        return [
            'incoming' => (int) $entries->where('direction', 'incoming')->sum('amount'),
            'outgoing' => (int) $entries->where('direction', 'outgoing')->sum('amount'),
        ];
    }

    public function filter(Collection $entries, ?string $view): Collection
    {
        return (match ($view) {
            'today' => $entries->filter(fn (array $entry): bool => $entry['date']->isToday()),
            'cash' => $entries->filter(fn (array $entry): bool => $entry['method'] === DeliveryOrderPayment::METHOD_CASH),
            'bank' => $entries->filter(fn (array $entry): bool => $entry['method'] === DeliveryOrderPayment::METHOD_TRANSFER),
            'unreconciled' => $entries->filter(fn (array $entry): bool => $entry['reconciled_at'] === null),
            'missing_evidence' => $entries->filter(fn (array $entry): bool => $entry['evidence_path'] === null),
            default => $entries,
        })->values();
    }

    public function summaries(Collection $entries): array
    {
        return [
            'today' => $this->summary($entries->filter(fn (array $entry): bool => $entry['date']->isToday())),
            'cash' => $this->summary($entries->filter(fn (array $entry): bool => $entry['method'] === DeliveryOrderPayment::METHOD_CASH)),
            'bank' => $this->summary($entries->filter(fn (array $entry): bool => $entry['method'] === DeliveryOrderPayment::METHOD_TRANSFER)),
            'unreconciled' => $this->summary($entries->filter(fn (array $entry): bool => $entry['reconciled_at'] === null)),
            'missing_evidence' => $this->summary($entries->filter(fn (array $entry): bool => $entry['evidence_path'] === null)),
        ];
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $entries
     * @return array{count: int, amount: int}
     */
    private function summary(Collection $entries): array
    {
        return [
            'count' => $entries->count(),
            'amount' => (int) $entries->sum('amount'),
        ];
    }

    /**
     * @param  Collection<string, LedgerReconciliation>  $reconciliations
     * @return array<string, mixed>
     */
    private function entry(
        string $transactionType,
        int $transactionId,
        mixed $date,
        string $direction,
        int $amount,
        ?string $method,
        string $description,
        string $party,
        ?string $evidencePath,
        ?string $recordedBy,
        Collection $reconciliations,
    ): array {
        $reconciliation = $reconciliations->get($transactionType.':'.$transactionId);

        return [
            'key' => $transactionType.':'.$transactionId,
            'transaction_type' => $transactionType,
            'transaction_id' => $transactionId,
            'date' => CarbonImmutable::parse($date),
            'direction' => $direction,
            'amount' => $amount,
            'method' => $method,
            'description' => $description,
            'party' => $party,
            'evidence_path' => $evidencePath,
            'recorded_by' => $recordedBy,
            'reconciled_at' => $reconciliation?->reconciled_at,
            'reconciled_by' => $reconciliation?->reconciler?->name,
            'reconciliation_note' => $reconciliation?->note,
        ];
    }
}
