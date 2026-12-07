<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('photo_evidences', function (Blueprint $table) {
            $table->id();
            $table->string('evidenceable_type');
            $table->unsignedBigInteger('evidenceable_id');
            $table->string('evidence_type', 64);
            $table->string('file_path');
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('last_uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('first_uploaded_at')->nullable();
            $table->timestamp('uploaded_at')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();

            $table->unique(
                ['evidenceable_type', 'evidenceable_id', 'evidence_type'],
                'photo_evidences_record_type_unique',
            );
        });

        $this->backfillExistingEvidence();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('photo_evidences');
    }

    private function backfillExistingEvidence(): void
    {
        $sources = [
            'expenses' => [
                'type' => 'App\\Models\\Expense',
                'events' => ['expense.submitted', 'expense.resubmitted', 'expense.updated', 'expense.paid'],
                'evidence' => [
                    'expense' => ['path' => 'evidence_path', 'uploader' => 'user_id'],
                    'expense_payment' => ['path' => 'payment_evidence_path', 'uploader' => 'paid_by'],
                ],
            ],
            'work_logs' => [
                'type' => 'App\\Models\\WorkLog',
                'events' => ['work_log.submitted', 'work_log.resubmitted', 'work_log.updated'],
                'evidence' => [
                    'work_log' => ['path' => 'evidence_path', 'uploader' => 'user_id'],
                ],
            ],
            'fund_requests' => [
                'type' => 'App\\Models\\FundRequest',
                'events' => [
                    'fund_request.settlement_submitted',
                    'fund_request.disbursed',
                    'fund_request.settled',
                ],
                'evidence' => [
                    'fund_request' => ['path' => 'evidence_path', 'uploader' => 'user_id'],
                    'fund_disbursement' => ['path' => 'disbursement_evidence_path', 'uploader' => 'disbursed_by'],
                    'fund_return' => ['path' => 'return_evidence_path', 'uploader' => 'settlement_verified_by'],
                ],
            ],
            'delivery_order_payments' => [
                'type' => 'App\\Models\\DeliveryOrderPayment',
                'events' => ['delivery_order.payment_recorded'],
                'evidence' => [
                    'delivery_order_payment' => ['path' => 'payment_evidence_path', 'uploader' => 'recorded_by'],
                ],
            ],
            'deliveries' => [
                'type' => 'App\\Models\\Delivery',
                'events' => ['delivery.started', 'delivery.arrived', 'delivery.completed', 'delivery.evidence_updated'],
                'evidence' => [
                    'delivery_ticket' => ['path' => 'ticket_evidence_path', 'uploader' => 'submitted_by'],
                    'delivery_departure' => ['path' => 'departure_evidence_path', 'uploader' => 'submitted_by'],
                    'delivery_arrival' => ['path' => 'arrival_evidence_path', 'uploader' => 'submitted_by'],
                    'delivery_unloading' => ['path' => 'unloading_evidence_path', 'uploader' => 'submitted_by'],
                ],
            ],
        ];

        foreach ($sources as $table => $source) {
            DB::table($table)
                ->where(function ($query) use ($source): void {
                    foreach ($source['evidence'] as $field) {
                        $query->orWhereNotNull($field['path']);
                    }
                })
                ->orderBy('id')
                ->chunkById(200, function ($records) use ($source): void {
                    $recordIds = $records->pluck('id');
                    $auditLogs = DB::table('audit_logs')
                        ->where('auditable_type', $source['type'])
                        ->whereIn('auditable_id', $recordIds)
                        ->whereIn('event', $source['events'])
                        ->orderBy('id')
                        ->get(['id', 'auditable_id', 'actor_id', 'event', 'changes', 'created_at'])
                        ->groupBy('auditable_id');

                    foreach ($records as $record) {
                        foreach ($source['evidence'] as $evidenceType => $field) {
                            $path = $record->{$field['path']};

                            if ($path === null) {
                                continue;
                            }

                            $matches = $auditLogs->get($record->id, collect())
                                ->filter(fn (object $auditLog): bool => $this->matchesEvidenceEvent(
                                    $evidenceType,
                                    $auditLog->event,
                                    $auditLog->changes,
                                ))
                                ->values();
                            $first = $matches->first();
                            $last = $matches->last();
                            $uploaderId = $first?->actor_id ?? $record->{$field['uploader']};
                            $createdAt = now();

                            DB::table('photo_evidences')->insertOrIgnore([
                                'evidenceable_type' => $source['type'],
                                'evidenceable_id' => $record->id,
                                'evidence_type' => $evidenceType,
                                'file_path' => $path,
                                'uploaded_by' => $uploaderId,
                                'last_uploaded_by' => $last?->actor_id ?? $uploaderId,
                                'first_uploaded_at' => $first?->created_at,
                                'uploaded_at' => $last?->created_at,
                                'version' => $last?->id ?? 1,
                                'created_at' => $createdAt,
                                'updated_at' => $createdAt,
                            ]);
                        }
                    }
                });
        }
    }

    private function matchesEvidenceEvent(string $evidenceType, string $event, ?string $changes): bool
    {
        $changes = json_decode($changes ?? '[]', true) ?: [];

        return match ($evidenceType) {
            'expense' => in_array($event, ['expense.submitted', 'expense.resubmitted'], true)
                || ($event === 'expense.updated' && ($changes['evidence_replaced']['new'] ?? false)),
            'expense_payment' => $event === 'expense.paid',
            'work_log' => in_array($event, ['work_log.submitted', 'work_log.resubmitted'], true)
                || ($event === 'work_log.updated' && ($changes['evidence_replaced']['new'] ?? false)),
            'fund_request' => $event === 'fund_request.settlement_submitted',
            'fund_disbursement' => $event === 'fund_request.disbursed',
            'fund_return' => $event === 'fund_request.settled',
            'delivery_order_payment' => $event === 'delivery_order.payment_recorded',
            'delivery_ticket', 'delivery_departure' => $event === 'delivery.started'
                || ($event === 'delivery.evidence_updated' && $this->updatedDeliveryType($changes, $evidenceType)),
            'delivery_arrival' => in_array($event, ['delivery.arrived', 'delivery.completed'], true)
                || ($event === 'delivery.evidence_updated' && $this->updatedDeliveryType($changes, $evidenceType)),
            'delivery_unloading' => $event === 'delivery.completed'
                || ($event === 'delivery.evidence_updated' && $this->updatedDeliveryType($changes, $evidenceType)),
            default => false,
        };
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function updatedDeliveryType(array $changes, string $evidenceType): bool
    {
        $type = str_replace('delivery_', '', $evidenceType);

        return ($changes['evidence_type']['new'] ?? null) === $type;
    }
};
