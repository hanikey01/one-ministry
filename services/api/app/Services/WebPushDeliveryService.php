<?php

namespace App\Services;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;

final class WebPushDeliveryService
{
    public function __construct(private readonly EmailTemplateService $templates) {}

    /** @param array<string, mixed> $variables */
    public function send(string $subscriptionId, string $templateKey, array $variables): void
    {
        $row = DB::table('web_push_subscriptions')->where('id', $subscriptionId)->whereNull('revoked_at')->first();
        if (! $row) throw new \RuntimeException('push_subscription_inactive');
        if ($row->expires_at && now()->gte($row->expires_at)) {
            DB::table('web_push_subscriptions')->where('id', $subscriptionId)->update(['revoked_at' => now(), 'updated_at' => now()]);
            throw new \RuntimeException('push_subscription_expired');
        }
        $subscriptionData = json_decode(Crypt::decryptString($row->subscription_encrypted), true, 512, JSON_THROW_ON_ERROR);
        $content = $this->templates->renderText($templateKey, $variables);
        $payload = json_encode([
            'title' => $content['title'], 'body' => mb_strimwidth($content['body'], 0, 400, '…'),
            'url' => $content['action_url'] ?: route('member.home'), 'tag' => 'ministry-'.$templateKey,
        ], JSON_THROW_ON_ERROR);
        $webPush = new WebPush(['VAPID' => [
            'subject' => config('ministry.web_push.subject'),
            'publicKey' => config('ministry.web_push.public_key'),
            'privateKey' => config('ministry.web_push.private_key'),
        ]], ['TTL' => 3600, 'urgency' => 'normal']);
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
