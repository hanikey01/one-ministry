<?php

namespace App\Http\Controllers;

use App\Services\WebPushSubscriptionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class WebPushSubscriptionController extends Controller
{
    public function status(Request $request, WebPushSubscriptionService $subscriptions): JsonResponse
    {
        return response()->json(['data' => [
            'configured' => $subscriptions->configured(),
            'public_key' => $subscriptions->configured() ? config('ministry.web_push.public_key') : null,
            'active_subscriptions' => DB::table('web_push_subscriptions')->where('user_id', $request->user()->id)->whereNull('revoked_at')->count(),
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
}
