<?php

namespace Tests\Feature;

use App\Actions\InstallMinistry;
use App\Models\User;
use App\Services\EmailDeliverySettingsService;
use App\Services\EmailTemplateService;
use App\Services\NotificationRecipientResolver;
use App\Services\WebPushDeliveryService;
use App\Services\WebPushSubscriptionService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class NotificationDeliveryTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_service_reminder_has_durable_event_and_delivery_history(): void
    {
        Mail::fake();
        CarbonImmutable::setTestNow('2026-11-01 05:30:00 UTC');
        $admin = $this->installWithEmail();
        [$personId, $occurrenceId, $subscriptionId] = $this->reminderFixture('2026-11-01 06:30:00 UTC', 'America/New_York');

        $this->artisan('services:send-reminders --limit=100')->assertSuccessful();
        $this->artisan('services:send-reminders --limit=100')->assertSuccessful();

        $this->assertDatabaseCount('notification_events', 1);
        $this->assertDatabaseCount('notification_deliveries', 1);
        $this->assertDatabaseHas('notification_deliveries', ['status' => 'sent', 'attempts' => 1, 'source_type' => 'service_reminder_delivery']);
        $this->assertDatabaseHas('service_reminder_deliveries', ['subscription_id' => $subscriptionId, 'service_occurrence_id' => $occurrenceId, 'status' => 'sent']);
        $this->assertDatabaseHas('service_reminder_subscriptions', ['id' => $subscriptionId, 'person_id' => $personId, 'active' => false]);
        $this->actingAs($admin)->get('/staff/email?history=1')->assertOk()->assertSee('Notification deliveries')->assertSee('Service Reminder Due');
    }

    public function test_member_gets_both_automatic_reminders_and_can_disable_a_program(): void
    {
        Mail::fake();
        CarbonImmutable::setTestNow('2026-12-06 14:00:00 UTC');
        $this->installWithEmail();
        [$personId, $occurrenceId, $manualId] = $this->reminderFixture('2026-12-07 14:00:00 UTC', 'UTC');
        DB::table('service_reminder_subscriptions')->where('id', $manualId)->delete();
        $member = User::factory()->create();
        DB::table('people')->where('id', $personId)->update(['user_id' => $member->id]);

        $this->artisan('services:send-reminders --limit=100')->assertSuccessful();
        $this->assertDatabaseHas('service_reminder_subscriptions', ['person_id' => $personId, 'service_occurrence_id' => $occurrenceId, 'source' => 'auto', 'lead_minutes' => 1440]);
        $this->assertDatabaseHas('service_reminder_deliveries', ['service_occurrence_id' => $occurrenceId, 'status' => 'sent']);
        $this->actingAs($member)->post(route('member.program-reminders.mute', $occurrenceId))->assertRedirect(route('member.profile'));
        CarbonImmutable::setTestNow('2026-12-07 13:00:00 UTC');
        $this->artisan('services:send-reminders --limit=100')->assertSuccessful();
        $this->assertDatabaseMissing('service_reminder_subscriptions', ['person_id' => $personId, 'service_occurrence_id' => $occurrenceId, 'source' => 'auto', 'lead_minutes' => 60]);

        $this->actingAs($member)->delete(route('member.program-reminders.unmute', $occurrenceId))->assertRedirect(route('member.profile'));
        $this->actingAs($member)->post(route('member.program-reminders.timing'), ['lead_minutes' => 60, 'enabled' => 0])->assertRedirect(route('member.profile'));
        $this->artisan('services:send-reminders --limit=100')->assertSuccessful();
        $this->assertDatabaseMissing('service_reminder_subscriptions', ['person_id' => $personId, 'service_occurrence_id' => $occurrenceId, 'source' => 'auto', 'lead_minutes' => 60]);
        $this->actingAs($member)->post(route('member.program-reminders.timing'), ['lead_minutes' => 60, 'enabled' => 1])->assertRedirect(route('member.profile'));
        $this->artisan('services:send-reminders --limit=100')->assertSuccessful();
        $this->assertDatabaseHas('service_reminder_subscriptions', ['person_id' => $personId, 'service_occurrence_id' => $occurrenceId, 'source' => 'auto', 'lead_minutes' => 60]);
        $this->assertDatabaseCount('service_reminder_deliveries', 2);
        Mail::assertSentCount(2);
    }

    public function test_global_program_preference_suppresses_queued_retry(): void
    {
        Mail::fake();
        CarbonImmutable::setTestNow('2026-12-06 14:00:00 UTC');
        $this->installWithEmail();
        [$personId] = $this->reminderFixture('2026-12-06 15:00:00 UTC', 'UTC');
        $member = User::factory()->create();
        DB::table('people')->where('id', $personId)->update(['user_id' => $member->id]);
        app(EmailTemplateService::class)->templates();
        DB::table('email_templates')->where('key', 'service_reminder')->update(['enabled' => false]);
        $this->artisan('services:send-reminders --limit=100')->assertFailed();
        $this->actingAs($member)->post(route('member.program-reminders.preferences'), ['enabled' => 0])->assertRedirect(route('member.profile'));
        DB::table('email_templates')->where('key', 'service_reminder')->update(['enabled' => true]);
        DB::table('notification_deliveries')->update(['available_at' => now()]);
        $this->artisan('notifications:process --limit=50')->assertSuccessful();
        $this->assertDatabaseHas('notification_deliveries', ['status' => 'expired', 'failure_code' => 'reminder_disabled']);
        Mail::assertNothingSent();
    }

    public function test_service_reminder_sends_browser_push_in_the_same_scan_once(): void
    {
        Mail::fake();
        CarbonImmutable::setTestNow('2026-12-06 14:00:00 UTC');
        $this->installWithEmail();
        [$personId] = $this->reminderFixture('2026-12-06 15:00:00 UTC', 'UTC');
        $member = User::factory()->create();
        DB::table('people')->where('id', $personId)->update(['user_id' => $member->id]);
        $pushId = app(WebPushSubscriptionService::class)->store($member, [
            'endpoint' => 'https://push.example.test/private',
            'keys' => ['p256dh' => 'client-key', 'auth' => 'client-secret'],
        ]);
        $this->mock(WebPushDeliveryService::class)->shouldReceive('send')->once()->with($pushId, 'service_reminder', \Mockery::type('array'));

        $this->artisan('services:send-reminders --limit=100')->assertSuccessful();
        $this->artisan('services:send-reminders --limit=100')->assertSuccessful();

        $this->assertDatabaseHas('notification_deliveries', ['channel' => 'email', 'status' => 'sent']);
        $this->assertDatabaseHas('notification_deliveries', ['channel' => 'web_push', 'recipient_address' => $pushId, 'status' => 'sent']);
        $this->assertDatabaseCount('notification_events', 1);
        $this->assertDatabaseCount('notification_deliveries', 2);
    }

    public function test_five_minute_scan_sends_early_but_never_after_the_requested_lead_time(): void
    {
        Mail::fake();
        CarbonImmutable::setTestNow('2026-12-06 14:00:00 UTC');
        $this->installWithEmail();
        [, $earlyOccurrence] = $this->reminderFixture('2026-12-06 15:05:00 UTC', 'UTC');
        [, $laterOccurrence] = $this->reminderFixture('2026-12-06 15:07:00 UTC', 'UTC');
        [, $lateOccurrence] = $this->reminderFixture('2026-12-06 14:59:00 UTC', 'UTC');

        $this->artisan('services:send-reminders --limit=100')->assertSuccessful();
        $this->assertDatabaseHas('service_reminder_deliveries', [
            'service_occurrence_id' => $earlyOccurrence, 'status' => 'sent',
        ]);
        $this->assertDatabaseMissing('service_reminder_deliveries', ['service_occurrence_id' => $laterOccurrence]);
        $this->assertDatabaseMissing('service_reminder_deliveries', ['service_occurrence_id' => $lateOccurrence]);

        CarbonImmutable::setTestNow('2026-12-06 14:02:00 UTC');
        $this->artisan('services:send-reminders --limit=100')->assertSuccessful();
        $this->assertDatabaseHas('service_reminder_deliveries', [
            'service_occurrence_id' => $laterOccurrence, 'status' => 'sent',
        ]);
        $this->assertDatabaseCount('service_reminder_deliveries', 2);
    }

    public function test_failed_reminder_expires_instead_of_retrying_after_its_lead_time(): void
    {
        Mail::fake();
        CarbonImmutable::setTestNow('2026-12-06 14:00:00 UTC');
        $this->installWithEmail();
        [, , $subscriptionId] = $this->reminderFixture('2026-12-06 15:05:00 UTC', 'UTC');
        app(EmailTemplateService::class)->templates();
        DB::table('email_templates')->where('key', 'service_reminder')->update(['enabled' => false]);

        $this->artisan('services:send-reminders --limit=100')->assertFailed();
        CarbonImmutable::setTestNow('2026-12-06 14:06:00 UTC');
        DB::table('email_templates')->where('key', 'service_reminder')->update(['enabled' => true]);
        $this->artisan('notifications:process --limit=50')->assertSuccessful();

        $this->assertDatabaseHas('notification_deliveries', ['status' => 'expired', 'failure_code' => 'reminder_window_elapsed']);
        $this->assertDatabaseHas('service_reminder_deliveries', ['subscription_id' => $subscriptionId, 'status' => 'expired']);
        $this->assertDatabaseHas('service_reminder_subscriptions', ['id' => $subscriptionId, 'active' => false]);
        Mail::assertNothingSent();
    }

    public function test_inactive_template_is_failed_visible_and_retryable(): void
    {
        Mail::fake();
        CarbonImmutable::setTestNow('2026-12-06 14:00:00 UTC');
        $admin = $this->installWithEmail();
        [, , $subscriptionId] = $this->reminderFixture('2026-12-06 15:00:00 UTC', 'UTC');
        app(EmailTemplateService::class)->templates();
        DB::table('email_templates')->where('key', 'service_reminder')->update(['enabled' => false]);

        $this->artisan('services:send-reminders --limit=100')->assertFailed();
        $deliveryId = DB::table('notification_deliveries')->value('id');
        $this->assertDatabaseHas('notification_deliveries', ['id' => $deliveryId, 'status' => 'failed', 'failure_code' => 'template_inactive']);
        $this->assertDatabaseHas('service_reminder_subscriptions', ['id' => $subscriptionId, 'active' => true]);

        DB::table('email_templates')->where('key', 'service_reminder')->update(['enabled' => true]);
        $this->actingAs($admin)->post('/staff/email/deliveries/'.$deliveryId.'/retry')->assertRedirect(route('staff.email', ['history' => 1]));
        $this->artisan('notifications:process --limit=50')->assertSuccessful();
        $this->assertDatabaseHas('notification_deliveries', ['id' => $deliveryId, 'status' => 'sent', 'attempts' => 1, 'failure_code' => null]);
        $this->assertDatabaseHas('service_reminder_subscriptions', ['id' => $subscriptionId, 'active' => false]);
    }

    public function test_due_reminder_is_not_starved_by_older_non_due_subscriptions(): void
    {
        Mail::fake();
        CarbonImmutable::setTestNow('2026-12-13 10:00:00 UTC');
        $this->installWithEmail();
        for ($i = 1; $i <= 101; $i++) {
            $this->reminderFixture('2026-12-15 10:00:00 UTC', 'UTC', sprintf('00000000-0000-4000-8000-%012d', $i));
        }
        $this->reminderFixture('2026-12-13 11:00:00 UTC', 'UTC', 'ffffffff-ffff-4fff-8fff-ffffffffffff');

        $this->artisan('services:send-reminders --limit=1')->assertSuccessful();

        $this->assertDatabaseCount('notification_deliveries', 1);
        $this->assertDatabaseHas('notification_deliveries', ['status' => 'sent']);
    }

    public function test_permission_recipient_resolution_deduplicates_multiple_roles(): void
    {
        $admin = $this->installWithEmail();
        DB::table('user_role_assignments')->insert([
            'id' => (string) Str::uuid(), 'user_id' => $admin->id, 'role_key' => 'content_media_editor',
            'scope_type' => 'installation', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $recipients = app(NotificationRecipientResolver::class)->forPermission('content.publish');

        $this->assertCount(1, $recipients->where('id', $admin->id));
    }

    private function installWithEmail(): User
    {
        $admin = app(InstallMinistry::class)->execute([
            'name' => 'Hope Community', 'domain' => 'hope.example.org', 'timezone' => 'UTC', 'location' => 'Main',
            'admin_name' => 'Ada Admin', 'admin_email' => 'ada@example.org', 'password' => 'long-private-password',
        ]);
        app(EmailDeliverySettingsService::class)->update([
            'provider' => 'custom_smtp', 'enabled' => true, 'from_address' => 'hello@hope.example.org', 'from_name' => 'Hope',
            'host' => 'smtp.example.org', 'port' => 587, 'encryption' => 'tls', 'username' => 'smtp-user', 'password' => 'smtp-password',
        ], $admin, '127.0.0.1');
        return $admin;
    }

    /** @return array{string,string,string} */
    private function reminderFixture(string $startsAt, string $timezone, ?string $subscriptionId = null): array
    {
        $personId = (string) Str::uuid();
        DB::table('people')->insert([
            'id' => $personId, 'first_name' => 'Grace', 'last_name' => 'Member', 'email' => $personId.'@example.org',
            'status' => 'member', 'consent_to_contact' => false, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $occurrenceId = (string) Str::uuid();
        DB::table('service_occurrences')->insert([
            'id' => $occurrenceId, 'title' => 'Sunday Gathering', 'timezone' => $timezone,
            'starts_at' => $startsAt, 'state' => 'scheduled', 'rehearsal_mode' => false,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $subscriptionId ??= (string) Str::uuid();
        DB::table('service_reminder_subscriptions')->insert([
            'id' => $subscriptionId, 'person_id' => $personId, 'service_occurrence_id' => $occurrenceId,
            'channel' => 'email', 'lead_minutes' => 60, 'timezone' => $timezone, 'active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        return [$personId, $occurrenceId, $subscriptionId];
    }
}
