<?php

namespace App\Models;

use App\Services\Movoice;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use UnexpectedValueException;

class MovoiceCall extends Model
{
    public const TERMINAL_STATUSES = [
        'completed',
        'failed',
        'ended',
        'no-answer',
        'no_answer',
        'busy',
        'canceled',
        'cancelled',
    ];

    protected $primaryKey = 'movoice_call_id';

    protected $keyType = 'string';

    public $incrementing = false;

    protected function casts(): array
    {
        return ['transcript' => 'array', 'started_at' => 'datetime', 'ended_at' => 'datetime'];
    }

    public function lead()
    {
        return $this->belongsTo(Lead::class, 'lead_id', 'id');
    }

    public static function isTerminalStatus(?string $status): bool
    {
        $normalized = strtolower(trim((string) $status));

        return $normalized !== '' && in_array($normalized, self::TERMINAL_STATUSES, true);
    }

    public static function orbStateForStatus(?string $status): string
    {
        $normalized = strtolower(trim((string) $status));
        if ($normalized === '' || self::isTerminalStatus($normalized)) {
            return 'idle';
        }
        if (in_array($normalized, ['in-progress', 'in_progress', 'answered', 'ongoing', 'active', 'speaking', 'connected'], true)) {
            return 'speaking';
        }

        return 'dialing';
    }

    public static function syncActive(Movoice $client, ?string $leadId = null, ?Collection $leadIds = null): EloquentCollection
    {
        if (! Schema::hasTable('movoice_calls')) {
            return new EloquentCollection();
        }

        $baseQuery = function () use ($leadId, $leadIds) {
            $query = self::query()
                ->whereNotIn('status', self::TERMINAL_STATUSES)
                ->where('created_at', '>=', now()->subMinutes(20));

            if ($leadId !== null) {
                $query->where('lead_id', $leadId);
            } elseif ($leadIds !== null) {
                $query->whereIn('lead_id', $leadIds);
            }

            return $query->orderByDesc('created_at')->limit(10);
        };

        $active = $baseQuery()->get();
        if ($active->isEmpty() || ! Movoice::ready()) {
            return $active;
        }

        $changed = false;
        foreach ($active as $row) {
            if (! Cache::add('movoice-live:'.$row->movoice_call_id, 1, 2)) {
                continue;
            }
            try {
                $remote = $client->getCall($row->movoice_call_id);
            } catch (\Throwable) {
                continue;
            }
            if (! is_array($remote) || ! is_string($remote['id'] ?? null)) {
                continue;
            }

            $remoteStatus = strtolower(trim((string) ($remote['status'] ?? '')));
            $ended = filled($remote['completedAt'] ?? null) || ($remoteStatus !== '' && self::isTerminalStatus($remoteStatus));

            if ($ended) {
                self::record($remote, $row->agent_name);
                if ($remoteStatus !== '' && $remoteStatus !== 'completed') {
                    self::where('movoice_call_id', $row->movoice_call_id)->update([
                        'status' => $remoteStatus,
                        'ended_at' => $row->ended_at ?? now()->utc()->format('Y-m-d H:i:s.v'),
                    ]);
                }
                $changed = true;
                continue;
            }

            $patch = [];
            if ($remoteStatus !== '' && $remoteStatus !== $row->status) {
                $patch['status'] = $remoteStatus;
            }
            if (! $row->started_at && ($started = self::millis($remote['startedAt'] ?? null))) {
                $patch['started_at'] = $started;
            }
            if ($patch !== []) {
                self::where('movoice_call_id', $row->movoice_call_id)->update($patch);
                $changed = true;
            }
        }

        return $changed ? $baseQuery()->get() : $active;
    }

    public static function history(string $leadId)
    {
        if (! Schema::hasTable('movoice_calls')) {
            return null;
        }

        return self::where('lead_id', $leadId)->orderByRaw('COALESCE(ended_at, started_at, created_at) DESC')
            ->simplePaginate(10, ['*'], 'ai_page')->fragment('ai-calls');
    }

    public static function recordingUrl(array $data): ?string
    {
        $recording = $data['recordingUrl'] ?? $data['recording_url'] ?? data_get($data, 'recording.url');
        if (is_string($recording) && filter_var($recording, FILTER_VALIDATE_URL)
            && parse_url($recording, PHP_URL_SCHEME) === 'https' && ! parse_url($recording, PHP_URL_USER)) {
            return $recording;
        }
        return null;
    }

    public static function record(array $data, ?string $agentName = null, bool $initiated = false): void
    {
        $id = $data['id'] ?? null;
        if (! is_string($id) || blank($id) || strlen($id) > 191) {
            throw new UnexpectedValueException('Missing or invalid Movoice call ID.');
        }
        $lead = data_get($data, 'context_data.crmLeadId') ?? data_get($data, 'contextData.crmLeadId');
        $turns = $data['transcript'] ?? [];
        $rawSummary = trim((string) ($data['summary'] ?? ''));
        $duration = $data['duration_seconds'] ?? $data['duration'] ?? null;
        $status = $initiated ? 'initiated' : (self::isTerminalStatus($data['status'] ?? null) ? strtolower(trim($data['status'])) : 'completed');
        $summary = $rawSummary !== ''
            ? $rawSummary
            : (! $initiated && is_array($turns) && $turns !== [] ? \App\Services\CallSummary::fromTranscript($turns, $status, is_numeric($duration) ? (int) $duration : null) : null);
        $row = [
            'movoice_call_id' => $id,
            'lead_id' => filled($lead) ? (string) $lead : null,
            'customer_phone' => $data['caller_phone'] ?? $data['phoneNumber'] ?? null,
            'agent_id' => data_get($data, 'agent.id') ?? $data['agentId'] ?? null,
            'agent_name' => $data['agent_name'] ?? $agentName,
            'direction' => $data['direction'] ?? 'outbound',
            'status' => $status,
            'duration_seconds' => $duration,
            'summary' => $summary,
            'transcript' => $turns ? json_encode($turns, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) : null,
            'started_at' => self::millis($data['startedAt'] ?? null),
            'ended_at' => isset($data['timestamp'])
                ? Carbon::parse($data['timestamp'])->utc()->format('Y-m-d H:i:s.v')
                : self::millis($data['completedAt'] ?? null),
        ];
        if ($url = self::recordingUrl($data)) $row['recording_url'] = $url;
        // A delayed POST response must never downgrade a completed webhook.
        // Omitted fields on a later delivery must not erase earlier details.
        $updates = $initiated ? ['started_at'] : array_keys(array_filter($row, fn ($v) => $v !== null && $v !== ''));
        self::upsert([$row], ['movoice_call_id'], array_diff($updates, ['movoice_call_id']));
        if (! $initiated && $lead && $row['customer_phone'] && is_array($turns)
            && ($name = \App\Services\ContactName::fromCall($turns))) {
            $contact = Lead::find($lead);
            $phone = \App\Services\Intake::phone($row['customer_phone']);
            if ($contact && $phone && $phone === \App\Services\Intake::phone($contact->phone)
                && \App\Services\Copy::isPlaceholderName($contact->name)) {
                Lead::whereKey($lead)->where('name', $contact->getRawOriginal('name'))
                    ->where('phone', $contact->phone)->update(['name' => $name, 'updatedAt' => now()]);
            }
        }
    }

    private static function millis(mixed $value): ?string
    {
        return is_numeric($value) ? Carbon::createFromTimestampMsUTC($value)->format('Y-m-d H:i:s.v') : null;
    }
}


