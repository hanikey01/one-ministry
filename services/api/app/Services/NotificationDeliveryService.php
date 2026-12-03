<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

final class NotificationDeliveryService
{
    public function __construct(
        private readonly EmailTemplateService $templates,
        private readonly WebPushDeliveryService $webPush,
    ) {}

    /** @return 'sent'|'failed'|'deferred'|'skipped' */
    public function process(string $deliveryId, bool $force = false): string
    {
        $delivery = DB::transaction(function () use ($deliveryId, $force): ?object {
            $row = DB::table('notification_deliveries')->where('id', $deliveryId)->lockForUpdate()->first();
            if (! $row || $row->status === 'sent' || (int) $row->attempts >= (int) $row->max_attempts) return null;
            $staleClaim = $row->status === 'sending' && $row->last_attempt_at && CarbonImmutable::parse($row->last_attempt_at)->lte(now()->subMinutes(15));
            if (! $force && ! $staleClaim && ($row->status === 'sending' || now()->lt($row->available_at))) return (object) ['deferred' => true];
            DB::table('notification_deliveries')->where('id', $deliveryId)->update([
                'status' => 'sending', 'attempts' => (int) $row->attempts + 1,
                'last_attempt_at' => now(), 'failure_code' => null, 'updated_at' => now(),
            ]);
            $row->attempts = (int) $row->attempts + 1;
            return $row;
        });
        if (! $delivery) return 'skipped';
        if (isset($delivery->deferred)) return 'deferred';

        // A delayed retry must not turn an early reminder into a late one.
        if ($delivery->source_type === 'service_reminder_delivery' && $delivery->source_id) {
            $reminder = DB::table('service_reminder_deliveries')
                ->join('service_reminder_subscriptions', 'service_reminder_subscriptions.id', '=', 'service_reminder_deliveries.subscription_id')
                ->leftJoin('notification_preferences', 'notification_preferences.person_id', '=', 'service_reminder_subscriptions.person_id')
                ->where('service_reminder_deliveries.id', $delivery->source_id)
                ->first(['service_reminder_subscriptions.person_id', 'service_reminder_subscriptions.lead_minutes', 'service_reminder_deliveries.service_occurrence_id',
                    'notification_preferences.program_reminders_enabled', 'notification_preferences.program_reminders_day_enabled', 'notification_preferences.program_reminders_hour_enabled']);
            $timingEnabled = $reminder ? ((int) $reminder->lead_minutes === 1440 ? $reminder->program_reminders_day_enabled : $reminder->program_reminders_hour_enabled) : null;
            $disabled = ! $reminder || ($reminder->program_reminders_enabled !== null && ! (bool) $reminder->program_reminders_enabled)
                || ($timingEnabled !== null && ! (bool) $timingEnabled)
                || DB::table('program_reminder_mutes')->where('person_id', $reminder->person_id)->where('service_occurrence_id', $reminder->service_occurrence_id)->exists();
            if ($disabled) {
                DB::table('notification_deliveries')->where('id', $deliveryId)->update([
                    'status' => 'expired', 'failure_code' => 'reminder_disabled', 'updated_at' => now(),
                ]);
                $this->syncSource($delivery, 'expired', 'reminder_disabled', (int) $delivery->attempts);
                $this->refreshEvent($delivery->event_id);
                return 'skipped';
            }
            $scheduledFor = DB::table('service_reminder_deliveries')->where('id', $delivery->source_id)->value('scheduled_for');
            if ($scheduledFor && CarbonImmutable::parse($scheduledFor, 'UTC')->lt(CarbonImmutable::now('UTC'))) {
                DB::table('notification_deliveries')->where('id', $deliveryId)->update([
                    'status' => 'expired', 'failure_code' => 'reminder_window_elapsed', 'updated_at' => now(),
                ]);
                $this->syncSource($delivery, 'expired', 'reminder_window_elapsed', (int) $delivery->attempts);
                $this->refreshEvent($delivery->event_id);
                return 'skipped';
            }
        }

        try {
            $variables = json_decode(Crypt::decryptString($delivery->template_variables_encrypted), true, 512, JSON_THROW_ON_ERROR);
            if ($delivery->channel === 'web_push') {
                $this->webPush->send($delivery->recipient_address, $delivery->template_key, $variables);
            } else {
                $accepted = $this->templates->send($delivery->template_key, $delivery->recipient_address, $variables, $delivery->recipient_name, $delivery->action_text);
                if (! $accepted) throw new \RuntimeException('template_inactive');
            }
            DB::table('notification_deliveries')->where('id', $deliveryId)->update(['status' => 'sent', 'sent_at' => now(), 'available_at' => now(), 'updated_at' => now()]);
            $this->syncSource($delivery, 'sent', null, (int) $delivery->attempts);
            $this->refreshEvent($delivery->event_id);
            return 'sent';
        } catch (Throwable $error) {
            $failureCode = $error->getMessage() === 'template_inactive' ? 'template_inactive'
                : (str_starts_with($error->getMessage(), 'push_') ? Str::limit($error->getMessage(), 120, '') : Str::limit(Str::snake(class_basename($error)), 120, ''));
            $exhausted = (int) $delivery->attempts >= (int) $delivery->max_attempts;
            $delayMinutes = min(360, 5 * (2 ** max(0, (int) $delivery->attempts - 1)));
            DB::table('notification_deliveries')->where('id', $deliveryId)->update([
                'status' => 'failed', 'failure_code' => $failureCode,
                'available_at' => $exhausted ? now() : now()->addMinutes($delayMinutes), 'updated_at' => now(),
            ]);
            $this->syncSource($delivery, 'failed', $failureCode, (int) $delivery->attempts);
            $this->refreshEvent($delivery->event_id);
            Log::warning('Notification delivery failed.', ['delivery_id' => $deliveryId, 'event_id' => $delivery->event_id, 'failure_code' => $failureCode, 'attempt' => (int) $delivery->attempts]);
            return 'failed';
        }
    }

