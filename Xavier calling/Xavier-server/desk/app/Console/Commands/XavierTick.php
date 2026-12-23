<?php

namespace App\Console\Commands;

use App\Services\Flow;
use Illuminate\Console\Command;

class XavierTick extends Command
{
    protected $signature = 'xavier:tick';

    protected $description = 'Send due WhatsApp messages and visit reminders';

    public function handle(): int
    {
        Flow::tick();
        $this->info('Xavier tick finished.');

        return self::SUCCESS;
    }
}
