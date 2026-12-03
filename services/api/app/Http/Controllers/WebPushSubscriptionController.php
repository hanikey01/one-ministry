<?php

namespace App\Http\Controllers;

use App\Services\WebPushSubscriptionService;
use App\Services\WebPushDeliveryService;
use App\Services\WebPushCredentials;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

final class WebPushSubscriptionController extends Controller
{
    public function status(Request $request, WebPushCredentials $credentials): JsonResponse
    {
        $available = Schema::hasTable('web_push_subscriptions');
        $keys = $available ? $credentials->get() : null;
        return response()->json(['data' => [
            'configured' => $keys !== null,
            'public_key' => $keys['public_key'] ?? null,
            'active_subscriptions' => $available ? DB::table('web_push_subscriptions')->where('user_id', $request->user()->id)->whereNull('revoked_at')->count() : 0,
            'unavailable_reason' => $keys !== null ? null : (! class_exists(\Minishlink\WebPush\VAPID::class)
                ? 'The Web Push library is missing from this installation.'
                : (! $available || ! Schema::hasTable('web_push_credentials')
                    ? 'The browser notification database setup is incomplete.'
                    : 'Browser notification credentials are unavailable.')),
        ]]);
    }

    public function store(Request $request, WebPushSubscriptionService $subscriptions): JsonResponse
    {
        abort_unless($subscriptions->configured(), 503, 'Browser notifications are not configured for this installation.');
        $data = $request->validate([
            'endpoint' => ['required', 'url:https', 'max:2048'],
            'expirationTime' => ['nullable', 'numeric', 'min:0'],
            'keys' => ['required', 'array'],
            'keys.p256dh' => ['required', 'string', 'max:255'],
            'keys.auth' => ['required', 'string', 'max:255'],
            'contentEncoding' => ['nullable', 'in:aes128gcm,aesgcm'],
        ]);
        $id = $subscriptions->store($request->user(), $data);

        return response()->json(['data' => ['id' => $id, 'status' => 'subscribed']], 201);
    }

    public function destroy(Request $request, WebPushSubscriptionService $subscriptions): JsonResponse
    {
        $data = $request->validate(['endpoint' => ['required', 'url:https', 'max:2048']]);
        $subscriptions->revoke($request->user(), $data['endpoint']);

        return response()->json(['data' => ['status' => 'unsubscribed']]);
    }

    public function test(Request $request, WebPushDeliveryService $delivery): JsonResponse
    {
        $data = $request->validate(['endpoint' => ['required', 'url:https', 'max:2048']]);
        try {
            $subscriptionId = DB::table('web_push_subscriptions')
                ->where('user_id', $request->user()->id)
                ->where('endpoint_hash', hash('sha256', $data['endpoint']))
                ->whereNull('revoked_at')
                ->value('id');
        } catch (Throwable $error) {
            Log::warning('Browser notification subscription lookup failed.', ['user_id' => $request->user()->id, 'failure_code' => class_basename($error)]);
            return response()->json(['message' => 'The browser notification subscription could not be checked.', 'code' => 'push_subscription_lookup_failed'], 503);
        }
        if (! $subscriptionId) {
            return response()->json(['message' => 'This browser is no longer registered for notifications. Turn notifications off and on, then try again.', 'code' => 'push_subscription_not_registered'], 404);
        }

        $testId = (string) Str::uuid();
        try {
            $delivery->sendTest($subscriptionId, $testId);
        } catch (Throwable $error) {
            $code = str_starts_with($error->getMessage(), 'push_') ? Str::limit($error->getMessage(), 120, '') : Str::snake(class_basename($error));
            Log::warning('Browser notification test failed.', ['user_id' => $request->user()->id, 'failure_code' => $code]);
            return response()->json(['message' => 'The push service did not accept the test notification.', 'code' => $code], 502);
        }

        return response()->json(['data' => ['status' => 'accepted', 'test_id' => $testId]]);
    }
}
