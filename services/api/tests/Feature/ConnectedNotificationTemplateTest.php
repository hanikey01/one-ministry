<?php

namespace Tests\Feature;

use App\Actions\InstallMinistry;
use App\Services\DonationConfirmationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class ConnectedNotificationTemplateTest extends TestCase
{
    use RefreshDatabase;

    public function test_confirmed_event_registration_queues_the_event_template(): void
    {
        app(InstallMinistry::class)->execute(['name'=>'Hope Community','domain'=>'hope.example.org','timezone'=>'America/New_York','location'=>'Main','admin_name'=>'Ada Admin','admin_email'=>'ada@example.org','password'=>'long-private-password']);
        $eventId = (string) Str::uuid();
        DB::table('events')->insert(['id'=>$eventId,'title'=>'Community Night','slug'=>'community-night','status'=>'published','starts_at'=>'2026-12-12 23:00:00','location'=>'Main Hall','registration_open'=>true,'waitlist_enabled'=>true,'created_at'=>now(),'updated_at'=>now()]);

        $this->post('/events/'.$eventId.'/register', ['name'=>'Grace Member','email'=>'grace@example.org'])
            ->assertRedirect()->assertSessionHas('status', 'Your registration is confirmed.');

        $this->assertDatabaseHas('notification_events', ['event_type'=>'event.registration.confirmed']);
        $this->assertDatabaseHas('notification_deliveries', ['template_key'=>'event_confirmation','recipient_address'=>'grace@example.org']);
    }

    public function test_verified_gift_issues_and_queues_one_receipt(): void
    {
        $fundId = (string) Str::uuid();
        $donationId = (string) Str::uuid();
        DB::table('giving_funds')->insert(['id'=>$fundId,'name'=>'General Fund','active'=>true,'created_at'=>now(),'updated_at'=>now()]);
        DB::table('donations')->insert(['id'=>$donationId,'fund_id'=>$fundId,'amount_minor'=>12500,'currency'=>'USD','provider'=>'stripe','status'=>'pending','receipt_email'=>'giver@example.org','donor_name'=>'Grace Giver','receipt_status'=>'not_issued','created_at'=>now(),'updated_at'=>now()]);

        $result = app(DonationConfirmationService::class)->apply('stripe', ['event_id'=>'evt-confirmed-1','type'=>'payment.confirmed','donation_id'=>$donationId,'provider_reference'=>'pay-1','amount_minor'=>12500,'currency'=>'USD','status'=>'confirmed']);

        $this->assertSame('confirmed', $result);
        $this->assertDatabaseCount('donation_receipts', 1);
        $this->assertDatabaseHas('notification_events', ['event_type'=>'giving.receipt.issued']);
        $this->assertDatabaseHas('notification_deliveries', ['template_key'=>'giving_receipt','recipient_address'=>'giver@example.org']);
        app(DonationConfirmationService::class)->apply('stripe', ['event_id'=>'evt-confirmed-1','type'=>'payment.confirmed','donation_id'=>$donationId,'provider_reference'=>'pay-1','amount_minor'=>12500,'currency'=>'USD','status'=>'confirmed']);
        $this->assertDatabaseCount('donation_receipts', 1);
        $this->assertDatabaseCount('notification_deliveries', 1);
    }

    public function test_event_cancellation_queues_one_update_for_each_active_registrant(): void
    {
        $admin = app(InstallMinistry::class)->execute(['name'=>'Hope Community','domain'=>'hope.example.org','timezone'=>'UTC','location'=>'Main','admin_name'=>'Ada Admin','admin_email'=>'ada@example.org','password'=>'long-private-password']);
        $eventId = (string) Str::uuid();
        $registrationId = (string) Str::uuid();
        DB::table('events')->insert(['id'=>$eventId,'title'=>'Community Night','slug'=>'community-night','status'=>'published','starts_at'=>'2026-12-12 23:00:00','location'=>'Main Hall','registration_open'=>true,'waitlist_enabled'=>true,'created_at'=>now(),'updated_at'=>now()]);
        DB::table('event_registrations')->insert(['id'=>$registrationId,'event_id'=>$eventId,'name'=>'Grace Member','email'=>'grace@example.org','status'=>'registered','created_at'=>now(),'updated_at'=>now()]);

        $this->actingAs($admin)->postJson('/api/v1/staff/events/'.$eventId.'/cancel', ['reason'=>'Unsafe weather'])->assertOk();

        $this->assertDatabaseHas('notification_events', ['event_type'=>'event.lifecycle.updated','subject_id'=>$registrationId]);
        $this->assertDatabaseHas('notification_deliveries', ['template_key'=>'event_update','recipient_address'=>'grace@example.org']);
    }
}
