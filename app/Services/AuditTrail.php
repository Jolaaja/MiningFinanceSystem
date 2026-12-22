<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use App\Notifications\FinanceActivityNotification;
use Illuminate\Database\Eloquent\Model;

class AuditTrail
{
    private const FINANCE_EVENT_PREFIXES = [
        'customer_invoice.',
        'delivery.',
        'delivery_order.',
        'employee.',
        'expense.',
        'expense_category.',
        'fund_request.',
        'monthly_budget.',
        'other_income.',
        'payroll.',
        'photo_evidence.',
        'payout_account.',
        'vehicle_rate.',
        'vehicle_revenue_recap.',
        'vehicle_visit.',
    ];

    private const EVENTS_WITH_EXISTING_FINANCE_NOTIFICATIONS = [
        'delivery.completed',
        'delivery.resubmitted',
        'expense.resubmitted',
        'expense.submitted',
        'expense.updated',
        'fund_request.settlement_submitted',
        'fund_request.submitted',
        'other_income.submitted',
    ];

    private const EVENTS_WITHOUT_FINANCE_ACTIVITY_NOTIFICATION = [
        'delivery.arrived',
        'delivery.started',
    ];

    /**
     * @param  array<string, mixed>  $changes
     */
    public function record(
        User $actor,
        string $event,
        Model $auditable,
        string $summary,
        array $changes = [],
    ): AuditLog {
        $auditLog = AuditLog::query()->create([
            'actor_id' => $actor->id,
            'event' => $event,
            'auditable_type' => $auditable->getMorphClass(),
            'auditable_id' => $auditable->getKey(),
            'summary' => $summary,
            'changes' => $this->withoutSensitiveFields($changes),
        ]);

        if ($this->shouldNotifyFinance($event)) {
            User::query()
                ->where('role', 'finance')
                ->where('is_active', true)
                ->whereKeyNot($actor->getKey())
                ->get()
                ->each(fn (User $financeUser) => $financeUser->notify(
                    new FinanceActivityNotification($auditLog, $actor->name),
                ));
        }

        return $auditLog;
    }

    private function shouldNotifyFinance(string $event): bool
    {
        if (in_array($event, self::EVENTS_WITH_EXISTING_FINANCE_NOTIFICATIONS, true)
            || in_array($event, self::EVENTS_WITHOUT_FINANCE_ACTIVITY_NOTIFICATION, true)) {
            return false;
        }

        foreach (self::FINANCE_EVENT_PREFIXES as $prefix) {
            if (str_starts_with($event, $prefix)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function withoutSensitiveFields(array $changes): array
    {
        $sensitiveFields = [
            'access_token',
            'api_key',
            'api_secret',
            'authorization',
            'bank_account_name',
            'bank_account_number',
            'bank_name',
            'current_password',
            'password',
            'password_confirmation',
            'password_hash',
            'refresh_token',
            'remember_token',
            'token',
        ];

        foreach ($changes as $field => $value) {
            if (in_array(strtolower((string) $field), $sensitiveFields, true)) {
                unset($changes[$field]);
            } elseif (is_array($value)) {
                $changes[$field] = $this->withoutSensitiveFields($value);
            }
        }

        return $changes;
    }
}
