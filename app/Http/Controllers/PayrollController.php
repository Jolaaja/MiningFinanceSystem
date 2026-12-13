<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\Payroll;
use App\Models\PayrollItem;
use App\Services\AuditTrail;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class PayrollController extends Controller
{
    public function __construct(private AuditTrail $auditTrail) {}

    public function index(Request $request): View
    {
        $month = $this->validatedMonth($request);
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(['all', Payroll::STATUS_UNPAID, Payroll::STATUS_PAID])],
        ]);
        $status = $filters['status'] ?? 'all';
        $monthDate = CarbonImmutable::parse($month.'-01')->toDateString();
        $nextMonthDate = CarbonImmutable::parse($monthDate)->addMonth()->toDateString();

        return view('payrolls.index', [
            'month' => $month,
            'payrolls' => Payroll::query()
                ->where('payroll_month', '>=', $monthDate)
                ->where('payroll_month', '<', $nextMonthDate)
                ->when(
                    $status !== 'all',
                    fn (Builder $query) => $query->where('status', $status),
                )
                ->with(['items', 'payer', 'photoEvidences.lastUploader'])
                ->orderBy('employee_name')
                ->orderBy('id')
                ->paginate(20)
                ->withQueryString(),
            'summary' => $this->summaryForMonth($monthDate),
            'filters' => $filters,
            'statusCounts' => [
                'all' => Payroll::query()
                    ->where('payroll_month', '>=', $monthDate)
                    ->where('payroll_month', '<', $nextMonthDate)
                    ->count(),
                'unpaid' => Payroll::query()
                    ->where('payroll_month', '>=', $monthDate)
                    ->where('payroll_month', '<', $nextMonthDate)
                    ->where('status', Payroll::STATUS_UNPAID)
                    ->count(),
                'paid' => Payroll::query()
                    ->where('payroll_month', '>=', $monthDate)
                    ->where('payroll_month', '<', $nextMonthDate)
                    ->where('status', Payroll::STATUS_PAID)
                    ->count(),
            ],
        ]);
    }

    public function create(Request $request): View
    {
        return view('payrolls.form', [
            'employees' => Employee::query()->where('is_active', true)->orderBy('name')->get(),
            'month' => $this->validatedMonth($request),
            'payroll' => null,
            'items' => [],
            'formTitle' => 'Susun penggajian bulanan',
            'formAction' => route('payrolls.store'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validatePayrollInput($request, true);
        $payrollMonth = CarbonImmutable::parse($validated['payroll_month'].'-01')->toDateString();
        $nextMonthDate = CarbonImmutable::parse($payrollMonth)->addMonth()->toDateString();

        DB::transaction(function () use ($validated, $payrollMonth, $nextMonthDate, $request): void {
            $employee = Employee::query()
                ->lockForUpdate()
                ->findOrFail($validated['employee_id']);

            if (! $employee->is_active) {
                abort(409, 'Penggajian hanya dapat dibuat untuk karyawan aktif.');
            }

            if ($employee->payrolls()
                ->where('payroll_month', '>=', $payrollMonth)
                ->where('payroll_month', '<', $nextMonthDate)
                ->exists()) {
                throw ValidationException::withMessages([
                    'employee_id' => 'Penggajian untuk karyawan dan bulan tersebut sudah tersedia.',
                ]);
            }

            $items = $validated['items'] ?? [];
            $this->assertValidNetAmount($employee->monthly_salary_amount, $items);

            $payroll = Payroll::query()->create([
                'employee_id' => $employee->id,
                'employee_name' => $employee->name,
                'payroll_month' => $payrollMonth,
                'base_salary_amount' => $employee->monthly_salary_amount,
                'status' => Payroll::STATUS_UNPAID,
                'created_by' => $request->user()->id,
            ]);
            $this->replaceItems($payroll, $items);
            $savedItems = $this->auditItems($payroll);

            $this->auditTrail->record(
                $request->user(),
                'payroll.created',
                $payroll,
                'Penggajian bulanan dibuat',
                [
                    'employee_name' => ['old' => null, 'new' => $payroll->employee_name],
                    'payroll_month' => ['old' => null, 'new' => $payroll->payroll_month->format('Y-m')],
                    'base_salary_amount' => ['old' => null, 'new' => $payroll->base_salary_amount],
                    'item_count' => ['old' => 0, 'new' => count($items)],
                    'items' => ['old' => [], 'new' => $savedItems],
                ],
            );
        });

        return redirect()->route('payrolls.index', ['month' => $validated['payroll_month']])
            ->with('success', 'Penggajian berhasil disusun dan menunggu pembayaran.');
    }

    public function show(Payroll $payroll): View
    {
        $payroll->load(['items', 'payer', 'photoEvidences.lastUploader']);

        return view('payrolls.show', ['payroll' => $payroll]);
    }

    public function edit(Payroll $payroll): View
    {
        abort_if($payroll->status === Payroll::STATUS_PAID, 409, 'Penggajian yang sudah dibayar tidak dapat diubah.');
        $payroll->load('items');

        return view('payrolls.form', [
            'employees' => collect(),
            'month' => $payroll->payroll_month->format('Y-m'),
            'payroll' => $payroll,
            'items' => $payroll->items->map(fn (PayrollItem $item): array => [
                'item_type' => $item->item_type,
                'description' => $item->description,
                'amount' => $item->amount,
            ])->all(),
            'formTitle' => 'Ubah rincian penggajian',
            'formAction' => route('payrolls.update', $payroll),
        ]);
    }

    public function update(Request $request, Payroll $payroll): RedirectResponse
    {
        $validated = $this->validatePayrollInput($request, false);

        DB::transaction(function () use ($payroll, $validated, $request): void {
            $lockedPayroll = Payroll::query()->lockForUpdate()->findOrFail($payroll->id);

            if ($lockedPayroll->status !== Payroll::STATUS_UNPAID) {
                abort(409, 'Penggajian yang sudah dibayar tidak dapat diubah.');
            }

            $items = $validated['items'] ?? [];
            $this->assertValidNetAmount($lockedPayroll->base_salary_amount, $items);
            $previousItemCount = $lockedPayroll->items()->count();
            $previousEarnings = $lockedPayroll->items()
                ->where('item_type', PayrollItem::TYPE_EARNING)
                ->sum('amount');
            $previousDeductions = $lockedPayroll->items()
                ->where('item_type', PayrollItem::TYPE_DEDUCTION)
                ->sum('amount');
            $previousItems = $this->auditItems($lockedPayroll);
            $this->replaceItems($lockedPayroll, $items);
            $updatedItems = $this->auditItems($lockedPayroll);
            $newEarnings = collect($items)
                ->where('item_type', PayrollItem::TYPE_EARNING)
                ->sum(fn (array $item): int => (int) $item['amount']);
            $newDeductions = collect($items)
                ->where('item_type', PayrollItem::TYPE_DEDUCTION)
                ->sum(fn (array $item): int => (int) $item['amount']);

            $this->auditTrail->record(
                $request->user(),
                'payroll.updated',
                $lockedPayroll,
                'Rincian penggajian diperbarui',
                [
                    'item_count' => ['old' => $previousItemCount, 'new' => count($items)],
                    'net_amount' => [
                        'old' => $lockedPayroll->base_salary_amount + $previousEarnings - $previousDeductions,
                        'new' => $lockedPayroll->base_salary_amount + $newEarnings - $newDeductions,
                    ],
                    'items' => ['old' => $previousItems, 'new' => $updatedItems],
                ],
            );
        });

        return redirect()->route('payrolls.show', $payroll)->with('success', 'Rincian penggajian berhasil diperbarui.');
    }

    public function markPaid(Request $request, Payroll $payroll): RedirectResponse
    {
        $validated = $request->validate([
            'paid_date' => ['required', 'date', 'before_or_equal:today'],
            'payment_method' => ['required', Rule::in([Payroll::METHOD_TRANSFER, Payroll::METHOD_CASH])],
            'payment_evidence' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ], [
            'payment_evidence.required' => 'Foto bukti pembayaran wajib diunggah.',
        ]);

        $storedEvidencePath = null;

        try {
            DB::transaction(function () use ($payroll, $validated, $request, &$storedEvidencePath): void {
                $lockedPayroll = Payroll::query()->lockForUpdate()->findOrFail($payroll->id);

                if ($lockedPayroll->status !== Payroll::STATUS_UNPAID) {
                    abort(409, 'Pembayaran penggajian ini sudah pernah dicatat.');
                }

                $storedPath = $request->file('payment_evidence')->store(
                    'payrolls/'.$lockedPayroll->id.'/payment',
                    'local',
                );

                if (! is_string($storedPath)) {
                    throw new RuntimeException('Bukti pembayaran gaji gagal disimpan.');
                }

                $storedEvidencePath = $storedPath;
                $lockedPayroll->update([
                    'status' => Payroll::STATUS_PAID,
                    'paid_date' => $validated['paid_date'],
                    'payment_method' => $validated['payment_method'],
                    'payment_evidence_path' => $storedEvidencePath,
                    'paid_by' => $request->user()->id,
                ]);
                $paymentEvidence = $lockedPayroll->photoEvidences()
                    ->where('evidence_type', 'payroll_payment')
                    ->firstOrFail();
                $paymentEvidence->update([
                    'first_uploaded_at' => $paymentEvidence->uploaded_at ?? now(),
                ]);

                $this->auditTrail->record(
                    $request->user(),
                    'payroll.paid',
                    $lockedPayroll,
                    'Pembayaran penggajian dicatat',
                    [
                        'payment_status' => ['old' => Payroll::STATUS_UNPAID, 'new' => Payroll::STATUS_PAID],
                        'paid_date' => ['old' => null, 'new' => $lockedPayroll->paid_date->toDateString()],
                        'payment_method' => ['old' => null, 'new' => $lockedPayroll->payment_method],
                        'net_amount' => ['old' => null, 'new' => $lockedPayroll->load('items')->netAmount()],
                        'payment_evidence_attached' => ['old' => false, 'new' => true],
                    ],
                );
            });
        } catch (Throwable $exception) {
            if (
                $storedEvidencePath !== null
                && ! Storage::disk('local')->delete($storedEvidencePath)
            ) {
                report(new RuntimeException('Bukti pembayaran gaji gagal dibersihkan setelah transaksi dibatalkan.'));
            }

            throw $exception;
        }

        return redirect()->route('payrolls.show', $payroll)->with('success', 'Pembayaran gaji berhasil dicatat.');
    }

    public function paymentEvidence(Request $request, Payroll $payroll): BinaryFileResponse
    {
        $evidencePath = $payroll->payment_evidence_path;
        abort_if($evidencePath === null, 404);
        abort_unless($request->user()->can('manage-payroll'), 404);
        abort_unless(str_starts_with($evidencePath, 'payrolls/'.$payroll->id.'/payment/'), 404);

        $disk = Storage::disk('local');
        abort_unless($disk->exists($evidencePath), 404);

        return response()->file($disk->path($evidencePath), [
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function summary(Request $request): View
    {
        $month = $this->validatedMonth($request);

        return view('payrolls.summary', [
            'month' => $month,
            'summary' => $this->summaryForMonth(CarbonImmutable::parse($month.'-01')->toDateString()),
        ]);
    }

    /**
     * @return array{count: int, base_salary_total: int, earning_total: int, gross_total: int, deduction_total: int, net_total: int, paid_count: int, paid_total: int, unpaid_count: int, unpaid_total: int}
     */
    private function summaryForMonth(string $monthDate): array
    {
        $nextMonthDate = CarbonImmutable::parse($monthDate)->addMonth()->toDateString();
        $payrolls = Payroll::query()
            ->where('payroll_month', '>=', $monthDate)
            ->where('payroll_month', '<', $nextMonthDate)
            ->withSum([
                'items as earning_total' => fn (Builder $query) => $query->where('item_type', PayrollItem::TYPE_EARNING),
            ], 'amount')
            ->withSum([
                'items as deduction_total' => fn (Builder $query) => $query->where('item_type', PayrollItem::TYPE_DEDUCTION),
            ], 'amount')
            ->get(['id', 'base_salary_amount', 'status']);

        $summary = [
            'count' => $payrolls->count(),
            'base_salary_total' => 0,
            'earning_total' => 0,
            'gross_total' => 0,
            'deduction_total' => 0,
            'net_total' => 0,
            'paid_count' => 0,
            'paid_total' => 0,
            'unpaid_count' => 0,
            'unpaid_total' => 0,
        ];

        foreach ($payrolls as $record) {
            $earnings = (int) ($record->earning_total ?? 0);
            $deductions = (int) ($record->deduction_total ?? 0);
            $gross = $record->base_salary_amount + $earnings;
            $net = $gross - $deductions;

            $summary['base_salary_total'] += $record->base_salary_amount;
            $summary['earning_total'] += $earnings;
            $summary['gross_total'] += $gross;
            $summary['deduction_total'] += $deductions;
            $summary['net_total'] += $net;

            if ($record->status === Payroll::STATUS_PAID) {
                $summary['paid_count']++;
                $summary['paid_total'] += $net;
            } else {
                $summary['unpaid_count']++;
                $summary['unpaid_total'] += $net;
            }
        }

        return $summary;
    }

    /**
     * @return array<string, mixed>
     */
    private function validatePayrollInput(Request $request, bool $isNew): array
    {
        $items = $request->input('items', []);

        if (is_array($items)) {
            $items = array_values(array_filter($items, fn (mixed $item): bool => ! is_array($item)
                || collect($item)->contains(fn (mixed $value): bool => filled($value))));
            $request->merge(['items' => $items]);
        }

        $rules = [
            'items' => ['nullable', 'array', 'max:30'],
            'items.*.item_type' => ['required', Rule::in([PayrollItem::TYPE_EARNING, PayrollItem::TYPE_DEDUCTION])],
            'items.*.description' => ['required', 'string', 'max:255'],
            'items.*.amount' => ['required', 'integer', 'min:1', 'max:999999999999999'],
        ];

        if ($isNew) {
            $rules = [
                'employee_id' => ['required', 'integer', Rule::exists('employees', 'id')->where('is_active', true)],
                'payroll_month' => ['required', 'date_format:Y-m'],
                ...$rules,
            ];
        }

        return $request->validate($rules);
    }

    /**
     * @param  array<int, array{item_type: string, description: string, amount: int|string}>  $items
     */
    private function assertValidNetAmount(int $baseSalary, array $items): void
    {
        $earnings = collect($items)
            ->where('item_type', PayrollItem::TYPE_EARNING)
            ->sum(fn (array $item): int => (int) $item['amount']);
        $deductions = collect($items)
            ->where('item_type', PayrollItem::TYPE_DEDUCTION)
            ->sum(fn (array $item): int => (int) $item['amount']);

        if ($deductions > $baseSalary + $earnings) {
            throw ValidationException::withMessages([
                'items' => 'Total potongan tidak boleh melebihi total gaji dan penghasilan tambahan.',
            ]);
        }
    }

    /**
     * @param  array<int, array{item_type: string, description: string, amount: int|string}>  $items
     */
    private function replaceItems(Payroll $payroll, array $items): void
    {
        $payroll->items()->delete();

        foreach ($items as $item) {
            $payroll->items()->create([
                'item_type' => $item['item_type'],
                'description' => trim($item['description']),
                'amount' => $item['amount'],
            ]);
        }
    }

    /**
     * @return array<int, array{item_type: string, description: string, amount: int}>
     */
    private function auditItems(Payroll $payroll): array
    {
        return $payroll->items()
            ->orderBy('id')
            ->get(['item_type', 'description', 'amount'])
            ->map(fn (PayrollItem $item): array => [
                'item_type' => $item->item_type,
                'description' => $item->description,
                'amount' => $item->amount,
            ])
            ->all();
    }

    private function validatedMonth(Request $request): string
    {
        $validated = $request->validate([
            'month' => ['nullable', 'date_format:Y-m'],
        ]);

        return $validated['month'] ?? now()->format('Y-m');
    }
}
