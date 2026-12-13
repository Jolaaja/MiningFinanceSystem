<?php

namespace App\Notifications;

use App\Models\AuditLog;
use Illuminate\Notifications\Notification;

class FinanceActivityNotification extends Notification
{
    public function __construct(
        public readonly AuditLog $auditLog,
        public readonly string $actorName,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        return [
            'subject' => 'audit_activity',
            'subject_id' => (int) $this->auditLog->getKey(),
            'status' => 'recorded',
            'title' => $this->auditLog->eventLabel(),
            'message' => $this->actorName.' membuat perubahan keuangan: '.$this->auditLog->summary.'.',
        ];
    }
}
