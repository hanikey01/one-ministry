<?php

namespace App\Http\Controllers;

use App\Support\AddressCatalog;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class MemberController extends Controller
{
    public function profile(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->person($request)]);
    }

    public function updateProfile(Request $request): JsonResponse
    {
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:100'],
            'preferred_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['nullable', 'string', 'max:100'],
            'email' => ['nullable', 'email', 'max:254'],
            'phone' => ['nullable', 'string', 'max:40'],
            'address_line_1' => ['nullable', 'string', 'max:255'], 'address_line_2' => ['nullable', 'string', 'max:255'],
            'locality' => ['nullable', 'string', 'max:160'], 'region_name' => ['nullable', 'string', 'max:160'],
            'postal_code' => ['nullable', 'string', 'max:32'],
            'country_code' => ['nullable', 'string', Rule::in(array_keys(app(AddressCatalog::class)->countries()))],
            'consent_to_contact' => ['sometimes', 'boolean'],
            'birthday_collection_consent' => ['nullable', 'boolean'],
            'birthday_month' => ['nullable', 'integer', 'between:1,12', 'required_if:birthday_collection_consent,1'],
            'birthday_day' => ['nullable', 'integer', 'between:1,31', 'required_if:birthday_collection_consent,1'],
        ]);
        $person = $this->person($request);
        if (array_key_exists('birthday_collection_consent', $data)) {
            if ($data['birthday_collection_consent']) {
                if (! checkdate((int) $data['birthday_month'], (int) $data['birthday_day'], 2000)) {
                    throw ValidationException::withMessages(['birthday_day' => 'Choose a valid day for the selected month.']);
                }
                $data['birthday'] = CarbonImmutable::create(2000, (int) $data['birthday_month'], (int) $data['birthday_day'], 0, 0, 0, 'UTC')->toDateString();
            } else {
                $data['birthday'] = null;
            }
        }
        unset($data['birthday_collection_consent'], $data['birthday_month'], $data['birthday_day']);
        $hasAddress = collect(['address_line_1', 'address_line_2', 'locality', 'region_name', 'postal_code', 'country_code'])->contains(fn ($field) => filled($data[$field] ?? null));
        if ($hasAddress && (blank($data['address_line_1'] ?? null) || blank($data['locality'] ?? null) || blank($data['country_code'] ?? null))) {
            throw ValidationException::withMessages(['address_line_1' => 'Street address, city or locality, and country are required when saving an address.']);
        }
        if (array_key_exists('country_code', $data)) $data['country_name'] = app(AddressCatalog::class)->countryName($data['country_code']);
        DB::table('people')->where('id', $person->id)->update([...$data, 'updated_at' => now()]);

        return response()->json(['data' => $this->person($request)]);
    }

    public function preferences(Request $request): JsonResponse
    {
        $person = $this->person($request);

        return response()->json(['data' => DB::table('notification_preferences')->where('person_id', $person->id)->first()]);
    }

    public function updatePreferences(Request $request): JsonResponse
    {
        $person = $this->person($request);
        $data = $request->validate([
            'email_marketing' => ['sometimes', 'boolean'],
            'sms_marketing' => ['sometimes', 'boolean'],
            'quiet_hours_timezone' => ['nullable', 'timezone'],
            'quiet_hours_start' => ['nullable', 'date_format:H:i'],
            'quiet_hours_end' => ['nullable', 'date_format:H:i'],
        ]);
        DB::table('notification_preferences')->updateOrInsert(
            ['person_id' => $person->id],
            [...$data, 'id' => (string) Str::uuid(), 'created_at' => now(), 'updated_at' => now()]
        );

        return $this->preferences($request);
    }

    public function dashboard(Request $request): JsonResponse
    {
        $person = $this->person($request);
        return response()->json(['data' => [
            'departments' => DB::table('department_memberships')->join('departments', 'departments.id', '=', 'department_memberships.department_id')->where('person_id', $person->id)->where('department_memberships.status', 'active')->get(['departments.id', 'departments.name', 'department_memberships.role']),
            'events' => DB::table('event_registrations')->join('events', 'events.id', '=', 'event_registrations.event_id')->where('person_id', $person->id)->where('event_registrations.status', 'registered')->orderBy('events.starts_at')->get(['events.id', 'events.title', 'events.starts_at', 'events.location']),
            'tasks' => DB::table('follow_up_tasks')->where('person_id', $person->id)->where('status', '!=', 'completed')->get(['id', 'summary', 'status', 'due_at']),
        ] + (app(\App\Services\ModuleAvailability::class)->enabled('attendance') ? [
            'attendance' => DB::table('attendance_records')->join('service_occurrences', 'service_occurrences.id', '=', 'attendance_records.service_occurrence_id')->where('person_id', $person->id)->latest('attendance_records.observed_at')->limit(10)->get(['service_occurrences.title', 'attendance_records.status', 'attendance_records.observed_at']),
        ] : [])]);
    }

    public function donations(Request $request): JsonResponse
    {
        $person = $this->person($request);
        $items = DB::table('donations')
            ->join('giving_funds', 'giving_funds.id', '=', 'donations.fund_id')
            ->leftJoin('donation_receipts', 'donation_receipts.donation_id', '=', 'donations.id')
            ->where('donations.person_id', $person->id)
            ->whereIn('donations.status', ['confirmed', 'refunded', 'reversed'])
            ->latest('donations.confirmed_at')
            ->get([
                'donations.id', 'donations.amount_minor', 'donations.currency', 'donations.status',
                'donations.confirmed_at', 'giving_funds.name as fund_name',
                'donation_receipts.receipt_number', 'donation_receipts.sent_at as receipt_sent_at',
            ]);

        return response()->json(['data' => $items]);
    }

    public function requestNextStep(Request $request): JsonResponse
    {
        $data = $request->validate(['type' => ['required', Rule::exists('next_step_options', 'key')->where(fn ($query) => $query->where('active', true))], 'consent_to_contact' => ['accepted']]);
        $person = $this->person($request);
        abort_if(DB::table('follow_up_tasks')->where('person_id', $person->id)->where('kind', 'next_step')->where('request_key', $data['type'])->whereIn('status', ['open', 'in_progress'])->exists(), 409, 'You already have an active request for this next step.');
        $label = DB::table('next_step_options')->where('key', $data['type'])->value('label');
        DB::table('follow_up_tasks')->insert(['id' => (string) Str::uuid(), 'person_id' => $person->id, 'kind' => 'next_step', 'request_key' => $data['type'], 'status' => 'open', 'summary' => 'Next Step request: '.$label, 'due_at' => now()->addDays(3), 'created_at' => now(), 'updated_at' => now()]);

        return response()->json(['data' => ['type' => $data['type'], 'status' => 'received']], 201);
    }

    private function person(Request $request): object
    {
        $person = DB::table('people')->where('user_id', $request->user()->id)->first();
        if ($person) {
            return $person;
        }
        $id = (string) Str::uuid();
        $names = preg_split('/\s+/', trim($request->user()->name), 2);
        DB::table('people')->insert([
            'id' => $id, 'user_id' => $request->user()->id, 'first_name' => $names[0] ?: 'Member',
            'last_name' => $names[1] ?? null, 'email' => $request->user()->email, 'status' => 'member',
            'consent_to_contact' => false, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return DB::table('people')->where('id', $id)->first();
    }
}
