<?php

namespace App\Services;

use Illuminate\Support\Collection;

final class StaffNotificationService
{
    public function __construct(
        private readonly NotificationRecipientResolver $recipients,
        private readonly NotificationDispatcher $notifications,
    ) {}

    public function permission(string $permission, string $eventType, string $subjectType, string $subjectId, string $actionName, string $sourceName, string $actionUrl, string $scopeType = 'installation', ?string $scopeId = null, ?string $revision = null): void
    {
        $this->send($this->recipients->forPermission($permission, $scopeType, $scopeId), $eventType, $subjectType, $subjectId, $actionName, $sourceName, $actionUrl, $revision);
    }

    public function department(string $departmentId, string $eventType, string $subjectType, string $subjectId, string $actionName, string $sourceName, string $actionUrl): void
    {
        $this->send($this->recipients->forDepartmentManagers($departmentId), $eventType, $subjectType, $subjectId, $actionName, $sourceName, $actionUrl);
    }

    public function operational(string $permission, string $eventType, string $subjectType, string $subjectId, string $operationName, string $operationState, string $actionUrl): void
    {
        foreach ($this->recipients->forPermission($permission) as $recipient) {
            $this->notifications->email(
                eventType: $eventType, idempotencyKey: $eventType.':'.$subjectId,
                templateKey: 'operational_alert', recipient: $recipient->email,
                variables: ['staff_name' => $recipient->name, 'operation_name' => $operationName, 'operation_state' => $operationState, 'action_url' => $actionUrl],
                recipientName: $recipient->name, recipientUserId: $recipient->id,
                subjectType: $subjectType, subjectId: $subjectId, actionText: 'Review operations',
                attemptNow: false, purpose: 'operational',
            );
        }
    }

    /** @param Collection<int, object{id:string,name:string,email:string}> $recipients */
    private function send(Collection $recipients, string $eventType, string $subjectType, string $subjectId, string $actionName, string $sourceName, string $actionUrl, ?string $revision = null): void
    {
        foreach ($recipients as $recipient) {
            $this->notifications->email(
                eventType: $eventType, idempotencyKey: $eventType.':'.$subjectId.($revision === null ? '' : ':'.$revision),
                templateKey: 'staff_action_required', recipient: $recipient->email,
                variables: ['staff_name' => $recipient->name, 'action_name' => $actionName, 'source_name' => $sourceName, 'action_url' => $actionUrl],
                recipientName: $recipient->name, recipientUserId: $recipient->id,
                subjectType: $subjectType, subjectId: $subjectId, actionText: 'Open staff workspace',
                attemptNow: false, purpose: 'operational',
            );
        }
    }
}
