<?php

namespace Tests\Feature;

use App\Actions\InstallMinistry;
use App\Models\User;
use App\Services\EmailDeliverySettingsService;
use App\Services\EmailTemplateService;
use App\Services\NotificationRecipientResolver;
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
        [$personId, $occurrenceId, $subscriptionId] = $this->reminderFixture('2026-11-01 06:00:00 UTC', 'America/New_York');

        $this->artisan('services:send-reminders --limit=100')->assertSuccessful();
        $this->artisan('services:send-reminders --limit=100')->assertSuccessful();

        $this->assertDatabaseCount('notification_events', 1);
        $this->assertDatabaseCount('notification_deliveries', 1);
        $this->assertDatabaseHas('notification_deliveries', ['status' => 'sent', 'attempts' => 1, 'source_type' => 'service_reminder_delivery']);
        $this->assertDatabaseHas('service_reminder_deliveries', ['subscription_id' => $subscriptionId, 'service_occurrence_id' => $occurrenceId, 'status' => 'sent']);
        $this->assertDatabaseHas('service_reminder_subscriptions', ['id' => $subscriptionId, 'person_id' => $personId, 'active' => false]);
        $this->actingAs($admin)->get('/staff/email?history=1')->assertOk()->assertSee('Notification deliveries')->assertSee('Service Reminder Due');
    }

    public function test_inactive_template_is_failed_visible_and_retryable(): void
    {
        Mail::fake();
        CarbonImmutable::setTestNow('2026-12-06 14:00:00 UTC');
        $admin = $this->installWithEmail();
        [, , $subscriptionId] = $this->reminderFixture('2026-12-06 14:30:00 UTC', 'UTC');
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
        $this->reminderFixture('2026-12-13 10:30:00 UTC', 'UTC', 'ffffffff-ffff-4fff-8fff-ffffffffffff');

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
