<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class AuditTrail
{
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
        return AuditLog::query()->create([
            'actor_id' => $actor->id,
            'event' => $event,
            'auditable_type' => $auditable->getMorphClass(),
            'auditable_id' => $auditable->getKey(),
            'summary' => $summary,
            'changes' => $this->withoutSensitiveFields($changes),
        ]);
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
