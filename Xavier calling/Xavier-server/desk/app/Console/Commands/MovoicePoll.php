<?php

namespace App\Console\Commands;

use App\Models\MovoiceCall;
use App\Services\Movoice;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class MovoicePoll extends Command
{
    protected $signature = 'movoice:poll {--scheduled}';

    protected $description = 'Sync completed Movoice calls and transcripts';

    public function handle(Movoice $client): int
    {
        if (! Movoice::ready() || ! Schema::hasTable('movoice_calls')) {
            $this->warn('Movoice credentials or table missing.');

            return self::FAILURE;
        }
        $lock = Cache::lock('movoice-poll', 900);
        if (! $lock->get()) {
            return self::SUCCESS;
        }
        try {
            if ($this->option('scheduled') && ! Cache::add('movoice-next-poll', true, 89)) {
                return self::SUCCESS;
            }
            $cursor = null;
            $seen = [];
            $agents = null;
            $count = $failed = 0;
            do {
                $page = $client->listCalls($cursor);
                $done = MovoiceCall::whereIn('movoice_call_id', array_column($page['data'], 'id'))
                    ->where('status', 'completed')->pluck('movoice_call_id')->flip();
                foreach ($page['data'] as $item) {
                    if (($item['agentId'] ?? null) !== config('services.movoice.agent')) {
                        continue;
                    }
                    // A recording can be published later than its transcript.
                    $url = MovoiceCall::recordingUrl($item);
                    if ($done->has($item['id'])) {
                        if ($url) {
                            MovoiceCall::whereKey($item['id'])->where(function ($query) use ($url) {
                                $query->whereNull('recording_url')->orWhere('recording_url', '!=', $url);
                            })->update(['recording_url' => $url]);
                        }
                        continue;
                    }
                    try {
                        $call = $client->getCall($item['id']);
                        if (($call['status'] ?? null) !== 'completed' || ($call['id'] ?? null) !== $item['id']) {
                            continue;
                        }
                        $agents ??= array_column($client->listAgents(), 'name', 'id');
                        if ($url && ! MovoiceCall::recordingUrl($call)) $call['recordingUrl'] = $url;
                        MovoiceCall::record($call, $agents[$call['agentId'] ?? ''] ?? null);
                        $count++;
                    } catch (\Throwable $e) {
                        $failed++;
                        $this->warn('Could not sync a call ('.class_basename($e).').');
                    }
                }
                $pagination = $page['meta']['pagination'] ?? [];
                $cursor = ($pagination['hasMore'] ?? false) ? ($pagination['cursor'] ?? null) : null;
                if ($cursor !== null && isset($seen[$cursor])) {
                    throw new \RuntimeException('Repeated pagination cursor.');
                }
                $seen[$cursor] = true;
            } while (filled($cursor));
            $this->info("Synced {$count} calls. Failed {$failed}.");

            return $failed ? self::FAILURE : self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error('Movoice sync failed ('.class_basename($e).').');

            return self::FAILURE;
        } finally {
            $lock->release();
        }
    }
}