    public function retry(string $deliveryId): bool
    {
        return DB::table('notification_deliveries')->where('id', $deliveryId)->where('status', 'failed')->update([
            'status' => 'pending', 'attempts' => 0, 'failure_code' => null, 'available_at' => now(), 'updated_at' => now(),
        ]) === 1;
    }

    private function syncSource(object $delivery, string $status, ?string $failureCode, int $attempts): void
    {
        if ($delivery->channel !== 'email') return;
        if ($delivery->source_type === 'donation_receipt' && $delivery->source_id) {
            if ($status === 'sent') DB::table('donation_receipts')->where('id', $delivery->source_id)->update(['sent_at' => now(), 'updated_at' => now()]);
            return;
        }
        if ($delivery->source_type !== 'service_reminder_delivery' || ! $delivery->source_id) return;
        DB::table('service_reminder_deliveries')->where('id', $delivery->source_id)->update([
            'status' => $status, 'attempts' => $attempts, 'failure_code' => $failureCode,
            'last_attempt_at' => now(), 'sent_at' => $status === 'sent' ? now() : null, 'updated_at' => now(),
        ]);
        if (in_array($status, ['sent', 'expired'], true)) {
            $subscriptionId = DB::table('service_reminder_deliveries')->where('id', $delivery->source_id)->value('subscription_id');
            DB::table('service_reminder_subscriptions')->where('id', $subscriptionId)->whereNotNull('service_occurrence_id')->update(['active' => false, 'updated_at' => now()]);
        }
    }

    private function refreshEvent(string $eventId): void
    {
        $deliveries = DB::table('notification_deliveries')->where('event_id', $eventId)->get(['status', 'attempts', 'max_attempts']);
        $complete = $deliveries->isNotEmpty() && $deliveries->every(fn ($item) => $item->status === 'sent');
        $terminalFailure = $deliveries->contains(fn ($item) => $item->status === 'expired' || ($item->status === 'failed' && (int) $item->attempts >= (int) $item->max_attempts));
        DB::table('notification_events')->where('id', $eventId)->update([
            'status' => $complete ? 'completed' : ($terminalFailure ? 'failed' : 'pending'),
            'completed_at' => $complete ? now() : null, 'updated_at' => now(),
        ]);
    }
}
