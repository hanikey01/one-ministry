<?php

namespace App\Http\Controllers;

use App\Models\MinistrySetting;
use App\Services\EmailDeliverySettingsService;
use App\Services\EmailCampaignService;
use App\Services\EmailTemplateService;
use App\Services\NotificationDeliveryService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

final class EmailWorkspaceController extends Controller
{
    public function index(Request $request, EmailDeliverySettingsService $delivery, EmailTemplateService $templates, EmailCampaignService $campaigns): View
    {
        $notificationDeliveries = Schema::hasTable('notification_deliveries') && Schema::hasTable('notification_events')
            ? DB::table('notification_deliveries')->join('notification_events', 'notification_events.id', '=', 'notification_deliveries.event_id')->orderByDesc('notification_deliveries.created_at')->paginate(25, ['notification_deliveries.*', 'notification_events.event_type', 'notification_events.purpose'], 'delivery_page')
            : new \Illuminate\Pagination\LengthAwarePaginator([], 0, 25, 1, ['path' => $request->url()]);
        $failedNotificationCount = Schema::hasTable('notification_deliveries') ? DB::table('notification_deliveries')->where('status', 'failed')->count() : 0;
        $schedulerHeartbeat = $this->healthRecord('ministry-health/scheduler.json');
        $visitScheduler = $this->healthRecord('ministry-health/visit-scheduler.json');
        $reminderScan = $this->healthRecord('ministry-health/program-reminders.json');
        $schedulerFresh = isset($schedulerHeartbeat['recorded_at']) && strtotime($schedulerHeartbeat['recorded_at']) >= now()->subMinutes(12)->timestamp;
        $reminderScanFresh = isset($reminderScan['checked_at']) && strtotime($reminderScan['checked_at']) >= now()->subMinutes(12)->timestamp;
        $activeReminderCount = Schema::hasTable('service_reminder_subscriptions') ? DB::table('service_reminder_subscriptions')->where('active', true)->count() : 0;
        return view('staff.email', ['settings' => MinistrySetting::findOrFail(MinistrySetting::SINGLETON_ID), 'user' => $request->user(), 'emailDelivery' => $delivery->setting(), 'emailDeliveryActive' => $delivery->active(), 'emailProviders' => EmailDeliverySettingsService::providers(), 'templates' => $templates->templates(), 'campaigns' => \Illuminate\Support\Facades\DB::table('email_campaigns')->orderByDesc('created_at')->paginate(12, ['*'], 'campaign_page'), 'eligibleCampaignRecipients' => $campaigns->eligibleRecipientCount(), 'notificationDeliveries' => $notificationDeliveries, 'failedNotificationCount' => $failedNotificationCount, 'schedulerHeartbeat' => $schedulerHeartbeat, 'schedulerFresh' => $schedulerFresh, 'visitScheduler' => $visitScheduler, 'reminderScan' => $reminderScan, 'reminderScanFresh' => $reminderScanFresh, 'activeReminderCount' => $activeReminderCount]);
    }

    private function healthRecord(string $path): ?array
    {
        try {
            if (! Storage::disk('local')->exists($path)) return null;
            $record = json_decode(Storage::disk('local')->get($path), true, 512, JSON_THROW_ON_ERROR);
            if (! is_array($record)) return null;
            foreach (['recorded_at', 'checked_at'] as $key) {
                if (isset($record[$key]) && (! is_string($record[$key]) || strtotime($record[$key]) === false)) unset($record[$key]);
            }
            return $record;
        } catch (Throwable) {
            return null;
        }
    }

    public function updateDelivery(Request $request, EmailDeliverySettingsService $delivery): RedirectResponse
    {
        $data = $request->validate(['provider' => ['required', Rule::in(array_keys(EmailDeliverySettingsService::providers()))], 'enabled' => ['nullable', 'boolean'], 'from_address' => ['required', 'email', 'max:254'], 'from_name' => ['required', 'string', 'max:160'], 'host' => ['nullable', 'string', 'max:253'], 'port' => ['nullable', 'integer', 'between:1,65535'], 'encryption' => ['nullable', Rule::in(['tls', 'ssl', ''])], 'username' => ['nullable', 'string', 'max:254'], 'password' => ['nullable', 'string', 'max:1024']]);
        $data['enabled'] = $request->boolean('enabled');
        $delivery->update($data, $request->user(), $request->ip());
        return to_route('staff.email')->with('status', 'Email delivery settings saved. Send a test before relying on this connection.');
    }

