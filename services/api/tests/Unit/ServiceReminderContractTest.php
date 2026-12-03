<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class ServiceReminderContractTest extends TestCase
{
    public function test_member_reminders_have_durable_subscription_outbox_and_delivery_records(): void
    {
        $migration = file_get_contents(dirname(__DIR__, 2).'/database/migrations/2026_11_27_000088_create_service_reminder_subscriptions.php');

        $this->assertStringContainsString("Schema::create('service_reminder_subscriptions'", $migration);
        $this->assertStringContainsString("Schema::create('service_reminder_deliveries'", $migration);
        $this->assertStringContainsString("\$table->unique(['subscription_id', 'service_occurrence_id']", $migration);
        $this->assertStringContainsString("\$table->foreignUuid('person_id')->constrained('people')", $migration);
        $outbox = file_get_contents(dirname(__DIR__, 2).'/database/migrations/2026_12_02_000102_create_notification_outbox.php');
        $this->assertStringContainsString("Schema::create('notification_events'", $outbox);
        $this->assertStringContainsString("Schema::create('notification_deliveries'", $outbox);
    }

    public function test_reminder_actions_are_member_owned_and_email_delivery_gated(): void
    {
        $controller = file_get_contents(dirname(__DIR__, 2).'/app/Http/Controllers/MemberServiceReminderController.php');
        $routes = file_get_contents(dirname(__DIR__, 2).'/routes/web.php');

        $this->assertStringContainsString('if (! $delivery->active())', $controller);
        $this->assertStringContainsString("where('person_id', \$personId)", $controller);
        $this->assertStringContainsString("Route::middleware('auth')->post('/member/service-reminders'", $routes);
        $this->assertStringContainsString("Route::middleware('auth')->delete('/member/service-reminders/{subscription}'", $routes);
    }

    public function test_delivery_is_scheduled_idempotently_and_uses_iana_timezones(): void
    {
        $command = file_get_contents(dirname(__DIR__, 2).'/app/Console/Commands/SendServiceRemindersCommand.php');
        $schedule = file_get_contents(dirname(__DIR__, 2).'/routes/console.php');

        $this->assertStringContainsString("\$idempotencyKey = 'service-reminder:'", $command);
        $this->assertStringContainsString('NotificationDeliveryService', $command);
        $this->assertStringContainsString('$timing->displayStart($start, $memberTimezone)', $command);
        $this->assertStringContainsString("Schedule::command('services:send-reminders --limit=100')->everyFiveMinutes()", $schedule);
        $this->assertStringContainsString("Schedule::command('notifications:process --limit=50')->everyFiveMinutes()", $schedule);
    }

    public function test_automatic_reminders_have_profile_controls_and_public_picker_is_hidden(): void
    {
        $view = file_get_contents(dirname(__DIR__, 2).'/resources/views/public/programs.blade.php');
        $controller = file_get_contents(dirname(__DIR__, 2).'/app/Http/Controllers/PublicWorkspaceController.php');
        $config = file_get_contents(dirname(__DIR__, 2).'/config/ministry.php');

        $this->assertStringContainsString("'public_service_reminders_enabled' => false", $config);
        $this->assertStringContainsString("config('ministry.public_service_reminders_enabled') && in_array", $view);
        $this->assertStringContainsString("if (config('ministry.public_service_reminders_enabled'))", $controller);
        $migration = file_get_contents(dirname(__DIR__, 2).'/database/migrations/2026_12_03_000106_add_automatic_program_reminders.php');
        $this->assertStringContainsString("'program_reminders_enabled')->default(true)", $migration);
        $this->assertStringContainsString("Schema::create('program_reminder_mutes'", $migration);
        $profile = file_get_contents(dirname(__DIR__, 2).'/resources/views/member/profile.blade.php');
        $this->assertStringContainsString('member.program-reminders.preferences', $profile);
        $this->assertStringContainsString('member.program-reminders.mute', $profile);
        $home = file_get_contents(dirname(__DIR__, 2).'/resources/views/member/home.blade.php');
        $this->assertStringContainsString('data-welcome-push', $home);
    }
}
