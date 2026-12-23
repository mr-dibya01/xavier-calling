<?php

namespace App\Services;

use App\Models\Call;
use App\Models\DialJob;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\MovoiceCall;
use App\Models\Note;
use App\Models\Setting;
use App\Models\WhatsAppMessage;
use App\Support\Desk;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class FollowUpSchedule
{
    public const ZONE = 'Asia/Kolkata';

    public static function hours(): array
    {
        $start = max(9, min(23, (int) Setting::value('callingStart', '9')));

        return [$start, max(1, min(24, (int) Setting::value('callingEnd', '20')))];
    }

    public static function parseWhen(string $dateInput, ?string $timeInput = null): string
    {
        $cleanDate = trim($dateInput);
        $cleanTime = trim((string) $timeInput);
        if ($cleanTime !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $cleanDate) === 1) {
            return $cleanDate.'T'.$cleanTime;
        }

        return $cleanDate;
    }

    public static function slot(string $input, bool $automatic, bool $requireFuture = false): Carbon
    {
        [$start, $end] = self::hours();
        if ($automatic && $start >= $end) {
            throw ValidationException::withMessages(['dueAt' => 'Check the calling hours before scheduling an automatic call.']);
        }
        try {
            $at = Carbon::parse($input, self::ZONE)->setTimezone(self::ZONE);
        } catch (\Throwable) {
            throw ValidationException::withMessages(['dueAt' => 'Enter a valid follow-up date and time in IST.']);
        }
        if (strlen(trim($input)) === 10 || ($automatic && $at->hour < $start)) {
            $at->setTime($start, 0);
        } elseif ($automatic && $at->hour >= $end) {
            $at->addDay()->setTime($start, 0);
        }
        if (($automatic || $requireFuture) && $at->isPast()) {
            throw ValidationException::withMessages(['dueAt' => 'Choose a future callback date and time in IST.']);
        }

        return $at->utc();
    }

    public static function eligible(Lead $lead): bool
    {
        return $lead->consent && ! $lead->isTest && Intake::phone($lead->phone)
            && ! in_array($lead->status, ['NOT_INTERESTED', 'ENROLLED', 'CLOSED'], true);
    }

    public static function buildPreviousContext(Lead $lead, ?FollowUp $source = null, ?string $explicitNote = null): string
    {
        $chunks = [];
        if ($source) {
            $statusWord = ucfirst(strtolower($source->effectiveStatus()));
            $head = sprintf('Prior follow-up (%s IST · %s): %s', Desk::ist($source->dueAt), $statusWord, trim((string) $source->reason));
            $chunks[] = $head;
            if (filled($source->note)) {
                $chunks[] = 'Prior counsellor note: '.trim((string) $source->note);
            }
            if (filled($source->resolutionNote)) {
                $chunks[] = 'Outcome note: '.trim((string) $source->resolutionNote);
            }
            if (filled($explicitNote)) {
                $chunks[] = 'Update: '.trim($explicitNote);
            }
            if (filled($source->previousContext)) {
                $chunks[] = mb_substr(trim((string) $source->previousContext), 0, 500);
            }
        } else {
            if (FollowUp::hasCol('createdAt')) {
                $lastFollow = FollowUp::query()
                    ->where('leadId', $lead->id)
                    ->orderByDesc('dueAt')
                    ->first();
                if ($lastFollow) {
                    $chunks[] = sprintf('Last follow-up (%s · %s): %s', Desk::ist($lastFollow->dueAt), ucfirst(strtolower($lastFollow->effectiveStatus())), trim((string) $lastFollow->reason));
                    if (filled($lastFollow->resolutionNote ?? null)) {
                        $chunks[] = 'Outcome: '.trim((string) $lastFollow->resolutionNote);
                    }
                }
            }
            if (Schema::hasTable('Note') && FollowUp::tableHasCol('Note', 'body')) {
                $latestNote = Note::query()
                    ->where('leadId', $lead->id)
                    ->where('body', 'not like', 'Call enquiry%')
                    ->orderByDesc('createdAt')
                    ->value('body');
                if (filled($latestNote)) {
                    $chunks[] = 'Latest note: '.mb_substr(trim((string) $latestNote), 0, 260);
                }
            }
            if (Schema::hasTable('Call') && FollowUp::tableHasCol('Call', 'summary') && FollowUp::tableHasCol('Call', 'startedAt')) {
                $latestCall = Call::query()->where('leadId', $lead->id)->whereNotNull('summary')->where('summary', '!=', '')->orderByDesc('startedAt')->first();
                if ($latestCall) {
                    $chunks[] = 'Last call ('.Desk::ist($latestCall->startedAt).'): '.mb_substr(trim((string) $latestCall->summary), 0, 260);
                }
            }
            if (Schema::hasTable('movoice_calls') && FollowUp::tableHasCol('movoice_calls', 'summary')) {
                $ai = MovoiceCall::query()
                    ->where('lead_id', $lead->id)
                    ->whereNotNull('summary')
                    ->where('summary', '!=', '')
                    ->orderByDesc('created_at')
                    ->first();
                if ($ai && filled($ai->summary)) {
                    $chunks[] = 'Latest AI call: '.mb_substr(trim((string) $ai->summary), 0, 260);
                }
            }
            if ($chunks === [] && filled($lead->courseInterest)) {
                $chunks[] = trim('Enquiry for '.$lead->courseInterest.($lead->city ? ' · '.$lead->city : ''));
            }
        }

        return mb_substr(implode(' | ', array_filter($chunks)), 0, 1800);
    }

    public static function save(Lead $lead, string $date, string $reason, bool $auto, ?FollowUp $existing = null, array $meta = []): FollowUp
    {
        return DB::transaction(function () use ($lead, $date, $reason, $auto, $existing, $meta) {
            $lead = Lead::lockForUpdate()->findOrFail($lead->id);
            $requireFuture = (bool) ($meta['requireFuture'] ?? false);
            $due = self::slot($date, $auto, $requireFuture);
            $cleanReason = mb_substr(trim($reason), 0, 255);
            if ($cleanReason === '') {
                throw ValidationException::withMessages(['reason' => 'Follow-up reason is required.']);
            }

            $item = $existing
                ? self::editable($existing)
                : new FollowUp(FollowUp::filterAttrs([
                    'id' => Desk::id(),
                    'leadId' => $lead->id,
                    'counsellorId' => $meta['counsellorId'] ?? $lead->ownerId,
                    'parentFollowUpId' => $meta['parentFollowUpId'] ?? null,
                    'rootFollowUpId' => $meta['rootFollowUpId'] ?? null,
                    'createdById' => $meta['userId'] ?? null,
                    'createdAt' => now(),
                ]));

            if (! $existing && ! FollowUp::hasCol('createdAt')) {
                // Keep minimal SQLite schema compatibility when columns are constrained.
                $item->id = $item->id ?: Desk::id();
                $item->leadId = $lead->id;
                $item->counsellorId = $meta['counsellorId'] ?? $lead->ownerId;
                $item->createdAt = now();
            }

            if ($auto && ! self::eligible($lead)) {
                throw ValidationException::withMessages(['autoCall' => 'Automation needs a valid number and consent on an active, non-test lead. Uncheck it to save a staff task.']);
            }

            $minuteStart = $due->copy()->startOfMinute();
            $minuteEnd = $due->copy()->endOfMinute();
            if (FollowUp::query()
                ->where('leadId', $lead->id)
                ->whereIn('status', FollowUp::ACTIVE_STATUSES)
                ->where('id', '!=', $item->id)
                ->whereBetween('dueAt', [$minuteStart, $minuteEnd])
                ->exists()) {
                throw ValidationException::withMessages(['dueAt' => 'An open follow-up or automatic callback already exists for this time.']);
            }

            $unchanged = $auto && $item->dispatchKey && $item->dueAt && $item->dueAt->equalTo($due)
                && $item->scheduledPhone === Intake::phone($lead->phone);

            if (! $unchanged) {
                if ($existing && $existing->id) {
                    self::skipQueuedReminders($existing->id, 'Follow-up schedule updated.');
                }
                $item->fill(FollowUp::filterAttrs([
                    'dispatchKey' => $auto ? (string) Str::uuid() : null,
                    'scheduledPhone' => $auto ? Intake::phone($lead->phone) : null,
                    'voiceState' => $auto ? 'scheduled' : null,
                    'reminderState' => $auto ? 'scheduled' : null,
                    'remindAt' => $due->copy()->subMinutes(15)->max(now()),
                    'providerCallId' => null,
                    'staffReminderSentAt' => null,
                ]));
            }

            $nextStatus = $due->isPast() && $existing && $existing->status === FollowUp::STATUS_OVERDUE
                ? FollowUp::STATUS_OVERDUE
                : FollowUp::STATUS_PENDING;

            $contextInput = array_key_exists('previousContext', $meta) ? trim((string) $meta['previousContext']) : null;
            $resolvedContext = $contextInput !== null && $contextInput !== ''
                ? mb_substr($contextInput, 0, 2000)
                : ($existing && filled($existing->previousContext ?? null)
                    ? $existing->previousContext
                    : self::buildPreviousContext($lead, $meta['sourceFollowUp'] ?? null));

            $updates = [
                'reason' => $cleanReason,
                'dueAt' => $due,
                'status' => $nextStatus,
                'completedAt' => null,
                'autoCall' => $auto,
                'updatedAt' => now(),
                'updatedById' => $meta['userId'] ?? null,
            ];
            if ($due->isFuture()) {
                $updates['overdueAt'] = null;
                $updates['overdueNotifiedAt'] = null;
            }
            if (array_key_exists('note', $meta)) {
                $noteVal = trim((string) $meta['note']);
                $updates['note'] = $noteVal !== '' ? mb_substr($noteVal, 0, 2000) : null;
            }
            if ($resolvedContext !== '') {
                $updates['previousContext'] = $resolvedContext;
            }
            if ($existing && array_key_exists('counsellorId', $meta)) {
                $updates['counsellorId'] = $meta['counsellorId'];
            }

            $core = [
                'reason' => $updates['reason'],
                'dueAt' => $updates['dueAt'],
                'status' => $updates['status'],
                'completedAt' => $updates['completedAt'],
                'autoCall' => $updates['autoCall'],
            ];
            $item->fill(array_merge($core, FollowUp::filterAttrs($updates)))->save();

            return $item->fresh();
        });
    }

    public static function reschedule(FollowUp $follow, string $date, ?string $reason = null, ?bool $auto = null, array $meta = []): FollowUp
    {
        return DB::transaction(function () use ($follow, $date, $reason, $auto, $meta) {
            $old = self::editable($follow);
            $lead = Lead::lockForUpdate()->findOrFail($old->leadId);

            $nextAuto = $auto ?? (bool) $old->autoCall;
            $nextReason = filled($reason) ? trim((string) $reason) : (string) $old->reason;
            $rescheduleNote = trim((string) ($meta['resolutionNote'] ?? $meta['rescheduleNote'] ?? ''));

            $next = self::save($lead, $date, $nextReason, $nextAuto, null, [
                'requireFuture' => true,
                'note' => $meta['note'] ?? $old->note,
                'previousContext' => $meta['previousContext'] ?? self::buildPreviousContext($lead, $old, $rescheduleNote),
                'sourceFollowUp' => $old,
                'parentFollowUpId' => $old->id,
                'rootFollowUpId' => ($old->rootFollowUpId ?? null) ?: $old->id,
                'counsellorId' => $meta['counsellorId'] ?? ($old->counsellorId ?: $lead->ownerId),
                'userId' => $meta['userId'] ?? null,
            ]);

            self::skipQueuedReminders($old->id, 'Follow-up rescheduled.');

            $oldUpdates = [
                'status' => FollowUp::STATUS_RESCHEDULED,
                'rescheduledToId' => $next->id,
                'rescheduledAt' => now(),
                'resolutionNote' => $rescheduleNote !== ''
                    ? mb_substr($rescheduleNote, 0, 1000)
                    : 'Rescheduled to '.Desk::ist($next->dueAt).' IST',
                'updatedById' => $meta['userId'] ?? null,
                'updatedAt' => now(),
            ];
            foreach (['voiceState', 'reminderState'] as $field) {
                if ($old->$field === 'scheduled') {
                    $oldUpdates[$field] = 'cancelled';
                }
            }
            $old->fill(array_merge(
                ['status' => FollowUp::STATUS_RESCHEDULED],
                FollowUp::filterAttrs($oldUpdates)
            ))->save();

            return $next;
        });
    }

    /** @return array{completed: FollowUp, next: ?FollowUp} */
    public static function complete(FollowUp $follow, array $meta = [], ?array $nextData = null): array
    {
        return DB::transaction(function () use ($follow, $meta, $nextData) {
            $item = self::editable($follow);
            self::skipQueuedReminders($item->id, 'Follow-up completed.');

            $updates = [
                'status' => FollowUp::STATUS_DONE,
                'completedAt' => now(),
                'updatedById' => $meta['userId'] ?? null,
                'updatedAt' => now(),
            ];
            $resolutionNote = trim((string) ($meta['resolutionNote'] ?? $meta['note'] ?? ''));
            if ($resolutionNote !== '') {
                $updates['resolutionNote'] = mb_substr($resolutionNote, 0, 2000);
            }
            foreach (['voiceState', 'reminderState'] as $field) {
                if ($item->$field === 'scheduled') {
                    $updates[$field] = 'cancelled';
                }
            }
            $item->fill(array_merge(
                ['status' => FollowUp::STATUS_DONE, 'completedAt' => $updates['completedAt']],
                FollowUp::filterAttrs($updates)
            ))->save();

            $completed = $item->fresh();
            $next = null;
            if ($nextData !== null) {
                $lead = Lead::lockForUpdate()->findOrFail($item->leadId);
                $next = self::save(
                    $lead,
                    (string) $nextData['when'],
                    (string) $nextData['reason'],
                    (bool) ($nextData['autoCall'] ?? false),
                    null,
                    [
                        'requireFuture' => true,
                        'note' => $nextData['note'] ?? null,
                        'previousContext' => $nextData['previousContext'] ?? self::buildPreviousContext($lead, $completed),
                        'sourceFollowUp' => $completed,
                        'parentFollowUpId' => $completed->id,
                        'rootFollowUpId' => ($completed->rootFollowUpId ?? null) ?: $completed->id,
                        'counsellorId' => $nextData['counsellorId'] ?? ($completed->counsellorId ?: $lead->ownerId),
                        'userId' => $meta['userId'] ?? null,
                    ]
                );
            }

            return ['completed' => $completed, 'next' => $next];
        });
    }

    public static function cancel(FollowUp $follow, ?string $cancelReason = null, ?string $userId = null): FollowUp
    {
        return DB::transaction(function () use ($follow, $cancelReason, $userId) {
            $item = self::editable($follow);
            self::skipQueuedReminders($item->id, 'Follow-up cancelled.');

            $clean = trim((string) $cancelReason);
            $updates = [
                'status' => FollowUp::STATUS_CANCELLED,
                'cancelledAt' => now(),
                'resolutionNote' => $clean !== '' ? mb_substr($clean, 0, 1000) : 'Cancelled',
                'updatedById' => $userId,
                'updatedAt' => now(),
            ];
            foreach (['voiceState', 'reminderState'] as $field) {
                if ($item->$field === 'scheduled') {
                    $updates[$field] = 'cancelled';
                }
            }
            $item->fill(array_merge(
                ['status' => FollowUp::STATUS_CANCELLED],
                FollowUp::filterAttrs($updates)
            ))->save();

            return $item->fresh();
        });
    }

    public static function finish(FollowUp $follow, bool $delete = false, ?string $note = null, ?string $userId = null): void
    {
        if (! $delete) {
            self::complete($follow, ['resolutionNote' => $note, 'userId' => $userId]);

            return;
        }

        DB::transaction(function () use ($follow) {
            $item = self::editable($follow);
            self::skipQueuedReminders($item->id, 'Follow-up deleted.');
            $item->delete();
        });
    }

    private static function editable(FollowUp $follow): FollowUp
    {
        $item = FollowUp::lockForUpdate()->findOrFail($follow->id);
        $jobs = DialJob::where('followUpId', $item->id)->lockForUpdate()->get();
        if (! $item->isOpen() || in_array($item->voiceState, ['sending', 'calling'], true)
            || $item->reminderState === 'sending' || $jobs->contains('status', 'DIALING')) {
            throw ValidationException::withMessages(['dueAt' => 'This follow-up is closed or already in progress. Refresh before editing.']);
        }
        DialJob::where('followUpId', $item->id)->where('status', 'PENDING')->update(['status' => 'CANCELLED']);

        return $item;
    }

    public static function skipQueuedReminders(string $followUpId, string $reason): void
    {
        if (FollowUp::tableHasCol('WhatsAppMessage', 'followUpId')) {
            WhatsAppMessage::query()
                ->where('followUpId', $followUpId)
                ->where('status', 'QUEUED')
                ->update([
                    'status' => 'SKIPPED',
                    'lastError' => $reason,
                ]);
        }
    }

    public static function summary(FollowUp $item): string
    {
        if ($item->status === FollowUp::STATUS_RESCHEDULED) {
            return 'Rescheduled'.($item->rescheduledAt ? ' · '.Desk::ist($item->rescheduledAt) : '');
        }
        if ($item->status === FollowUp::STATUS_CANCELLED) {
            return 'Cancelled'.($item->cancelledAt ? ' · '.Desk::ist($item->cancelledAt) : '');
        }
        if ($item->status === FollowUp::STATUS_DONE) {
            return 'Completed'.($item->completedAt ? ' · '.Desk::ist($item->completedAt) : '');
        }
        if (! $item->dispatchKey) {
            return $item->autoCall ? 'Voice queue' : 'Staff task';
        }
        $at = $item->reminderState === 'scheduled' ? ' '.$item->remindAt?->copy()->timezone(self::ZONE)->format('g:i A').' IST' : '';

        return 'WhatsApp '.str_replace('_', ' ', (string) $item->reminderState).$at.' · AI call '.str_replace('_', ' ', (string) $item->voiceState);
    }
}
