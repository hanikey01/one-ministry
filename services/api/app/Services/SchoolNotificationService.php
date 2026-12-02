<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class SchoolNotificationService
{
    public function __construct(private readonly NotificationDispatcher $notifications) {}

    public function enrollment(string $enrollmentId, string $state): void
    {
        $row = DB::table('school_enrollments')->join('school_courses', 'school_courses.id', '=', 'school_enrollments.course_id')
            ->join('people', 'people.id', '=', 'school_enrollments.person_id')->where('school_enrollments.id', $enrollmentId)
            ->first(['school_enrollments.id', 'school_courses.id as course_id', 'school_courses.title', 'people.first_name', 'people.last_name', 'people.email', 'people.user_id']);
        if (! $row?->email) return;
        $name = trim($row->first_name.' '.$row->last_name);
        $message = match ($state) {
            'active' => 'Your enrolment is active. You can now open the course and begin learning.',
            'completed' => 'Your course enrolment has been marked complete.',
            'declined' => 'Your enrolment request was not approved. Contact the ministry office if you need more information.',
            'withdrawn' => 'Your enrolment has been withdrawn.',
            default => 'Your enrolment request was received and is awaiting review.',
        };
        $this->notifications->email(
            eventType: 'school.enrollment.'.$state, idempotencyKey: 'school-enrollment:'.$enrollmentId.':'.$state,
            templateKey: 'school_update', recipient: $row->email,
            variables: ['learner_name' => $name, 'course_name' => $row->title, 'update_message' => $message, 'action_url' => route('member.school.show', $row->course_id)],
            recipientName: $name, recipientUserId: $row->user_id, subjectType: 'school_enrollment', subjectId: $enrollmentId,
            actionText: 'Open course', attemptNow: false,
        );
    }

    public function liveClass(string $classId, string $state): void
    {
        $class = DB::table('school_live_classes')->join('school_courses', 'school_courses.id', '=', 'school_live_classes.course_id')
            ->where('school_live_classes.id', $classId)->first(['school_live_classes.*', 'school_courses.title as course_title']);
        if (! $class) return;
        $when = CarbonImmutable::parse($class->starts_at, 'UTC')->setTimezone($class->timezone ?: 'UTC')->format('l, F j, Y \\a\\t g:i A T');
        $message = $state === 'cancelled' ? 'A scheduled live class has been cancelled.' : 'A live class is scheduled for '.$when.'.';
        DB::table('school_enrollments')->join('people', 'people.id', '=', 'school_enrollments.person_id')
            ->where('school_enrollments.course_id', $class->course_id)->whereIn('school_enrollments.status', ['active', 'completed'])->whereNotNull('people.email')
            ->get(['school_enrollments.id', 'people.first_name', 'people.last_name', 'people.email', 'people.user_id'])->each(function (object $learner) use ($class, $state, $message): void {
                $name = trim($learner->first_name.' '.$learner->last_name);
                $this->notifications->email(
                    eventType: 'school.live_class.'.$state, idempotencyKey: 'school-live-class:'.$class->id.':'.$state.':'.$learner->id,
                    templateKey: 'school_update', recipient: $learner->email,
                    variables: ['learner_name' => $name, 'course_name' => $class->course_title, 'update_message' => $message, 'action_url' => route('member.school.show', $class->course_id)],
                    recipientName: $name, recipientUserId: $learner->user_id, subjectType: 'school_live_class', subjectId: $class->id,
                    actionText: 'Open course', attemptNow: false,
                );
            });
    }
}
