<?php

namespace App\Services;

use App\Models\MinistrySetting;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class EventNotificationService
{
    public function __construct(private readonly NotificationDispatcher $notifications) {}

    public function changed(object $event, string $message, string $revision): void
    {
        $timezone = MinistrySetting::query()->value('timezone') ?: 'UTC';
        $date = CarbonImmutable::parse($event->starts_at, 'UTC')->setTimezone($timezone)->format('l, F j, Y \\a\\t g:i A').' · '.str_replace('_', ' ', $timezone);
        DB::table('event_registrations')->where('event_id', $event->id)->whereIn('status', ['registered', 'waitlisted', 'checked_in'])
            ->whereNotNull('email')->orderBy('id')->get()->each(function (object $registration) use ($event, $message, $revision, $date): void {
                $this->notifications->email(
                    eventType: 'event.lifecycle.updated', idempotencyKey: 'event-update:'.$event->id.':'.$revision.':'.$registration->id,
                    templateKey: 'event_update', recipient: $registration->email,
                    variables: ['member_name' => $registration->name, 'event_name' => $event->title, 'update_message' => $message, 'event_date' => $date, 'location_name' => $event->location ?: 'See the event page for details', 'action_url' => route('public.events.show', $event->slug)],
                    recipientName: $registration->name, subjectType: 'event_registration', subjectId: $registration->id,
                    sourceType: 'event', sourceId: $event->id, actionText: 'View event', attemptNow: false,
                );
            });
    }
}
