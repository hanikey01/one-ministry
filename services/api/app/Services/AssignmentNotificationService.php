<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

final class AssignmentNotificationService
{
    public function __construct(private readonly NotificationDispatcher $notifications) {}

    public function assigned(?string $userId, string $type, string $subjectId, string $state, string $url, string $revision): void
    {
        if (! $userId) return;
        $user = DB::table('users')->where('id', $userId)->first(['id', 'name', 'email']);
        if (! $user?->email) return;
        $this->notifications->email(
            eventType: 'staff.assignment.updated', idempotencyKey: 'assignment:'.$type.':'.$subjectId.':'.$revision.':'.$userId,
            templateKey: 'assignment_alert', recipient: $user->email,
            variables: ['staff_name' => $user->name, 'assignment_name' => $type, 'assignment_state' => $state, 'action_url' => $url],
            recipientName: $user->name, recipientUserId: $user->id, subjectType: $type, subjectId: $subjectId,
            actionText: 'Open secure workspace', attemptNow: false, purpose: 'operational',
        );
    }
}
