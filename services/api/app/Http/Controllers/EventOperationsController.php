<?php

namespace App\Http\Controllers;

use App\Services\ConnectionRequestService;
use App\Services\EventNotificationService;
use App\Services\NotificationDispatcher;
use App\Models\MinistrySetting;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class EventOperationsController extends Controller
{
    public function webRegister(Request $r, string $event, ConnectionRequestService $connections, NotificationDispatcher $notifications): RedirectResponse
    {
        $record = DB::table('events')->where('id', $event)->where('status', 'published')->first();
        abort_unless($record && ! $record->cancelled_at && $record->registration_open, 404);
        if ($record->registration_deadline && now()->greaterThan($record->registration_deadline)) return back()->withErrors(['registration'=>'Registration for this event has closed.']);
        $data = $r->validate(['name'=>['required','string','max:160'],'email'=>['nullable','email','max:254']]);
        $data['email'] = filled($data['email'] ?? null) ? mb_strtolower(trim($data['email'])) : null;
        $person = $r->user() ? $connections->person($r) : $connections->existingPersonForEmail($data['email']);
        $data['email'] ??= $person?->email;
        if ($person && DB::table('event_registrations')->where(['event_id'=>$event,'person_id'=>$person->id])->whereIn('status',['registered','waitlisted','checked_in'])->exists()) return back()->with('status','You are already registered for this event.');
        if ($data['email'] && DB::table('event_registrations')->where(['event_id'=>$event,'email'=>$data['email']])->whereIn('status',['registered','waitlisted','checked_in'])->exists()) return back()->withInput()->withErrors(['email'=>'This email is already registered for the event.']);
        $registered = DB::table('event_registrations')->where('event_id',$event)->whereIn('status',['registered','checked_in'])->count();
        $status = $record->capacity !== null && $registered >= $record->capacity ? 'waitlisted' : 'registered';
        if ($status === 'waitlisted' && ! $record->waitlist_enabled) return back()->withErrors(['registration'=>'This event is full.']);
        $registrationId = (string) Str::uuid();
        DB::table('event_registrations')->insert(['id'=>$registrationId,'event_id'=>$event,'person_id'=>$person?->id,'name'=>$data['name'],'email'=>$data['email'],'status'=>$status,'created_at'=>now(),'updated_at'=>now()]);
        if ($status === 'registered') $this->confirmRegistration($notifications, $record, $registrationId, $data['name'], $data['email'], $r->user()?->id);
        return back()->with('status', $status === 'waitlisted' ? 'You joined the waitlist.' : 'Your registration is confirmed.');
    }

    public function memberCancel(Request $r, string $event, NotificationDispatcher $notifications): RedirectResponse
    {
        $person = DB::table('people')->where('user_id',$r->user()->id)->first();
        abort_unless($person, 404);
        $registration = DB::table('event_registrations')->where(['event_id'=>$event,'person_id'=>$person->id])->whereIn('status',['registered','waitlisted'])->first();
        abort_unless($registration, 404);
        $this->cancelRegistration($event, $registration->id, $notifications);
        return back()->with('status','Event registration cancelled.');
    }
    public function show(string $event): JsonResponse
    {
        $record = DB::table('events')->where('id', $event)->first();
        abort_unless($record, 404);

        return response()->json(['data' => ['event' => $record, 'registrations' => DB::table('event_registrations')->where('event_id', $event)->orderByRaw("case when status='registered' then 0 when status='waitlisted' then 1 else 2 end")->oldest()->get()]]);
    }

    public function register(Request $r, string $event, ConnectionRequestService $connections, NotificationDispatcher $notifications): JsonResponse
    {
        $d = $r->validate(['name' => ['required', 'string', 'max:160'], 'email' => ['nullable', 'email', 'max:254']]);
        $d['email'] = filled($d['email'] ?? null) ? mb_strtolower(trim($d['email'])) : null;

        $result = DB::transaction(function () use ($r, $event, $d, $connections) {
            $record = DB::table('events')->where('id', $event)->lockForUpdate()->first();
            abort_unless($record && $record->registration_open && ! $record->cancelled_at, 404);
            $registered = DB::table('event_registrations')->where('event_id', $event)->where('status', 'registered')->count();
            $status = $record->capacity !== null && $registered >= $record->capacity ? 'waitlisted' : 'registered';
            abort_if($status === 'waitlisted' && ! $record->waitlist_enabled, 409, 'This event is full.');
            $id = (string) Str::uuid();
            $person = $r->user() ? $connections->person($r) : $connections->existingPersonForEmail($d['email']);
            $d['email'] ??= $person?->email;
            DB::table('event_registrations')->insert([...$d, 'id' => $id, 'event_id' => $event, 'person_id' => $person?->id, 'status' => $status, 'created_at' => now(), 'updated_at' => now()]);

            return ['id' => $id, 'status' => $status, 'event' => $record, 'user_id' => $r->user()?->id, 'name' => $d['name'], 'email' => $d['email']];
        });
        if ($result['status'] === 'registered') $this->confirmRegistration($notifications, $result['event'], $result['id'], $result['name'], $result['email'], $result['user_id']);
        return response()->json(['data' => ['id' => $result['id'], 'status' => $result['status']]], 201);
    }

    public function registrations(string $event): JsonResponse
    {
        return response()->json(['data' => DB::table('event_registrations')->where('event_id', $event)->orderByRaw("case when status='registered' then 0 else 1 end")->oldest()->get()]);
    }

    public function checkIn(Request $r, string $event, string $registration): JsonResponse
    {
        $q = DB::table('event_registrations')->where(['id' => $registration, 'event_id' => $event, 'status' => 'registered']);
        abort_unless($q->exists(), 404);
        $q->update(['status' => 'checked_in', 'checked_in_at' => now(), 'checked_in_by' => $r->user()->id, 'updated_at' => now()]);

        return response()->json(['data' => $q->first()]);
    }

    public function cancel(Request $r, string $event, EventNotificationService $notifications): JsonResponse
    {
        $d = $r->validate(['reason' => ['required', 'string', 'max:2000']]);
        $q = DB::table('events')->where('id', $event);
        abort_unless($q->exists(), 404);
        $q->update(['registration_open' => false, 'cancelled_at' => now(), 'cancellation_reason' => $d['reason'], 'updated_at' => now()]);
        $notifications->changed($q->first(), 'This event has been cancelled. Contact the ministry office if you need assistance.', 'cancelled');

        return response()->json(['data' => $q->first()]);
    }

    public function cancelRegistration(string $event, string $registration, NotificationDispatcher $notifications): JsonResponse
    {
        $result = DB::transaction(function () use ($event, $registration) {
            $query = DB::table('event_registrations')->where(['id' => $registration, 'event_id' => $event])->whereIn('status', ['registered', 'waitlisted']);
            $record = $query->lockForUpdate()->first();
            abort_unless($record, 404);
            $wasRegistered = $record->status === 'registered';
            $query->update(['status' => 'cancelled', 'cancelled_at' => now(), 'updated_at' => now()]);
            $promoted = null;
            if ($wasRegistered) {
                $next = DB::table('event_registrations')->where(['event_id' => $event, 'status' => 'waitlisted'])->oldest()->lockForUpdate()->first();
                if ($next) {
                    DB::table('event_registrations')->where('id', $next->id)->update(['status' => 'registered', 'updated_at' => now()]);
                    $promoted = $next->id;
                }
            }

            return ['cancelled_registration_id' => $registration, 'promoted_registration_id' => $promoted];
        });
        if ($result['promoted_registration_id']) {
            $promoted = DB::table('event_registrations')->where('id', $result['promoted_registration_id'])->first();
            $eventRecord = DB::table('events')->where('id', $event)->first();
            if ($promoted && $eventRecord) $this->confirmRegistration($notifications, $eventRecord, $promoted->id, $promoted->name, $promoted->email, null);
        }
        return response()->json(['data' => $result]);
    }

    private function confirmRegistration(NotificationDispatcher $notifications, object $event, string $registrationId, string $name, ?string $email, ?string $userId): void
    {
        if (! $email) return;
        $timezone = MinistrySetting::query()->value('timezone') ?: 'UTC';
        $eventDate = CarbonImmutable::parse($event->starts_at, 'UTC')->setTimezone($timezone)->format('l, F j, Y \\a\\t g:i A').' · '.str_replace('_', ' ', $timezone);
        $notifications->email(
            eventType: 'event.registration.confirmed', idempotencyKey: 'event-confirmation:'.$registrationId,
            templateKey: 'event_confirmation', recipient: $email,
            variables: ['member_name' => $name, 'event_name' => $event->title, 'event_date' => $eventDate, 'location_name' => $event->location ?: 'Details are available on the event page', 'action_url' => route('public.events.show', $event->slug)],
            recipientName: $name, recipientUserId: $userId,
            subjectType: 'event_registration', subjectId: $registrationId, actionText: 'View event',
        );
    }
}
