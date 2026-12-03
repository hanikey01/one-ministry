<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\MinistrySetting;
use App\Services\NotificationDispatcher;
use App\Services\WebPushDeliveryService;
use App\Services\WebPushSubscriptionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class WebPushSubscriptionTest extends TestCase
{
    use RefreshDatabase;

    public function test_member_can_subscribe_and_the_capability_endpoint_is_encrypted(): void
    {
        MinistrySetting::create(['id' => MinistrySetting::SINGLETON_ID, 'name' => 'Hope', 'public_domain' => 'hope.example.test', 'timezone' => 'UTC']);
        $member = User::factory()->create();
        $endpoint = 'https://push.example.test/subscriptions/private-capability';

        $this->actingAs($member)->postJson('/member/web-push', [
            'endpoint' => $endpoint, 'expirationTime' => null,
            'keys' => ['p256dh' => 'public-client-key', 'auth' => 'authentication-secret'], 'contentEncoding' => 'aes128gcm',
        ])->assertCreated()->assertJsonPath('data.status', 'subscribed');

        $row = DB::table('web_push_subscriptions')->where('user_id', $member->id)->first();
        $this->assertNotNull($row);
        $this->assertSame(hash('sha256', $endpoint), $row->endpoint_hash);
        $this->assertStringNotContainsString($endpoint, $row->subscription_encrypted);

        app(NotificationDispatcher::class)->email(
            eventType: 'test.push.queued', idempotencyKey: 'test-push-queued', templateKey: 'member_welcome',
            recipient: $member->email, variables: ['member_name' => $member->name, 'ministry_name' => 'Hope'],
            recipientName: $member->name, recipientUserId: $member->id, subjectType: 'user', subjectId: $member->id,
            attemptNow: false,
        );
        $this->assertDatabaseHas('notification_deliveries', ['channel' => 'email', 'recipient_address' => $member->email]);
        $this->assertDatabaseHas('notification_deliveries', ['channel' => 'web_push', 'recipient_address' => $row->id]);

        $this->actingAs($member)->deleteJson('/member/web-push', ['endpoint' => $endpoint])->assertOk();
        $this->assertNotNull(DB::table('web_push_subscriptions')->where('id', $row->id)->value('revoked_at'));
    }

    public function test_browser_push_sample_is_scoped_to_the_current_users_device(): void
    {
        MinistrySetting::create(['id' => MinistrySetting::SINGLETON_ID, 'name' => 'Hope', 'public_domain' => 'hope.example.test', 'timezone' => 'UTC']);
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $endpoint = 'https://push.example.test/subscriptions/owned-device';
        $subscriptionId = app(WebPushSubscriptionService::class)->store($owner, [
            'endpoint' => $endpoint,
            'keys' => ['p256dh' => 'public-client-key', 'auth' => 'authentication-secret'],
        ]);

        $this->postJson('/member/web-push/test', ['endpoint' => $endpoint])->assertUnauthorized();
        $this->actingAs($other)->postJson('/member/web-push/test', ['endpoint' => $endpoint])
            ->assertNotFound()->assertJsonPath('code', 'push_subscription_not_registered');
        $this->actingAs($owner)->postJson('/member/web-push/test', ['endpoint' => 'http://invalid.test/subscription'])->assertUnprocessable();

        $this->mock(WebPushDeliveryService::class, function ($mock) use ($subscriptionId): void {
            $mock->shouldReceive('sendTest')->once()
                ->withArgs(fn ($id, $testId) => $id === $subscriptionId && \Illuminate\Support\Str::isUuid($testId));
        });
        $this->postJson('/member/web-push/test', ['endpoint' => $endpoint])
            ->assertOk()->assertJsonPath('data.status', 'accepted');

        $this->mock(WebPushDeliveryService::class, function ($mock) use ($subscriptionId): void {
            $mock->shouldReceive('sendTest')->once()->withArgs(fn ($id) => $id === $subscriptionId)
                ->andThrow(new \RuntimeException('push_rejected_503'));
        });
        $this->postJson('/member/web-push/test', ['endpoint' => $endpoint])
            ->assertStatus(502)->assertJsonPath('code', 'push_rejected_503');
    }
}
