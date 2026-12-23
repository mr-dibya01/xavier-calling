<?php

namespace App\Console\Commands;

use App\Models\Lead;
use App\Support\Desk;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class LeadsEnglishNames extends Command
{
    protected $signature = 'leads:english-names';

    protected $description = 'Rewrite Odia and Hindi student names as English letters';

    public function handle(): int
    {
        $updated = 0;
        Lead::query()->orderBy('id')->each(function (Lead $lead) use (&$updated) {
            $raw = (string) $lead->getRawOriginal('name');
            $english = Desk::englishName($raw);
            if ($english === '' || $english === $raw) {
                return;
            }
            DB::table('Lead')->where('id', $lead->id)->update([
                'name' => $english,
                'updatedAt' => now(),
            ]);
            $updated++;
        });
        $this->info("Updated {$updated} student names to English letters.");

        return self::SUCCESS;
    }
}
