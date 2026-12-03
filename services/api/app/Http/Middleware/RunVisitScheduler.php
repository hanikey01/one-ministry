<?php

namespace App\Http\Middleware;

use App\Models\MinistrySetting;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class RunVisitScheduler
{
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        if (! config('ministry.visit_scheduler_enabled') || ! in_array($request->method(), ['GET', 'HEAD'], true)) return;

        try {
            if (! Schema::hasTable('ministry_settings') || ! MinistrySetting::query()->exists()) return;
            $disk = Storage::disk('local');
            if ($disk->exists('ministry-health/scheduler.json')) {
                $host = json_decode($disk->get('ministry-health/scheduler.json'), true);
                $lastHostRun = is_array($host) ? strtotime((string) ($host['recorded_at'] ?? '')) : false;
                if ($lastHostRun !== false && $lastHostRun >= now()->subMinutes(12)->timestamp) return;
            }

            if (! Cache::add('ministry:visit-scheduler:next', true, 300)) return;
            $lock = Cache::lock('ministry:visit-scheduler:run', 240);
            if (! $lock->get()) return;
            try {
                $reminders = Artisan::call('services:send-reminders', ['--limit' => 20]);
                $outbox = Artisan::call('notifications:process', ['--limit' => 20]);
                $disk->put('ministry-health/visit-scheduler.json', json_encode([
                    'checked_at' => now('UTC')->toIso8601String(),
                    'reminder_exit_code' => $reminders,
                    'outbox_exit_code' => $outbox,
                ], JSON_THROW_ON_ERROR));
            } finally {
                $lock->release();
            }
        } catch (Throwable $error) {
            Log::warning('Visit-triggered notification processing failed.', ['failure_code' => class_basename($error)]);
        }
    }
}
