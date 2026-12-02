<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\NotificationDispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class WebPushSubscriptionTest extends TestCase
{
    use RefreshDatabase;

    public function test_member_can_subscribe_and_the_capability_endpoint_is_encrypted(): void
    {
        config()->set('ministry.web_push', ['subject' => 'mailto:admin@example.test', 'public_key' => 'public-key', 'private_key' => 'private-key']);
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
}
