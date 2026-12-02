<?php

namespace App\Services;

use App\Models\User;

final class AccountSecurityNotificationService
{
    public function __construct(private readonly NotificationDispatcher $notifications) {}

    public function changed(User $user, string $action, string $revision): void
    {
        $this->notifications->email(
            eventType: 'security.account.changed', idempotencyKey: 'security-change:'.$user->id.':'.$revision,
            templateKey: 'security_alert', recipient: $user->email,
            variables: ['user_name' => $user->name, 'security_action' => $action, 'action_url' => route('staff.security')],
            recipientName: $user->name, recipientUserId: $user->id, subjectType: 'user', subjectId: $user->id,
            actionText: 'Review account security', attemptNow: false,
        );
    }
}
