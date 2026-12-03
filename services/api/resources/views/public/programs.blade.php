<x-layouts.public title="Programs" :settings="$settings" :features="$features">
    <header class="public-heading programs-heading">
        <p>GATHER WITH US</p>
        <h1>Programs</h1>
        <span>Find the next opportunity to worship, connect, and take part in the life of this ministry.</span>
    </header>
    @if(session('status'))<div class="workspace-notice workspace-notice-success" role="status">{{ session('status') }}</div>@endif
    @if($errors->any())<div class="workspace-notice workspace-notice-error" role="alert">{{ $errors->first() }}</div>@endif
    <section class="programs-list" aria-labelledby="upcoming-services-title">
        <div class="programs-section-heading">
            <div><p>PROGRAMS</p><h2 id="upcoming-services-title">Live now and coming up</h2></div>
            <a href="{{ route('public.locations') }}">View locations</a>
        </div>
        @forelse($services as $service)
            @php($startsAt = \Illuminate\Support\Carbon::parse($service->starts_at)->timezone($service->timezone ?: $settings->timezone))
            @php($instant = \Illuminate\Support\Carbon::parse($service->starts_at)->utc()->toIso8601String())
            @if(config('ministry.public_service_reminders_enabled'))
                @php($serviceReminders = $reminders->filter(fn ($reminder) => $reminder->service_occurrence_id === $service->id || ($service->service_schedule_id && $reminder->service_schedule_id === $service->service_schedule_id)))
            @endif
            <article class="program-time-card">
                <div class="program-time-date" data-viewer-date data-instant="{{ $instant }}"><strong data-viewer-month>{{ $startsAt->format('M') }}</strong><span data-viewer-day>{{ $startsAt->format('d') }}</span></div>
                <div class="program-time-details">
                    <x-ui.viewer-time :instant="$service->starts_at" :source-timezone="$service->timezone ?: $settings->timezone"/>
                    <h3>{{ $service->title }}</h3>
                    <span>{{ $service->location_name ?: 'Location details will be shared by the ministry.' }}</span>
                    @if($service->location_address)<small>{{ $service->location_address }}</small>@endif
                </div>
                <div class="program-time-meta">
                    @if($service->state === 'live' || \Illuminate\Support\Carbon::parse($service->starts_at)->isPast())<strong class="table-status" role="status">Program is live</strong>@endif
                    <span>{{ str($service->service_type ?: 'program')->replace('_', ' ')->headline() }}</span>
                    @if($service->state === 'live' && in_array($service->service_type, ['broadcast', 'hybrid'], true) && in_array('digital_church', $features, true))
                        <a class="button" href="{{ route('public.worship', $service->id) }}">Join live</a>
                    @endif
                    @if(($service->state === 'live' || \Illuminate\Support\Carbon::parse($service->starts_at)->isPast()) && $service->external_zoom_join_url)
                        <a class="button button-secondary" href="{{ $service->external_zoom_join_url }}" target="_blank" rel="noopener noreferrer">Join Zoom program</a>
                    @endif
                    @if(config('ministry.public_service_reminders_enabled') && in_array($service->state, ['scheduled', 'ready'], true) && \Illuminate\Support\Carbon::parse($service->starts_at)->isFuture() && ($remindersAvailable || $serviceReminders->isNotEmpty()))
                        @auth
                            @if($serviceReminders->isNotEmpty())
                                @foreach($serviceReminders as $reminder)
                                    <form method="POST" action="{{ route('member.service-reminders.destroy', $reminder->id) }}" class="service-reminder-active">@csrf @method('DELETE')<span>{{ $reminder->service_schedule_id ? 'Every program' : 'One time' }} · {{ $reminder->lead_minutes === 60 ? '1 hour before' : '1 day before' }}</span><button type="submit">Cancel</button></form>
                                @endforeach
                            @elseif($remindersAvailable)
                                <details class="service-reminder-picker" data-dismiss-on-outside data-viewport-popover><summary>Set reminder</summary><form method="POST" action="{{ route('member.service-reminders.store') }}">@csrf<input type="hidden" name="service_occurrence_id" value="{{ $service->id }}"><input type="hidden" name="timezone" data-viewer-timezone-input><label>Remind me<select name="scope"><option value="occurrence">For this program</option>@if($service->service_schedule_id)<option value="schedule">For every program in this schedule</option>@endif</select></label><label>Send it<select name="lead_minutes"><option value="1440">1 day before</option><option value="60">1 hour before</option></select></label><button class="button" type="submit">Enable reminder</button></form></details>
                            @endif
                        @else
                            <a class="service-reminder-sign-in" href="{{ route('login') }}">Sign in to set a reminder</a>
                        @endauth
                    @endif
                </div>
            </article>
        @empty
            <div class="public-empty"><strong>No upcoming programs are published yet.</strong><span>Please check back soon or visit a ministry location for more information.</span></div>
        @endforelse
    </section>
</x-layouts.public>
