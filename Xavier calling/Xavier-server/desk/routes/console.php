<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('xavier:tick')->everyMinute();
Schedule::command('xavier:morning')->dailyAt('09:00')->timezone('Asia/Kolkata');

// Three 30-second scheduler ticks per poll. Keep provider delays off the desk scheduler.
Schedule::command('movoice:poll --scheduled')->everyThirtySeconds()
    ->when(fn () => \App\Services\Movoice::ready())->runInBackground();
Schedule::command('xavier:follow-ups')->everyMinute()->withoutOverlapping(5);
