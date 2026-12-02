<?php

namespace App\Console\Commands;

use App\Services\AssignmentNotificationService;
use App\Services\StaffNotificationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class EscalateOverdueFollowUpsCommand extends Command
{
    protected $signature = 'notifications:escalate-overdue-follow-ups';
    protected $description = 'Queue privacy-safe alerts for overdue follow-up work.';

    public function handle(AssignmentNotificationService $assignments, StaffNotificationService $staff): int
    {
        DB::table('follow_up_tasks')->whereIn('status', ['open', 'in_progress'])->whereNotNull('due_at')->where('due_at', '<', now())
            ->orderBy('id')->chunkById(100, function ($tasks) use ($assignments, $staff): void {
                foreach ($tasks as $task) {
                    $revision = substr((string) $task->due_at, 0, 10);
                    if ($task->assigned_to) {
                        $assignments->assigned($task->assigned_to, 'follow-up task', $task->id, 'escalated because it is overdue', route('staff.follow-up'), 'overdue:'.$revision);
                    } else {
                        $staff->permission('services.manage', 'follow_up.overdue', 'follow_up_task', $task->id, 'Overdue follow-up', 'unassigned overdue follow-up', route('staff.follow-up'), revision: 'overdue:'.$revision);
                    }
                }
            }, 'id');

        return self::SUCCESS;
    }
}
