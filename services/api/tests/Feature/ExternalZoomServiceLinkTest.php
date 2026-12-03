<?php

namespace Tests\Feature;

use App\Actions\InstallMinistry;
use App\Models\ServiceOccurrence;
use App\Services\EmailDeliverySettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExternalZoomServiceLinkTest extends TestCase
{
    use RefreshDatabase;

    public function test_live_service_shows_separate_zoom_join_action_without_reminder(): void
    {
        $admin = $this->install();
        $service = ServiceOccurrence::create([
            'title' => 'Live worship', 'service_type' => 'broadcast', 'timezone' => 'UTC',
            'starts_at' => now()->subMinutes(5), 'state' => 'live', 'rehearsal_mode' => false,
        ]);
        $url = 'https://us02web.zoom.us/j/123456789';

        $this->put(route('staff.services.zoom-link.update', $service), ['external_zoom_join_url' => $url])
            ->assertRedirect(route('login'));
        $this->actingAs($admin)->put(route('staff.services.zoom-link.update', $service), ['external_zoom_join_url' => 'https://zoom.us.evil.test/j/123'])
            ->assertSessionHasErrors('external_zoom_join_url');
        $this->put(route('staff.services.zoom-link.update', $service), ['external_zoom_join_url' => $url])->assertRedirect();

        $this->get(route('public.programs'))->assertOk()
            ->assertSee('Program is live')->assertSee('Join live')
            ->assertSee('Join Zoom program')->assertSee($url)
            ->assertDontSee('Set reminder');
    }

    public function test_service_is_shown_live_during_its_scheduled_window_without_reminder(): void
    {
        $this->install();
        ServiceOccurrence::create([
            'title' => 'Starting worship', 'service_type' => 'broadcast', 'timezone' => 'UTC',
            'starts_at' => now()->subMinutes(5), 'state' => 'scheduled', 'rehearsal_mode' => false,
        ]);

        $this->get(route('public.programs'))->assertOk()
            ->assertSee('Starting worship')->assertSee('Program is live')
            ->assertDontSee('Set reminder');

        $this->travel(2)->hours()->travel(1)->minutes();
        $this->get(route('public.programs'))->assertOk()->assertDontSee('Starting worship');
    }

    public function test_upcoming_program_has_no_public_reminder_picker(): void
    {
        $admin = $this->install();
        app(EmailDeliverySettingsService::class)->update([
            'provider' => 'custom_smtp', 'enabled' => true,
            'from_address' => 'hello@hope.example.test', 'from_name' => 'Hope',
            'host' => 'smtp.example.test', 'port' => 587, 'encryption' => 'tls',
            'username' => 'smtp-user', 'password' => 'smtp-password',
        ], $admin, '127.0.0.1');
        ServiceOccurrence::create([
            'title' => 'Upcoming worship', 'service_type' => 'broadcast', 'timezone' => 'UTC',
            'starts_at' => now()->addDay(), 'state' => 'scheduled', 'rehearsal_mode' => false,
        ]);

        $this->get(route('public.programs'))->assertOk()
            ->assertSee('Upcoming worship')
            ->assertDontSee('Sign in to set a reminder');
        $this->actingAs($admin)->get(route('public.programs'))->assertOk()
            ->assertDontSee('Set reminder')
            ->assertDontSee('Enable reminder');
    }

    private function install(): \App\Models\User
    {
        return app(InstallMinistry::class)->execute([
            'name' => 'Hope', 'domain' => 'hope.example.test', 'timezone' => 'UTC', 'location' => 'Main',
            'admin_name' => 'Ada', 'admin_email' => 'ada@example.test', 'password' => 'long-private-password',
        ]);
    }
}
