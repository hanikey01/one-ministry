<?php

namespace App\Services;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class NotificationOutboxService
{
    /**
     * @param array{email:string,name?:?string,user_id?:?string,variables:array<string,mixed>} $recipient
     * @param array<string, scalar|null> $safeContext
     */
    public function queueEmail(
        string $eventType,
        string $idempotencyKey,
        string $templateKey,
        array $recipient,
        string $purpose = 'operational',
        ?string $subjectType = null,
        ?string $subjectId = null,
        ?string $sourceType = null,
        ?string $sourceId = null,
        ?string $actionText = null,
        array $safeContext = [],
    ): string {
        return DB::transaction(function () use ($eventType, $idempotencyKey, $templateKey, $recipient, $purpose, $subjectType, $subjectId, $sourceType, $sourceId, $actionText, $safeContext): string {
            $event = DB::table('notification_events')->where('idempotency_key', $idempotencyKey)->lockForUpdate()->first();
            if (! $event) {
                $eventId = (string) Str::uuid();
                DB::table('notification_events')->insertOrIgnore([
                    'id' => $eventId,
                    'event_type' => $eventType,
                    'purpose' => $purpose,
                    'idempotency_key' => $idempotencyKey,
                    'subject_type' => $subjectType,
                    'subject_id' => $subjectId,
                    'safe_context' => $safeContext === [] ? null : json_encode($safeContext, JSON_THROW_ON_ERROR),
                    'status' => 'pending',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $eventId = (string) DB::table('notification_events')->where('idempotency_key', $idempotencyKey)->value('id');
            } else {
                $eventId = $event->id;
            }

            $address = strtolower(trim($recipient['email']));
            $delivery = DB::table('notification_deliveries')
                ->where('event_id', $eventId)
                ->where('channel', 'email')
                ->where('recipient_address', $address)
                ->first();
            if ($delivery) {
                return $delivery->id;
            }

            $deliveryId = (string) Str::uuid();
            DB::table('notification_deliveries')->insertOrIgnore([
                'id' => $deliveryId,
                'event_id' => $eventId,
                'channel' => 'email',
                'recipient_user_id' => $recipient['user_id'] ?? null,
                'recipient_address' => $address,
                'recipient_name' => $recipient['name'] ?? null,
                'template_key' => $templateKey,
                'template_variables_encrypted' => Crypt::encryptString(json_encode($recipient['variables'], JSON_THROW_ON_ERROR)),
                'action_text' => $actionText,
                'source_type' => $sourceType,
                'source_id' => $sourceId,
                'status' => 'pending',
                'available_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            return (string) DB::table('notification_deliveries')
                ->where('event_id', $eventId)->where('channel', 'email')->where('recipient_address', $address)->value('id');
        });
    }

    /** @param array<string, mixed> $variables
     *  @return list<string>
     */
    public function queuePushForUser(string $idempotencyKey, string $templateKey, string $userId, array $variables, ?string $subjectType = null, ?string $subjectId = null, ?string $sourceType = null, ?string $sourceId = null): array
    {
        $eventId = (string) DB::table('notification_events')->where('idempotency_key', $idempotencyKey)->value('id');
        if ($eventId === '') return [];
        $ids = [];
        $subscriptions = DB::table('web_push_subscriptions')->where('user_id', $userId)->whereNull('revoked_at')
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))->get(['id']);
        foreach ($subscriptions as $subscription) {
            $existing = DB::table('notification_deliveries')->where(['event_id' => $eventId, 'channel' => 'web_push', 'recipient_address' => $subscription->id])->value('id');
            if ($existing) { $ids[] = (string) $existing; continue; }
            $id = (string) Str::uuid();
            DB::table('notification_deliveries')->insertOrIgnore([
                'id' => $id, 'event_id' => $eventId, 'channel' => 'web_push', 'recipient_user_id' => $userId,
                'recipient_address' => $subscription->id, 'template_key' => $templateKey,
                'template_variables_encrypted' => Crypt::encryptString(json_encode($variables, JSON_THROW_ON_ERROR)),
                'source_type' => $sourceType, 'source_id' => $sourceId,
                'status' => 'pending', 'available_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            $ids[] = (string) DB::table('notification_deliveries')->where(['event_id' => $eventId, 'channel' => 'web_push', 'recipient_address' => $subscription->id])->value('id');
        }
        if ($ids !== []) DB::table('notification_events')->where('id', $eventId)->update(['status' => 'pending', 'completed_at' => null, 'updated_at' => now()]);
        return $ids;
    }
}
