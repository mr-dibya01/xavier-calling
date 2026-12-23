<?php

namespace App\Console\Commands;

use App\Services\FollowUpDispatcher;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class DispatchFollowUps extends Command
{
    protected $signature = 'xavier:follow-ups {--work : Check every 10 seconds}';

    protected $description = 'Dispatch scheduled desk callbacks and WhatsApp reminders only';

    public function handle(FollowUpDispatcher $dispatcher): int
    {
        do {
            try {
                $dispatcher->tick();
                \Illuminate\Support\Facades\Cache::put('xavier-follow-up-heartbeat', now()->timestamp, 180);
            } catch (\Throwable $e) {
                if (! $this->option('work')) throw $e;
                report($e);
                DB::disconnect();
            }
            if (! $this->option('work')) break;
            sleep(10);
        } while (true);
        return self::SUCCESS;
    }
}

