<?php

namespace App\Services;

use App\Models\Call;
use App\Models\DialJob;
use App\Models\FollowUp;
use App\Models\MovoiceCall;
use App\Models\WhatsAppMessage;
use App\Support\Desk;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class FollowUpDispatcher
{
    public function __construct(private Movoice $client) {}

    public function tick(): void
    {
        // Never run the general campaign or legacy WhatsApp queues here.
        $pending = FollowUp::whereNotNull('dispatchKey')
            ->whereIn('status', FollowUp::ACTIVE_STATUSES)
            ->where('autoCall', true);

        foreach (['voiceState' => 'dueAt', 'reminderState' => 'remindAt'] as $field => $date) {
            $items = (clone $pending)->where($field, 'scheduled')->where($date, '<=', now())->orderBy($date)->limit(100)->get();
            foreach ($items as $item) {
                try {
                    $this->dispatch($item, $field);
                } catch (\Throwable $e) {
                    report($e);
                }
            }
        }
        foreach ((clone $pending)->where('voiceState', 'calling')->limit(100)->get() as $item) {
            try {
                $this->settle($item);
            } catch (\Throwable $e) {
                report($e);
            }
        }
        // Ambiguous provider outcomes require inspection rather than a second send.
        foreach (['reminderState', 'voiceState'] as $field) {
            (clone $pending)->where($field, 'sending')->where($field === 'voiceState' ? 'dueAt' : 'remindAt', '<', now()->subHour())
                ->update([$field => 'check_history']);
        }

        $this->markUpcomingStaffReminders();
        $this->syncOverdueFollowUps();
    }

    private function dispatch(FollowUp $item, string $field): void
    {
        $voice = $field === 'voiceState';
        $key = $item->dispatchKey;
        $lock = Cache::lock('movoice-dial:'.$item->leadId, 300);
        if (! $lock->get()) {
            return;
        }
        try {
            $item->refresh();
            if ($item->dispatchKey !== $key || $item->$field !== 'scheduled' || ! $item->autoCall || ! $item->isOpen()) {
                return;
            }
            $lead = $item->lead;
            $query = FollowUp::whereKey($item->id)->where('dispatchKey', $key)->whereIn('status', FollowUp::ACTIVE_STATUSES)->where('autoCall', true);
            $ready = (clone $query)->where($field, 'scheduled');
            if (! $lead || ! FollowUpSchedule::eligible($lead) || Intake::phone($lead->phone) !== $item->scheduledPhone) {
                $updates = [$field => 'blocked'];
                if ($item->voiceState === 'scheduled') {
                    $updates['voiceState'] = 'blocked';
                }
                if ($item->reminderState === 'scheduled') {
                    $updates['reminderState'] = 'blocked';
                }
                $ready->update($updates);

                return;
            }
            $local = now(FollowUpSchedule::ZONE);
            [$start, $end] = FollowUpSchedule::hours();
            if ($voice) {
                if ($item->dueAt->isFuture()) {
                    return;
                }
                if (! $item->dueAt->copy()->timezone(FollowUpSchedule::ZONE)->isSameDay($local) || $local->hour >= $end) {
                    $ready->update(['voiceState' => 'missed']);

                    return;
                }
                if ($local->hour < $start) {
                    return;
                }
                if (MovoiceCall::where('lead_id', $lead->id)->whereNotIn('status', MovoiceCall::TERMINAL_STATUSES)
                    ->where('created_at', '>=', now()->subMinutes(20))->exists()
                    || Call::where('leadId', $lead->id)->whereIn('status', ['QUEUED', 'RINGING', 'IN_PROGRESS'])->exists()) {
                    return;
                }
            } elseif ($item->dueAt->lte(now()->addMinute()) || $item->voiceState !== 'scheduled') {
                $ready->update(['reminderState' => 'expired']);

                return;
            }

            if (! $voice && $this->reminderAlreadyRecorded($item, $lead->id)) {
                $ready->update(['reminderState' => 'sent']);

                return;
            }

            if ($ready->update([$field => 'sending']) !== 1) {
                return;
            }
            try {
                if ($voice) {
                    $data = $this->client->startCall($lead, $key);
                    MovoiceCall::record($data, initiated: true);
                    $query->update(['providerCallId' => $data['id'], 'voiceState' => 'calling']);
                } else {
                    $at = $item->dueAt->copy()->timezone(FollowUpSchedule::ZONE)->format('j M Y, g:i A').' IST';
                    $attrs = [
                        'id' => Desk::id(),
                        'leadId' => $lead->id,
                        'toPhone' => $item->scheduledPhone,
                        'template' => 'follow-up-reminder',
                        'status' => 'SENDING',
                        'body' => Desk::collegeName()." admissions will call you on {$at}. If you need another time, please reply with your preferred date and time.",
                        'sendAt' => $item->remindAt,
                        'createdAt' => now(),
                    ];
                    if (FollowUp::tableHasCol('WhatsAppMessage', 'followUpId')) {
                        $attrs['followUpId'] = $item->id;
                    }
                    $row = WhatsAppMessage::create($attrs);
                    WhatsApp::sendReminder($row, $at);
                    $query->update(['reminderState' => strtolower($row->status)]);
                }
            } catch (\Throwable $e) {
                $query->update([$field => 'check_history']);
                report($e);
            }
        } finally {
            $lock->release();
        }
    }

    private function reminderAlreadyRecorded(FollowUp $item, string $leadId): bool
    {
        $q = WhatsAppMessage::query()
            ->where('template', 'follow-up-reminder')
            ->whereIn('status', ['SENDING', 'SENT']);
        if (FollowUp::tableHasCol('WhatsAppMessage', 'followUpId')) {
            return $q->where(function ($inner) use ($item, $leadId) {
                $inner->where('followUpId', $item->id)
                    ->orWhere(function ($sameSlot) use ($item, $leadId) {
                        $sameSlot->where('leadId', $leadId)->where('sendAt', $item->remindAt);
                    });
            })->exists();
        }

        return $q->where('leadId', $leadId)->where('sendAt', $item->remindAt)->exists();
    }

    private function settle(FollowUp $item): void
    {
        $call = MovoiceCall::find($item->providerCallId);
        if ($call && ! MovoiceCall::isTerminalStatus($call->status) && $call->created_at->lt(now()->subSeconds(30))) {
            MovoiceCall::syncActive($this->client, $item->leadId);
            $call->refresh();
        }
        $update = FollowUp::whereKey($item->id)->where('dispatchKey', $item->dispatchKey)->where('voiceState', 'calling');
        if ($call && MovoiceCall::isTerminalStatus($call->status)) {
            $update->update($call->status === 'completed'
                ? FollowUp::filterAttrs([
                    'voiceState' => 'completed',
                    'status' => FollowUp::STATUS_DONE,
                    'completedAt' => now(),
                    'updatedAt' => now(),
                ]) + ['voiceState' => 'completed', 'status' => FollowUp::STATUS_DONE, 'completedAt' => now()]
                : ['voiceState' => 'needs_review']);
        } elseif (! $call || $call->created_at->lt(now()->subMinutes(20))) {
            $update->update(['voiceState' => 'check_history']);
        }
    }

    private function markUpcomingStaffReminders(): void
    {
        if (! FollowUp::hasCol('staffReminderSentAt')) {
            return;
        }
        $now = now();
        $windowEnd = $now->copy()->addMinutes(15);
        FollowUp::query()
            ->where('status', FollowUp::STATUS_PENDING)
            ->whereNull('staffReminderSentAt')
            ->where('dueAt', '>', $now)
            ->where('dueAt', '<=', $windowEnd)
            ->update([
                'staffReminderSentAt' => $now,
                'updatedAt' => $now,
            ]);
    }

    private function syncOverdueFollowUps(): void
    {
        $now = now();
        // Give the exact due minute a 60s grace window so scheduled calls dispatch cleanly before overdue transition.
        $cutoff = $now->copy()->subMinute();

        $candidates = FollowUp::query()
            ->where('status', FollowUp::STATUS_PENDING)
            ->where('dueAt', '<', $cutoff)
            ->where(function ($q) {
                $q->whereNull('voiceState')->orWhereNotIn('voiceState', ['sending', 'calling']);
            })
            ->limit(200)
            ->get();

        foreach ($candidates as $item) {
            try {
                if (DialJob::where('followUpId', $item->id)->where('status', 'DIALING')->exists()) {
                    continue;
                }
                $updates = [
                    'status' => FollowUp::STATUS_OVERDUE,
                    'overdueAt' => $now,
                    'overdueNotifiedAt' => $item->overdueNotifiedAt ?? $now,
                    'updatedAt' => $now,
                ];
                $filtered = ['status' => FollowUp::STATUS_OVERDUE] + FollowUp::filterAttrs($updates);
                FollowUp::query()
                    ->whereKey($item->id)
                    ->where('status', FollowUp::STATUS_PENDING)
                    ->update($filtered);
            } catch (\Throwable $e) {
                // On minimal SQLite test tables where enum/status checks constrain or columns differ, skip cleanly.
                report($e);
            }
        }
    }
}
