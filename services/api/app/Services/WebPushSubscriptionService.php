<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class WebPushSubscriptionService
{
    public function configured(): bool
    {
        return filled(config('ministry.web_push.subject'))
            && filled(config('ministry.web_push.public_key'))
            && filled(config('ministry.web_push.private_key'));
    }

    public function store(User $user, array $subscription): string
    {
        $hash = hash('sha256', $subscription['endpoint']);
        $existing = DB::table('web_push_subscriptions')->where(['user_id' => $user->id, 'endpoint_hash' => $hash])->first();
        $id = $existing?->id ?: (string) Str::uuid();
        $values = [
            'subscription_encrypted' => Crypt::encryptString(json_encode($subscription, JSON_THROW_ON_ERROR)),
            'expires_at' => isset($subscription['expirationTime']) && is_numeric($subscription['expirationTime'])
                ? now()->setTimestamp((int) floor(((float) $subscription['expirationTime']) / 1000)) : null,
            'revoked_at' => null, 'updated_at' => now(),
        ];
        if ($existing) DB::table('web_push_subscriptions')->where('id', $id)->update($values);
        else DB::table('web_push_subscriptions')->insert($values + ['id' => $id, 'user_id' => $user->id, 'endpoint_hash' => $hash, 'created_at' => now()]);
        return $id;
    }

    public function revoke(User $user, string $endpoint): void
    {
        DB::table('web_push_subscriptions')->where('user_id', $user->id)->where('endpoint_hash', hash('sha256', $endpoint))
            ->update(['revoked_at' => now(), 'updated_at' => now()]);
    }
}
