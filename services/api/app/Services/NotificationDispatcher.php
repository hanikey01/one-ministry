<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;
use Throwable;

final class NotificationDispatcher
{
    public function __construct(
        private readonly NotificationOutboxService $outbox,
        private readonly NotificationDeliveryService $deliveries,
        private readonly WebPushSubscriptionService $pushSubscriptions,
    ) {}

    /**
     * Queue a transactional or operational email without allowing notification
     * infrastructure to roll back the domain action that triggered it.
     *
     * @param array<string, mixed> $variables
     * @param array<string, scalar|null> $safeContext
     */
    public function email(
        string $eventType,
        string $idempotencyKey,
        string $templateKey,
        string $recipient,
        array $variables,
        ?string $recipientName = null,
        ?string $recipientUserId = null,
        ?string $subjectType = null,
        ?string $subjectId = null,
        ?string $sourceType = null,
        ?string $sourceId = null,
        ?string $actionText = null,
        array $safeContext = [],
        bool $attemptNow = true,
        string $purpose = 'transactional',
    ): ?string {
        if (! filter_var($recipient, FILTER_VALIDATE_EMAIL)) return null;
        try {
            $deliveryId = $this->outbox->queueEmail(
                eventType: $eventType,
                idempotencyKey: $idempotencyKey,
                templateKey: $templateKey,
                recipient: ['email' => $recipient, 'name' => $recipientName, 'user_id' => $recipientUserId, 'variables' => $variables],
                subjectType: $subjectType,
                subjectId: $subjectId,
                sourceType: $sourceType,
                sourceId: $sourceId,
                actionText: $actionText,
                safeContext: $safeContext,
                purpose: $purpose,
            );
            if ($attemptNow) $this->deliveries->process($deliveryId);
            if ($recipientUserId && $this->pushSubscriptions->configured()) {
                try {
                    $this->outbox->queuePushForUser(
                        idempotencyKey: $idempotencyKey, templateKey: $templateKey, userId: $recipientUserId,
                        variables: $variables, subjectType: $subjectType, subjectId: $subjectId,
                        sourceType: $sourceType, sourceId: $sourceId,
                    );
                } catch (Throwable $pushError) {
                    Log::warning('Optional Web Push delivery could not be queued; email fallback was preserved.', [
                        'event_type' => $eventType, 'failure_code' => class_basename($pushError),
                    ]);
                }
            }
            return $deliveryId;
        } catch (Throwable $error) {
            Log::warning('Notification could not be queued after the domain action was preserved.', [
                'event_type' => $eventType, 'subject_type' => $subjectType, 'subject_id' => $subjectId,
                'failure_code' => class_basename($error),
            ]);
            return null;
        }
    }
}
