<?php

namespace App\Console\Commands;

use App\Services\NotificationDeliveryService;
use App\Services\NotificationOutboxService;
use App\Services\ServiceReminderTiming;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class SendServiceRemindersCommand extends Command
{
    protected $signature = 'services:send-reminders {--limit=100 : Maximum due reminders to enqueue and attempt}';
    protected $description = 'Enqueue and attempt idempotent member-requested service reminders';

    public function handle(NotificationOutboxService $outbox, NotificationDeliveryService $deliveries, ServiceReminderTiming $timing): int
    {
        $now = CarbonImmutable::now('UTC');
        $limit = max(1, min(500, (int) $this->option('limit')));
        $sent = 0;
        $failed = 0;
        $due = 0;

        // Scan all active subscriptions in bounded chunks. Limiting before the
        // due-time check lets older, non-due subscriptions starve later ones.
        DB::table('service_reminder_subscriptions')
            ->join('people', 'people.id', '=', 'service_reminder_subscriptions.person_id')
            ->leftJoin('notification_preferences', 'notification_preferences.person_id', '=', 'people.id')
            ->where('service_reminder_subscriptions.active', true)
            ->where('service_reminder_subscriptions.channel', 'email')
            ->whereNotNull('people.email')
            ->select([
                'service_reminder_subscriptions.*', 'people.first_name', 'people.preferred_name', 'people.last_name', 'people.email',
                'notification_preferences.quiet_hours_timezone', 'notification_preferences.quiet_hours_start', 'notification_preferences.quiet_hours_end',
            ])
            ->chunkById(200, function ($subscriptions) use ($now, $limit, $outbox, $deliveries, $timing, &$due, &$sent, &$failed): bool {
                foreach ($subscriptions as $subscription) {
                    if ($due >= $limit) return false;
                    $occurrence = $this->dueOccurrence($subscription, $now);
                    if (! $occurrence || $timing->insideQuietHours($now, $subscription->quiet_hours_timezone, $subscription->quiet_hours_start, $subscription->quiet_hours_end)) continue;

                    $existing = DB::table('service_reminder_deliveries')
                        ->where('subscription_id', $subscription->id)
                        ->where('service_occurrence_id', $occurrence->id)
                        ->first();
                    if ($existing?->status === 'sent') continue;

                    if (! $existing) {
                        $serviceDeliveryId = (string) Str::uuid();
                        DB::table('service_reminder_deliveries')->insertOrIgnore([
                            'id' => $serviceDeliveryId, 'subscription_id' => $subscription->id,
                            'service_occurrence_id' => $occurrence->id,
                            'scheduled_for' => $timing->scheduledForUtc(CarbonImmutable::parse($occurrence->starts_at, 'UTC'), (int) $subscription->lead_minutes),
                            'status' => 'pending', 'attempts' => 0, 'created_at' => now(), 'updated_at' => now(),
                        ]);
                        $existing = DB::table('service_reminder_deliveries')
                            ->where('subscription_id', $subscription->id)
                            ->where('service_occurrence_id', $occurrence->id)->first();
                    }

                    $memberTimezone = $subscription->timezone ?: $subscription->quiet_hours_timezone ?: $occurrence->timezone;
                    $start = CarbonImmutable::parse($occurrence->starts_at, 'UTC');
                    $memberName = trim(($subscription->preferred_name ?: $subscription->first_name).' '.($subscription->last_name ?? ''));
                    $notificationDeliveryId = $outbox->queueEmail(
                        eventType: 'service.reminder.due',
                        idempotencyKey: 'service-reminder:'.$subscription->id.':'.$occurrence->id,
                        templateKey: 'service_reminder',
                        recipient: ['email' => $subscription->email, 'name' => $memberName, 'variables' => [
                            'member_name' => $memberName,
                            'service_name' => $occurrence->title,
                            'service_date' => $timing->displayStart($start, $memberTimezone),
                            'ministry_time' => $timing->displayStart($start, $occurrence->timezone),
                            'location_name' => $occurrence->location_name ?: 'See the service-times page for details',
                            'action_url' => route('public.service-times'),
                        ]],
                        subjectType: 'service_occurrence',
                        subjectId: $occurrence->id,
                        sourceType: 'service_reminder_delivery',
                        sourceId: $existing->id,
                        actionText: 'View service times',
                        safeContext: ['subscription_id' => $subscription->id],
                    );
                    $due++;
                    $result = $deliveries->process($notificationDeliveryId);
                    $sent += $result === 'sent' ? 1 : 0;
                    $failed += $result === 'failed' ? 1 : 0;
                }
                return $due < $limit;
            }, 'service_reminder_subscriptions.id', 'id');

        $this->line("Processed {$due} due reminder(s): {$sent} sent, {$failed} failed.");
        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }

    private function dueOccurrence(object $subscription, CarbonImmutable $now): ?object
    {
        $query = DB::table('service_occurrences')
            ->leftJoin('locations', 'locations.id', '=', 'service_occurrences.location_id')
            ->where('service_occurrences.rehearsal_mode', false)
            ->whereIn('service_occurrences.state', ['scheduled', 'ready'])
            ->where('service_occurrences.starts_at', '>', $now)
            ->where('service_occurrences.starts_at', '<=', $now->addMinutes((int) $subscription->lead_minutes));
        if ($subscription->service_occurrence_id) $query->where('service_occurrences.id', $subscription->service_occurrence_id);
        else $query->where('service_occurrences.service_schedule_id', $subscription->service_schedule_id);

        return $query->orderBy('service_occurrences.starts_at')->first([
            'service_occurrences.id', 'service_occurrences.title', 'service_occurrences.starts_at', 'service_occurrences.timezone', 'locations.name as location_name',
        ]);
    }

}
