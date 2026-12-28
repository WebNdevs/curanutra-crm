<?php

namespace App\Console\Commands;

use App\Services\OutboxDispatcherService;
use Illuminate\Console\Command;

class DispatchOutboxCommand extends Command
{
    protected $signature = 'crm:dispatch-outbox {--limit=100} {--batches=5}';
    protected $description = 'Dispatch pending/retry CRM outbox events to n8n with HMAC verification';

    public function handle(OutboxDispatcherService $dispatcher): int
    {
        $limit = max(1, min(200, (int) $this->option('limit')));
        $maxBatches = max(1, min(20, (int) $this->option('batches')));

        $totalDispatched = 0;
        $totalFailed = 0;
        $skippedReason = null;

        for ($i = 0; $i < $maxBatches; $i++) {
            $res = $dispatcher->dispatchPending($limit);
            $totalDispatched += (int) ($res['dispatched'] ?? 0);
            $totalFailed += (int) ($res['failed'] ?? 0);
            if (!empty($res['skipped_reason'])) {
                $skippedReason = $res['skipped_reason'];
                break;
            }
            if (($res['dispatched'] ?? 0) + ($res['failed'] ?? 0) < $limit) {
                break;
            }
        }

        $summary = ['dispatched' => $totalDispatched, 'failed' => $totalFailed];
        if ($skippedReason !== null) {
            $summary['skipped_reason'] = $skippedReason;
        }
        $this->info('Outbox dispatch summary: ' . json_encode($summary));
        return self::SUCCESS;
    }
}
