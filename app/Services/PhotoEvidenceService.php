<?php

namespace App\Services;

use App\Models\Delivery;
use App\Models\DeliveryOrderPayment;
use App\Models\Expense;
use App\Models\FundRequest;
use App\Models\OtherIncome;
use App\Models\Payroll;
use App\Models\PhotoEvidence;
use App\Models\User;
use App\Models\WorkLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class PhotoEvidenceService
{
    /**
     * @var array<string, array{model: class-string<Model>, path: string, uploader: string, captured_at?: string}>
     */
    private const DEFINITIONS = [
        'expense' => [
            'model' => Expense::class,
            'path' => 'evidence_path',
            'uploader' => 'user_id',
        ],
        'expense_payment' => [
            'model' => Expense::class,
            'path' => 'payment_evidence_path',
            'uploader' => 'paid_by',
        ],
        'work_log' => [
            'model' => WorkLog::class,
            'path' => 'evidence_path',
            'uploader' => 'user_id',
        ],
        'fund_request' => [
            'model' => FundRequest::class,
            'path' => 'evidence_path',
            'uploader' => 'user_id',
        ],
        'fund_disbursement' => [
            'model' => FundRequest::class,
            'path' => 'disbursement_evidence_path',
            'uploader' => 'disbursed_by',
        ],
        'fund_return' => [
            'model' => FundRequest::class,
            'path' => 'return_evidence_path',
            'uploader' => 'settlement_verified_by',
        ],
        'delivery_order_payment' => [
            'model' => DeliveryOrderPayment::class,
            'path' => 'payment_evidence_path',
            'uploader' => 'recorded_by',
        ],
        'other_income' => [
            'model' => OtherIncome::class,
            'path' => 'evidence_path',
            'uploader' => 'submitted_by',
        ],
        'payroll_payment' => [
            'model' => Payroll::class,
            'path' => 'payment_evidence_path',
            'uploader' => 'paid_by',
        ],
        'delivery_ticket' => [
            'model' => Delivery::class,
            'path' => 'ticket_evidence_path',
            'uploader' => 'submitted_by',
            'captured_at' => 'ticket_evidence_captured_at',
        ],
        'delivery_departure' => [
            'model' => Delivery::class,
            'path' => 'departure_evidence_path',
            'uploader' => 'submitted_by',
            'captured_at' => 'departure_evidence_captured_at',
        ],
        'delivery_arrival' => [
            'model' => Delivery::class,
            'path' => 'arrival_evidence_path',
            'uploader' => 'submitted_by',
            'captured_at' => 'arrival_evidence_captured_at',
        ],
        'delivery_unloading' => [
            'model' => Delivery::class,
            'path' => 'unloading_evidence_path',
            'uploader' => 'submitted_by',
            'captured_at' => 'unloading_evidence_captured_at',
        ],
    ];

    /**
     * @return array{model: class-string<Model>, path: string, uploader: string, captured_at?: string}
     */
    public function definition(string $evidenceType): array
    {
        abort_unless(isset(self::DEFINITIONS[$evidenceType]), 404);

        return self::DEFINITIONS[$evidenceType];
    }

    /**
     * @return array<string, array{model: class-string<Model>, path: string, uploader: string, captured_at?: string}>
     */
    public function definitions(): array
    {
        return self::DEFINITIONS;
    }

    public function canView(User $user, PhotoEvidence $photoEvidence): bool
    {
        $record = $photoEvidence->evidenceable;

        if ($record === null || $record::class !== $this->definition($photoEvidence->evidence_type)['model']) {
            return false;
        }

        if (
            $user->role === 'operator'
            && ! (
                ($record instanceof Expense && $record->user_id === $user->id)
                || ($record instanceof OtherIncome && $record->submitted_by === $user->id)
            )
        ) {
            return false;
        }

        return match (true) {
            $record instanceof Expense => $user->canViewAllExpenses() || $user->id === $record->user_id,
            $record instanceof WorkLog => $user->canViewAllOperations() || $user->id === $record->user_id,
            $record instanceof FundRequest => $user->role === 'finance' || $user->id === $record->user_id,
            $record instanceof Delivery => ($user->canViewAllOperations() || $user->id === $record->submitted_by)
                && (! $user->canReviewFinance()
                    || $record->status !== Delivery::STATUS_IN_PROGRESS
                    || $record->submitted_by === $user->id),
            $record instanceof DeliveryOrderPayment => $user->can('manage-customer-payments')
                || $user->can('view-business-reports'),
            $record instanceof OtherIncome => $user->role === 'finance' || $user->id === $record->submitted_by,
            $record instanceof Payroll => $user->can('manage-payroll'),
            default => false,
        };
    }

    public function canEdit(User $user, PhotoEvidence $photoEvidence): bool
    {
        $definition = $this->definition($photoEvidence->evidence_type);
        $record = $photoEvidence->evidenceable;
        if ($record instanceof Payroll && $record->status === Payroll::STATUS_PAID) {
            return false;
        }

        $returnedDeliveryCorrection = $record instanceof Delivery
            && $record->status === Delivery::STATUS_REJECTED
            && $record->submitted_by === $user->id;

        return $record !== null
            && $this->canView($user, $photoEvidence)
            && $photoEvidence->uploaded_by === $user->id
            && ($photoEvidence->first_uploaded_at?->isToday() === true || $returnedDeliveryCorrection)
            && $record->{$definition['path']} === $photoEvidence->file_path;
    }

    public function assertCanEdit(User $user, PhotoEvidence $photoEvidence, string $errorKey = 'evidence'): void
    {
        abort_unless(
            ! ($photoEvidence->evidenceable instanceof Payroll
                && $photoEvidence->evidenceable->status === Payroll::STATUS_PAID),
            404,
        );
        abort_unless($this->canView($user, $photoEvidence), 404);
        abort_unless($photoEvidence->uploaded_by === $user->id, 404);

        $returnedDeliveryCorrection = $photoEvidence->evidenceable instanceof Delivery
            && $photoEvidence->evidenceable->status === Delivery::STATUS_REJECTED
            && $photoEvidence->evidenceable->submitted_by === $user->id;

        if ($photoEvidence->first_uploaded_at === null && ! $returnedDeliveryCorrection) {
            throw ValidationException::withMessages([
                $errorKey => 'Tanggal unggah pertama tidak diketahui, sehingga foto ini tidak dapat diganti.',
            ]);
        }

        if (! $returnedDeliveryCorrection && ! $photoEvidence->first_uploaded_at->isToday()) {
            throw ValidationException::withMessages([
                $errorKey => 'Foto hanya dapat diganti pada tanggal pertama foto tersebut diunggah.',
            ]);
        }

        abort_unless(
            $photoEvidence->evidenceable?->{$this->definition($photoEvidence->evidence_type)['path']} === $photoEvidence->file_path,
            409,
        );
    }

    public function url(PhotoEvidence $photoEvidence): string
    {
        $record = $photoEvidence->evidenceable;
        abort_unless($record !== null, 404);

        return match ($photoEvidence->evidence_type) {
            'expense' => route('expenses.evidence', ['expense' => $record, 'v' => $photoEvidence->version]),
            'expense_payment' => route('expenses.payment-evidence', ['expense' => $record, 'v' => $photoEvidence->version]),
            'work_log' => route('work-logs.evidence', ['workLog' => $record, 'v' => $photoEvidence->version]),
            'fund_request' => route('fund-requests.evidence', ['fundRequest' => $record, 'v' => $photoEvidence->version]),
            'fund_disbursement' => route('fund-requests.disbursement-evidence', ['fundRequest' => $record, 'v' => $photoEvidence->version]),
            'fund_return' => route('fund-requests.return-evidence', ['fundRequest' => $record, 'v' => $photoEvidence->version]),
            'delivery_order_payment' => route('delivery-order-payments.evidence', ['payment' => $record, 'v' => $photoEvidence->version]),
            'other_income' => route('other-incomes.evidence', ['otherIncome' => $record, 'v' => $photoEvidence->version]),
            'payroll_payment' => route('payrolls.payment-evidence', ['payroll' => $record, 'v' => $photoEvidence->version]),
            'delivery_ticket' => route('deliveries.evidence', ['delivery' => $record, 'evidenceType' => 'ticket', 'v' => $photoEvidence->version]),
            'delivery_departure' => route('deliveries.evidence', ['delivery' => $record, 'evidenceType' => 'departure', 'v' => $photoEvidence->version]),
            'delivery_arrival' => route('deliveries.evidence', ['delivery' => $record, 'evidenceType' => 'arrival', 'v' => $photoEvidence->version]),
            'delivery_unloading' => route('deliveries.evidence', ['delivery' => $record, 'evidenceType' => 'unloading', 'v' => $photoEvidence->version]),
            default => abort(404),
        };
    }

    public function uploadDirectory(PhotoEvidence $photoEvidence): string
    {
        $record = $photoEvidence->evidenceable;
        abort_unless($record !== null, 404);

        return match ($record::class) {
            Expense::class => $photoEvidence->evidence_type === 'expense_payment'
                ? 'expenses/'.$record->id.'/payment'
                : 'expenses/'.$record->id,
            WorkLog::class => 'work-logs/'.$record->id,
            FundRequest::class => 'fund-requests/'.$record->id,
            DeliveryOrderPayment::class => 'delivery-order-payments/'.$record->delivery_order_id,
            OtherIncome::class => 'other-incomes',
            Payroll::class => 'payrolls/'.$record->id.'/payment',
            Delivery::class => 'deliveries/'.$record->id,
            default => abort(404),
        };
    }

    public function registerUntrackedExistingEvidence(): void
    {
        foreach (array_unique(array_column(self::DEFINITIONS, 'model')) as $modelClass) {
            $modelClass::query()
                ->where(function ($query) use ($modelClass): void {
                    foreach (self::DEFINITIONS as $evidenceType => $definition) {
                        if ($definition['model'] === $modelClass) {
                            $query->orWhereNotNull($definition['path']);
                        }
                    }
                })
                ->orderBy('id')
                ->chunkById(200, function ($records) use ($modelClass): void {
                    foreach ($records as $record) {
                        foreach (self::DEFINITIONS as $evidenceType => $definition) {
                            if ($definition['model'] !== $modelClass || $record->{$definition['path']} === null) {
                                continue;
                            }

                            PhotoEvidence::query()->firstOrCreate(
                                [
                                    'evidenceable_type' => $record->getMorphClass(),
                                    'evidenceable_id' => $record->getKey(),
                                    'evidence_type' => $evidenceType,
                                ],
                                [
                                    'file_path' => $record->{$definition['path']},
                                    'uploaded_by' => $record->{$definition['uploader']},
                                    'last_uploaded_by' => $record->{$definition['uploader']},
                                    'first_uploaded_at' => null,
                                    'uploaded_at' => null,
                                    'version' => 1,
                                ],
                            );
                        }
                    }
                });
        }
    }
}
