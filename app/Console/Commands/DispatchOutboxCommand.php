<?php

namespace App\Console\Commands;

use App\Services\OutboxDispatcherService;
use Illuminate\Console\Command;

class DispatchOutboxCommand extends Command
{
    protected $signature = 'crm:dispatch-outbox {--limit=25}';
    protected $description = 'Dispatch pending/retry CRM outbox events to n8n with HMAC verification';

    public function handle(OutboxDispatcherService $dispatcher): int
    {
        $res = $dispatcher->dispatchPending((int) $this->option('limit'));
        $this->info('Outbox dispatch summary: ' . json_encode($res));
        return self::SUCCESS;
    }
}
