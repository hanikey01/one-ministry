<?php

namespace App\Services;

use GuzzleHttp\Client;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;

class WebPushDeliveryService
{
    public function __construct(private readonly EmailTemplateService $templates, private readonly WebPushCredentials $credentials) {}

    /** @param array<string, mixed> $variables */
    public function send(string $subscriptionId, string $templateKey, array $variables): void
    {
        $content = $this->templates->renderText($templateKey, $variables);
        $payload = json_encode([
            'title' => $content['title'], 'body' => mb_strimwidth($content['body'], 0, 400, '…'),
            'url' => $content['action_url'] ?: route('member.home'),
            'tag' => 'ministry-'.hash('sha256', $templateKey.json_encode($variables, JSON_THROW_ON_ERROR)),
        ], JSON_THROW_ON_ERROR);
        $this->deliver($subscriptionId, $payload);
    }

    public function sendTest(string $subscriptionId, string $testId): void
    {
        $this->deliver($subscriptionId, json_encode([
            'title' => 'Browser notification test',
            'body' => 'This test reached your browser from the ministry website.',
            'url' => route('member.profile'),
            'tag' => 'ministry-test-'.$testId,
            'test_id' => $testId,
        ], JSON_THROW_ON_ERROR));
    }

    private function deliver(string $subscriptionId, string $payload): void
    {
        $row = DB::table('web_push_subscriptions')->where('id', $subscriptionId)->whereNull('revoked_at')->first();
        if (! $row) throw new \RuntimeException('push_subscription_inactive');
        if ($row->expires_at && now()->gte($row->expires_at)) {
            DB::table('web_push_subscriptions')->where('id', $subscriptionId)->update(['revoked_at' => now(), 'updated_at' => now()]);
            throw new \RuntimeException('push_subscription_expired');
        }
        $subscriptionData = json_decode(Crypt::decryptString($row->subscription_encrypted), true, 512, JSON_THROW_ON_ERROR);
        $credentials = $this->credentials->get();
        if (! $credentials) throw new \RuntimeException('push_credentials_unavailable');
        $webPush = new WebPush(['VAPID' => [
            'subject' => $credentials['subject'],
            'publicKey' => $credentials['public_key'],
            'privateKey' => $credentials['private_key'],
        ]], ['TTL' => 3600, 'urgency' => 'normal'], client: new Client(['connect_timeout' => 3, 'timeout' => 8]));
        $report = $webPush->sendOneNotification(Subscription::create($subscriptionData), $payload);
        if (! $report->isSuccess()) {
            $status = $report->getResponse()?->getStatusCode();
            if (in_array($status, [404, 410], true)) {
                DB::table('web_push_subscriptions')->where('id', $subscriptionId)->update(['revoked_at' => now(), 'updated_at' => now()]);
            }
            throw new \RuntimeException('push_rejected'.($status ? '_'.$status : ''));
        }
        DB::table('web_push_subscriptions')->where('id', $subscriptionId)->update(['last_used_at' => now(), 'updated_at' => now()]);
    }
}