    public function testDelivery(Request $request, EmailDeliverySettingsService $delivery): RedirectResponse
    {
        $data = $request->validate(['test_email' => ['required', 'email', 'max:254']]);
        try {
            $delivery->test($data['test_email'], $request->user(), $request->ip());
        } catch (ValidationException $error) {
            return to_route('staff.email')->withErrors($error->errors())->withInput($data);
        } catch (Throwable $error) {
            Log::warning('Email connection test could not be completed.', ['failure_code' => class_basename($error)]);
            return to_route('staff.email')->withErrors(['test_email' => 'The test email could not be sent. Check the provider settings and try again.'])->withInput($data);
        }
        return to_route('staff.email')->with('status', 'Test message accepted by the configured mail transport for '.$data['test_email'].'. Check the inbox and spam folder; transport acceptance does not confirm delivery.');
    }

    public function updateTemplate(Request $request, string $template, EmailTemplateService $templates): RedirectResponse
    {
        $data = $request->validate(['subject' => ['required', 'string', 'max:255'], 'body_template' => ['required', 'string', 'max:12000'], 'enabled' => ['nullable', 'boolean']]);
        $data['enabled'] = $request->boolean('enabled');
        $templates->update($template, $data, $request->user(), $request->ip());
        return to_route('staff.email', ['template' => $template])->with('status', 'Email template saved.');
    }

    public function resetTemplate(Request $request, string $template, EmailTemplateService $templates): RedirectResponse
    {
        $templates->reset($template, $request->user(), $request->ip());
        return to_route('staff.email', ['template' => $template])->with('status', 'Template restored to the platform default.');
    }

    public function testTemplate(Request $request, string $template, EmailTemplateService $templates): RedirectResponse
    {
        $data = $request->validate(['test_email' => ['required', 'email', 'max:254']]);
        try {
            $templates->sendTest($template, $data['test_email']);
        } catch (ValidationException $error) {
            return to_route('staff.email', ['template' => $template])->withErrors($error->errors())->withInput($data);
        } catch (Throwable $error) {
            Log::warning('Email template test could not be completed.', ['template' => $template, 'failure_code' => class_basename($error)]);
            return to_route('staff.email', ['template' => $template])->withErrors(['test_email' => 'The template test could not be sent. Check the email connection and try again.'])->withInput($data);
        }
        return to_route('staff.email', ['template' => $template])->with('status', 'Template test sent to '.$data['test_email'].'.');
    }

    public function preview(string $template, EmailTemplateService $templates): \Illuminate\Http\Response
    {
        return response($templates->preview($template))->header('Content-Type', 'text/html')->header('Content-Security-Policy', "default-src 'none'; img-src https: data:; style-src 'unsafe-inline'; frame-ancestors 'self';");
    }

    public function retryNotification(Request $request, string $delivery, NotificationDeliveryService $notifications): RedirectResponse
    {
        abort_unless($notifications->retry($delivery), 404);
        return to_route('staff.email', ['history' => 1])->with('status', 'Notification queued for another delivery attempt.');
    }

    public function createCampaign(Request $request, EmailCampaignService $campaigns): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:160'], 'subject' => ['required', 'string', 'max:255'], 'body' => ['required', 'string', 'max:12000']]);
        $campaigns->create($data, $request->user(), $request->ip());
        return to_route('staff.email', ['campaigns' => 1])->with('status', 'Email campaign saved as a draft. Review its recipient estimate, then choose when to send it.');
    }

    public function scheduleCampaign(Request $request, string $campaign, EmailCampaignService $campaigns): RedirectResponse
    {
        $data = $request->validate(['scheduled_at' => ['required', 'date']]);
        $settings = MinistrySetting::findOrFail(MinistrySetting::SINGLETON_ID);
        $scheduledAt = CarbonImmutable::parse($data['scheduled_at'], $settings->timezone)->utc();
        if ($scheduledAt->lt(now()->subMinute())) return back()->withErrors(['scheduled_at' => 'Choose a time now or in the future.']);
        $campaigns->schedule($campaign, $scheduledAt, $request->user(), $request->ip());
        return to_route('staff.email', ['campaigns' => 1])->with('status', 'Campaign scheduled. It will send only to people who still allow ministry email when their delivery is processed.');
    }

    public function cancelCampaign(Request $request, string $campaign, EmailCampaignService $campaigns): RedirectResponse
    {
        $campaigns->cancel($campaign, $request->user(), $request->ip());
        return to_route('staff.email', ['campaigns' => 1])->with('status', 'Scheduled campaign cancelled.');
    }
}
