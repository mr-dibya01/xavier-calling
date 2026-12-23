<?php

namespace App\Console\Commands;

use App\Services\Flow;
use Illuminate\Console\Command;

class XavierMorning extends Command
{
    protected $signature = 'xavier:morning';

    protected $description = 'Build the 9:00 IST night-call report';

    public function handle(): int
    {
        $report = Flow::morning();
        $this->info('Night calls: '.($report['nightCalls'] ?? 0));

        return self::SUCCESS;
    }
}
