<?php

namespace App\Console\Commands;

use App\Services\NotificationDeliveryService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class ProcessNotificationDeliveriesCommand extends Command
{
    protected $signature = 'notifications:process {--limit=50 : Maximum due deliveries to attempt}';
    protected $description = 'Process retryable notification deliveries from the durable outbox';

    public function handle(NotificationDeliveryService $deliveries): int
    {
        $limit = max(1, min(500, (int) $this->option('limit')));
        $ids = DB::table('notification_deliveries')
            ->where(fn ($query) => $query->whereIn('status', ['pending', 'failed'])->orWhere(fn ($query) => $query->where('status', 'sending')->where('last_attempt_at', '<=', now()->subMinutes(15))))
            ->whereColumn('attempts', '<', 'max_attempts')
            ->where('available_at', '<=', now())
            ->orderBy('available_at')->orderBy('created_at')->limit($limit)->pluck('id');
        $sent = 0;
        $failed = 0;
        foreach ($ids as $id) {
            $result = $deliveries->process($id);
            $sent += $result === 'sent' ? 1 : 0;
            $failed += $result === 'failed' ? 1 : 0;
        }
        $this->line("Processed {$ids->count()} notification(s): {$sent} sent, {$failed} failed.");
        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
