<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

final class AutomaticProgramReminderService
{
    public const ANTICIPATION_MINUTES = 30;
    public const LEAD_MINUTES = [1440, 60];

    public function seedDue(CarbonImmutable $now): int
    {
        if (! Schema::hasTable('program_reminder_mutes') || ! Schema::hasColumn('notification_preferences', 'program_reminders_enabled')
            || ! Schema::hasColumn('notification_preferences', 'program_reminders_day_enabled')
            || ! Schema::hasColumn('notification_preferences', 'program_reminders_hour_enabled')
            || ! Schema::hasColumn('service_reminder_subscriptions', 'source')
            || ! app(EmailDeliverySettingsService::class)->active()) return 0;

        $created = 0;
        foreach (self::LEAD_MINUTES as $lead) {
            $occurrences = DB::table('service_occurrences')
                ->where('rehearsal_mode', false)
                ->whereIn('state', ['scheduled', 'ready'])
                ->whereBetween('starts_at', [$now->addMinutes($lead), $now->addMinutes($lead + self::ANTICIPATION_MINUTES)])
                ->get(['id', 'service_schedule_id']);

            foreach ($occurrences as $occurrence) {
                $members = DB::table('people')
                    ->leftJoin('notification_preferences', 'notification_preferences.person_id', '=', 'people.id')
                    ->where('people.status', 'member')
                    ->whereNotNull('people.user_id')
                    ->whereNotNull('people.email')
                    ->where(fn ($query) => $query->whereNull('notification_preferences.person_id')->orWhere(fn ($prefs) => $prefs
                        ->where('notification_preferences.program_reminders_enabled', true)
                        ->where('notification_preferences.'.($lead === 1440 ? 'program_reminders_day_enabled' : 'program_reminders_hour_enabled'), true)))
                    ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('program_reminder_mutes')
                        ->whereColumn('program_reminder_mutes.person_id', 'people.id')
                        ->where('program_reminder_mutes.service_occurrence_id', $occurrence->id));
                if ($occurrence->service_schedule_id) {
                    $members->whereNotExists(fn ($query) => $query->selectRaw('1')->from('service_reminder_subscriptions')
                        ->whereColumn('service_reminder_subscriptions.person_id', 'people.id')
                        ->where('service_reminder_subscriptions.service_schedule_id', $occurrence->service_schedule_id)
                        ->where('service_reminder_subscriptions.channel', 'email')
                        ->where('service_reminder_subscriptions.lead_minutes', $lead)
                        ->where('service_reminder_subscriptions.active', true));
                }
                $members->select('people.id')->chunkById(200, function ($chunk) use ($occurrence, $lead, &$created): void {
                    foreach ($chunk as $member) {
                        $keys = ['person_id' => $member->id, 'service_occurrence_id' => $occurrence->id, 'channel' => 'email', 'lead_minutes' => $lead];
                        $existing = DB::table('service_reminder_subscriptions')->where($keys)->first(['id', 'source', 'active']);
                        if ($existing) {
                            if ($existing->source === 'auto' && ! $existing->active
                                && ! DB::table('service_reminder_deliveries')->where('subscription_id', $existing->id)->exists()) {
                                DB::table('service_reminder_subscriptions')->where('id', $existing->id)->update(['active' => true, 'cancelled_at' => null, 'updated_at' => now()]);
                            }
                            continue;
                        }
                        $created += DB::table('service_reminder_subscriptions')->insertOrIgnore([
                            ...$keys, 'id' => (string) Str::uuid(), 'source' => 'auto',
                            'active' => true, 'created_at' => now(), 'updated_at' => now(),
                        ]);
                    }
                }, 'people.id', 'id');
            }
        }

        return $created;
    }
}
