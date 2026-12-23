<?php

namespace App\Services;

use App\Models\Call;
use App\Models\CampusVisit;
use App\Models\Counsellor;
use App\Models\DialJob;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\Setting;
use App\Models\TranscriptTurn;
use App\Models\WhatsAppMessage;
use App\Support\Desk;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class Flow
{
    public static function markInterested(Lead $lead): void
    {
        if (in_array($lead->status, ['ENROLLED', 'TRANSFERRED', 'CLOSED'], true)) {
            $lead->update(['interested' => true, 'updatedAt' => Carbon::now()]);

            return;
        }
        $lead->update([
            'interested' => true,
            'status' => 'INTERESTED',
            'score' => $lead->score === 'HOT' ? 'HOT' : 'WARM',
            'updatedAt' => Carbon::now(),
        ]);
    }

    public static function markNotInterested(Lead $lead): void
    {
        $lead->update([
            'interested' => false,
            'status' => 'NOT_INTERESTED',
            'score' => 'COLD',
            'updatedAt' => Carbon::now(),
        ]);
        DialJob::query()->where('leadId', $lead->id)->where('status', 'PENDING')->update([
            'status' => 'CANCELLED',
            'lastError' => 'Lead is not interested',
            'updatedAt' => Carbon::now(),
        ]);
        self::cancelNurture($lead->id);
        WhatsAppMessage::query()->where('leadId', $lead->id)->where('status', 'QUEUED')->where('template', 'like', 'nurture-%')->update([
            'status' => 'SKIPPED',
            'lastError' => 'Lead is not interested',
        ]);
    }

    public static function markHot(Lead $lead, string $reason): void
    {
        $keep = in_array($lead->status, ['ENROLLED', 'TRANSFERRED'], true) ? $lead->status : 'INTERESTED';
        $lead->update(['score' => 'HOT', 'status' => $keep, 'updatedAt' => Carbon::now()]);
        self::cancelNurture($lead->id);
        self::ensureVisit($lead);
        $owner = $lead->ownerId ? Counsellor::query()->find($lead->ownerId) : null;
        WhatsApp::queue($lead, 'hot-alert', $owner->phone ?? null, null, Copy::forLead('hot-alert', $lead));
        FollowUp::query()->create([
            'id' => Desk::id(),
            'leadId' => $lead->id,
            'dueAt' => self::hotDue(),
            'reason' => $reason,
            'status' => 'PENDING',
            'autoCall' => false,
            'counsellorId' => $lead->ownerId,
            'createdAt' => Carbon::now(),
        ]);
    }

    public static function hotDue(): Carbon
    {
        $start = max(0, min(23, (int) Setting::value('callingStart', '0')));
        $end = max(1, min(24, (int) Setting::value('callingEnd', '24')));
        $soon = Carbon::now('Asia/Kolkata')->addMinutes(15);
        if ($soon->hour >= $start && $soon->hour < $end) {
            return $soon->copy()->utc();
        }

        return Intake::nextOpen($start, $end);
    }

    public static function ensureVisit(Lead $lead, ?Carbon $when = null): CampusVisit
    {
        $open = CampusVisit::query()->where('leadId', $lead->id)->whereIn('status', ['REQUESTED', 'BOOKED'])->first();
        if ($open) {
            if ($when) {
                $open->update(['scheduledAt' => $when, 'status' => 'BOOKED']);
            }

            return $open;
        }

        return CampusVisit::query()->create([
            'id' => Desk::id(),
            'leadId' => $lead->id,
            'scheduledAt' => $when,
            'status' => $when ? 'BOOKED' : 'REQUESTED',
            'dayReminderSent' => false,
            'hourReminderSent' => false,
            'createdAt' => Carbon::now(),
        ]);
    }

    public static function cancelNurture(string $leadId): void
    {
        $ids = FollowUp::query()->where('leadId', $leadId)->where('reason', 'like', 'nurture:%')->pluck('id');
        FollowUp::query()->whereIn('id', $ids)->whereIn('status', FollowUp::ACTIVE_STATUSES)->update(
            ['status' => 'CANCELLED'] + FollowUp::filterAttrs(['cancelledAt' => Carbon::now(), 'updatedAt' => Carbon::now()])
        );
        if ($ids->isNotEmpty()) {
            DialJob::query()->where('leadId', $leadId)->where('status', 'PENDING')->whereIn('followUpId', $ids)->update([
                'status' => 'CANCELLED',
                'lastError' => 'Lead is hot',
                'updatedAt' => Carbon::now(),
            ]);
        }
    }

    public static function admit(Lead $lead): void
    {
        $lead->update([
            'status' => 'ENROLLED',
            'referralCode' => $lead->referralCode ?: Intake::code(),
            'updatedAt' => Carbon::now(),
        ]);
        self::cancelNurture($lead->id);
        if ($lead->consent) {
            WhatsApp::queue($lead, 'admitted');
            WhatsApp::queue($lead, 'documents', null, Carbon::now()->addDay());
        }
    }

    public static function scheduleNurture(Lead $lead): void
    {
        if ($lead->score === 'HOT' || $lead->status === 'NOT_INTERESTED' || $lead->status === 'ENROLLED') {
            return;
        }
        if (FollowUp::query()->where('leadId', $lead->id)->where('reason', 'like', 'nurture:%')->exists()) {
            return;
        }
        $steps = [
            1 => ['nurture-1', false],
            2 => ['nurture-2', false],
            3 => ['nurture-3', true],
            5 => ['nurture-5', false],
            7 => ['nurture-7', false],
            10 => ['nurture-10', false],
            15 => ['nurture-15', false],
            20 => ['nurture-20', false],
            30 => ['nurture-30', false],
        ];
        foreach ($steps as $day => [$template, $call]) {
            $due = Carbon::now('Asia/Kolkata')->addDays($day)->setTime(9, 15)->utc();
            $follow = FollowUp::query()->create([
                'id' => Desk::id(),
                'leadId' => $lead->id,
                'dueAt' => $due,
                'reason' => "nurture:{$day} ".$template,
                'status' => 'PENDING',
                'autoCall' => $call,
                'counsellorId' => $lead->ownerId,
                'createdAt' => Carbon::now(),
            ]);
            if ($call && $lead->consent && ! $lead->isTest) {
                DialJob::query()->create([
                    'id' => Desk::id(),
                    'leadId' => $lead->id,
                    'followUpId' => $follow->id,
                    'kind' => 'FOLLOW_UP',
                    'status' => 'PENDING',
                    'nextAttemptAt' => $due,
                    'attempts' => 0,
                ]);
            }
            if (! $call && $lead->consent) {
                $phone = $day === 7 && $lead->parentPhone ? $lead->parentPhone : $lead->phone;
                WhatsApp::queue($lead, $template, $phone, $due);
            }
        }
    }

    public static function tick(): void
    {
        $hotIds = Lead::query()->where('score', 'HOT')->pluck('id');
        foreach ($hotIds as $id) {
            self::cancelNurture($id);
        }
        WhatsApp::flush();
        $now = Carbon::now();
        $visits = CampusVisit::query()->with('lead')->whereIn('status', ['REQUESTED', 'BOOKED'])->whereNotNull('scheduledAt')->get();
        foreach ($visits as $visit) {
            $lead = $visit->lead;
            if (! $lead || (! $lead->consent && ! $lead->callbackOk)) {
                continue;
            }
            $at = Carbon::parse($visit->scheduledAt);
            if (! $visit->dayReminderSent && $now->greaterThanOrEqualTo($at->copy()->subDay()) && $now->lessThan($at)) {
                if (CampusVisit::query()->whereKey($visit->id)->where('dayReminderSent', false)->update(['dayReminderSent' => true]) === 1) {
                    WhatsApp::queue($lead, 'visit-day');
                }
            }
            if (! $visit->hourReminderSent && $now->greaterThanOrEqualTo($at->copy()->subHours(2)) && $now->lessThan($at)) {
                if (CampusVisit::query()->whereKey($visit->id)->where('hourReminderSent', false)->update(['hourReminderSent' => true]) === 1) {
                    WhatsApp::queue($lead, 'visit-hour');
                }
            }
        }
    }

    public static function morning(): array
    {
        $end = Carbon::now('Asia/Kolkata')->setTime(9, 0, 0);
        if (Carbon::now('Asia/Kolkata')->lt($end)) {
            $end->subDay();
        }
        $start = $end->copy()->subHours(13);
        $calls = Call::query()->with('lead')->where('startedAt', '>=', $start->utc())->where('startedAt', '<', $end->utc())->orderBy('startedAt')->get();
        $answered = $calls->filter(fn (Call $call) => in_array($call->status, ['COMPLETED', 'IN_PROGRESS'], true))->count();
        $hot = Lead::query()->where('score', 'HOT')->where('updatedAt', '>=', $start->utc())->count();
        $visits = CampusVisit::query()->where('status', 'REQUESTED')->count();
        $rows = $calls->map(function (Call $call) {
            $transcript = TranscriptTurn::query()->where('callId', $call->id)->where('text', 'not like', '__FLOW_STATE__:%')->orderBy('createdAt')->limit(8)->pluck('text')->implode(' ');
            $next = FollowUp::query()->where('leadId', $call->leadId)->whereIn('status', FollowUp::ACTIVE_STATUSES)->orderBy('dueAt')->value('reason');

            return [
                'name' => $call->lead->name ?? 'Unknown',
                'phone' => $call->lead->phone ?? '',
                'status' => $call->status,
                'recording' => $call->recordingUrl,
                'transcript' => $transcript,
                'next' => $next ?: 'Counsellor reviews the call.',
            ];
        })->values();
        $report = [
            'from' => $start->toIso8601String(),
            'to' => $end->toIso8601String(),
            'nightCalls' => $calls->count(),
            'aiAnswered' => $answered,
            'hotLeads' => $hot,
            'visitsToConfirm' => $visits,
            'rows' => $rows,
            'builtAt' => Carbon::now('Asia/Kolkata')->toIso8601String(),
        ];
        DB::table('Setting')->updateOrInsert(['key' => 'morningReport'], ['value' => json_encode($report)]);
        $summary = "Morning report: {$report['nightCalls']} night calls, {$answered} answered by the line, {$hot} hot leads, {$visits} visits to confirm.";
        foreach (Counsellor::query()->where('available', true)->get() as $counsellor) {
            if ($counsellor->phone) {
                WhatsApp::queue(null, 'morning', $counsellor->phone, null, $summary.' Calling hours are 9:00–20:00 IST. This is not a payment link.');
            }
        }
        WhatsApp::flush();

        return $report;
    }
}
