<?php

namespace App\Http\Controllers;

use App\Models\Call;
use App\Models\CampusVisit;
use App\Models\Counsellor;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\MovoiceCall;
use App\Models\WhatsAppMessage;
use App\Services\Movoice;
use App\Support\Desk;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class LiveController extends Controller
{
    public function index(Request $request, Movoice $movoice)
    {
        return view('live.dashboard', [
            'title' => 'Live Floor',
            'dash' => $this->payload($request, $movoice),
        ]);
    }

    public function feed(Request $request, Movoice $movoice)
    {
        return response()->json($this->payload($request, $movoice));
    }

    private function payload(Request $request, Movoice $movoice): array
    {
        $user = $request->user();
        $leadIds = $user->scopeLeads()->pluck('id');
        $ist = Carbon::now('Asia/Kolkata');
        try {
            $day = $request->query('date') ? Carbon::parse((string) $request->query('date'), 'Asia/Kolkata') : $ist->copy();
        } catch (\Throwable) {
            $day = $ist->copy();
        }
        $dayStart = $day->copy()->startOfDay()->utc();
        $dayEnd = $day->copy()->endOfDay()->utc();
        $yesterdayStart = $day->copy()->subDay()->startOfDay()->utc();
        $weekStart = $ist->copy()->startOfWeek()->utc();
        $lastWeekStart = $weekStart->copy()->subWeek();
        $year = (int) $ist->year;
        $yearLabel = Desk::yearLabel();

        $liveCalls = Call::query()->visibleTo($user)
            ->whereIn('status', ['QUEUED', 'RINGING', 'IN_PROGRESS'])
            ->where('startedAt', '>=', Carbon::now()->subMinutes(30))
            ->orderByDesc('startedAt')
            ->limit(12)
            ->get();
        $liveMovoice = MovoiceCall::syncActive($movoice, leadIds: $leadIds);
        $liveMovoice->loadMissing('lead');

        $todayLeads = $user->scopeLeads()->whereBetween('createdAt', [$dayStart, $dayEnd])->count();
        $yesterdayLeads = $user->scopeLeads()->whereBetween('createdAt', [$yesterdayStart, $dayStart])->count();
        $enrolled = $user->scopeLeads()->where('status', 'ENROLLED')->count();
        $activeLeads = $user->scopeLeads()->active()->count();
        $hot = $user->scopeLeads()->where('score', 'HOT')->whereNotIn('status', ['NOT_INTERESTED', 'CLOSED'])->count();
        $target = Desk::target();
        $overdue = FollowUp::query()->with(['lead', 'counsellor'])
            ->whereIn('leadId', $leadIds)
            ->overdue(Carbon::now())
            ->orderBy('dueAt')
            ->limit(8)
            ->get();
        $overdueNew = FollowUp::query()
            ->whereIn('leadId', $leadIds)
            ->overdue(Carbon::now())
            ->where('dueAt', '>=', Carbon::now()->subDay())
            ->count();
        $visitsOpen = CampusVisit::query()->whereIn('leadId', $leadIds)->whereIn('status', ['REQUESTED', 'BOOKED'])->count();
        $visitsWeek = CampusVisit::query()->whereIn('leadId', $leadIds)->where('createdAt', '>=', $weekStart)->count();
        $visitsLastWeek = CampusVisit::query()->whereIn('leadId', $leadIds)->whereBetween('createdAt', [$lastWeekStart, $weekStart])->count();

        $todayCalls = Call::query()->visibleTo($user)->whereBetween('startedAt', [$dayStart, $dayEnd]);
        $connected = (clone $todayCalls)->where('status', 'COMPLETED')->count();
        $noAnswer = (clone $todayCalls)->where('status', 'NO_ANSWER')->count();
        $busy = (clone $todayCalls)->where('status', 'BUSY')->count();
        $failed = (clone $todayCalls)->where('status', 'FAILED')->count();
        $other = (clone $todayCalls)->whereIn('status', ['QUEUED', 'RINGING', 'IN_PROGRESS'])->count();
        $callSum = $connected + $noAnswer + $busy + $failed + $other;
        $callTotal = max(1, $callSum);
        $avgDuration = (int) round((clone $todayCalls)->where('status', 'COMPLETED')->avg('durationSec') ?? 0);
        $yestAvg = (int) round(Call::query()->visibleTo($user)
            ->whereBetween('startedAt', [$yesterdayStart, $dayStart])
            ->where('status', 'COMPLETED')
            ->avg('durationSec') ?? 0);

        $sourceCounts = $user->scopeLeads()
            ->whereBetween('createdAt', [$dayStart, $dayEnd])
            ->get(['source'])
            ->groupBy(fn (Lead $lead) => strtolower((string) ($lead->source ?: 'other')))
            ->map->count();
        $knownSources = ['website', 'whatsapp', 'qr', 'facebook', 'referral', 'other'];
        $sources = [];
        foreach ($knownSources as $key) {
            $total = (int) ($sourceCounts[$key] ?? 0);
            $sources[] = [
                'key' => $key,
                'label' => Desk::sourceLabel($key),
                'total' => $total,
                'url' => '/employee/leads?source='.urlencode($key),
            ];
        }
        foreach ($sourceCounts as $key => $total) {
            if (in_array($key, $knownSources, true)) {
                continue;
            }
            $sources[] = [
                'key' => $key,
                'label' => Desk::sourceLabel($key),
                'total' => (int) $total,
                'url' => '/employee/leads?source='.urlencode((string) $key),
            ];
        }
        $sourceMax = max(1, collect($sources)->max('total') ?? 0);

        $monthlyHits = array_fill(1, 12, 0);
        foreach ($user->scopeLeads()->where('status', 'ENROLLED')->get(['createdAt']) as $lead) {
            $when = Carbon::parse($lead->createdAt)->timezone('Asia/Kolkata');
            if ((int) $when->year === $year) {
                $monthlyHits[(int) $when->month]++;
            }
        }
        $cumulative = [];
        $running = 0;
        $through = (int) $ist->month;
        for ($m = 1; $m <= 12; $m++) {
            if ($m <= $through) {
                $running += $monthlyHits[$m];
                $cumulative[] = $running;
            } else {
                $cumulative[] = 0;
            }
        }

        $wa = WhatsAppMessage::query()->whereIn('leadId', $leadIds)->whereNotNull('leadId')->distinct()->pluck('leadId')->flip();
        $recentCalls = Call::query()->visibleTo($user)
            ->with(['lead', 'counsellor'])
            ->orderByDesc('startedAt')
            ->limit(12)
            ->get();
        $activity = $recentCalls->map(function (Call $call) use ($wa) {
            $name = $call->lead->name ?? 'Unknown';
            $person = $this->person($name);
            $statusLabel = $this->callStatusLabel((string) $call->status);

            return [
                'id' => $call->id,
                'leadId' => $call->leadId,
                'name' => $person['name'],
                'initials' => $person['initials'],
                'toneBg' => $person['bg'],
                'toneFg' => $person['fg'],
                'phone' => $call->lead->phone ?? ($call->toNumber ?: $call->fromNumber ?: '—'),
                'whatsapp' => $call->leadId && $wa->has($call->leadId),
                'direction' => $call->direction === 'INBOUND' ? 'Inbound' : ($call->direction === 'OUTBOUND' ? 'Outbound' : 'Browser'),
                'status' => $call->status,
                'statusLabel' => $statusLabel,
                'statusKey' => strtolower(str_replace(' ', '_', $statusLabel)),
                'time' => Desk::clock($call->startedAt),
                'duration' => in_array($call->status, ['QUEUED', 'RINGING'], true) ? '—' : Desk::duration($call->durationSec),
                'url' => '/employee/calls/'.$call->id,
                'leadUrl' => $call->leadId ? '/employee/leads/'.$call->leadId : '/employee/calls/'.$call->id,
            ];
        })->values();

        $movoiceActivity = $liveMovoice->map(function (MovoiceCall $mv) use ($wa) {
            $callStatus = MovoiceCall::orbStateForStatus($mv->status) === 'speaking' ? 'IN_PROGRESS' : 'RINGING';
            $statusLabel = $this->callStatusLabel($callStatus);
            $person = $this->person($mv->lead?->name ?? 'Unknown');
            $leadUrl = $mv->lead_id ? '/employee/leads/'.$mv->lead_id.'#ai-calls' : '/employee/calls';

            return [
                'id' => $mv->movoice_call_id,
                'leadId' => $mv->lead_id,
                'name' => $person['name'],
                'initials' => $person['initials'],
                'toneBg' => $person['bg'],
                'toneFg' => $person['fg'],
                'phone' => $mv->lead?->phone ?? ($mv->customer_phone ?: '—'),
                'whatsapp' => $mv->lead_id && $wa->has($mv->lead_id),
                'direction' => strtolower((string) $mv->direction) === 'inbound' ? 'Inbound' : 'AI Outbound',
                'status' => $callStatus,
                'statusLabel' => $statusLabel,
                'statusKey' => strtolower(str_replace(' ', '_', $statusLabel)),
                'time' => Desk::clock($mv->started_at ?: $mv->created_at),
                'duration' => '—',
                'url' => $leadUrl,
                'leadUrl' => $leadUrl,
            ];
        })->values();
        $activity = $movoiceActivity->concat($activity)->values();

        $ownerIds = $user->isAdmin()
            ? Counsellor::query()->pluck('id')
            : collect([$user->counsellorId])->filter();
        $counsellors = Counsellor::query()->whereIn('id', $ownerIds)
            ->withCount([
                'leads',
                'leads as hot_leads_count' => fn ($query) => $query->where('score', 'HOT')->whereNotIn('status', ['NOT_INTERESTED', 'CLOSED']),
                'leads as enrolled_leads_count' => fn ($query) => $query->where('status', 'ENROLLED'),
                'calls as calls_count' => fn ($query) => $query->whereBetween('startedAt', [$dayStart, $dayEnd]),
            ])->orderBy('name')->get()
            ->map(function ($row) use ($user) {
                $leads = (int) $row->leads_count;
                $enrolledCount = (int) $row->enrolled_leads_count;
                $person = $this->person($row->name);

                return [
                    'id' => $row->id,
                    'name' => $person['name'],
                    'initials' => $person['initials'],
                    'toneBg' => $person['bg'],
                    'toneFg' => $person['fg'],
                    'available' => (bool) $row->available,
                    'leads' => $leads,
                    'hot' => (int) $row->hot_leads_count,
                    'admitted' => $enrolledCount,
                    'calls' => (int) $row->calls_count,
                    'conversion' => $leads === 0 ? 0 : (int) round(($enrolledCount / $leads) * 100),
                    'url' => $user->isAdmin() ? '/admin/allocation' : '/employee/leads',
                ];
            })->values();

        $activities = collect();
        foreach ($user->scopeLeads()->with('owner')->orderByDesc('createdAt')->limit(8)->get() as $lead) {
            $activities->push($this->activityRow(
                'lead',
                'New Lead',
                'Website enquiry received via '.Desk::sourceLabel($lead->source),
                $lead->name,
                $lead->phone,
                $lead->owner->name ?? 'System',
                $lead->createdAt,
                '/employee/leads/'.$lead->id,
            ));
        }
        foreach (Call::query()->visibleTo($user)->with('counsellor')->where('status', 'COMPLETED')->orderByDesc('endedAt')->limit(8)->get() as $call) {
            $label = $call->outcome ? strtolower(str_replace('_', ' ', (string) $call->outcome)) : 'completed';
            $activities->push($this->activityRow(
                'call',
                'Call Connected',
                ($call->direction === 'OUTBOUND' ? 'Outbound' : ($call->direction === 'INBOUND' ? 'Inbound' : 'Browser')).' call connected ('.$label.')',
                $call->lead->name ?? 'Unknown',
                $call->lead->phone ?? '—',
                $call->counsellor->name ?? 'Priya Mohanty',
                $call->endedAt ?: $call->startedAt,
                '/employee/calls/'.$call->id,
            ));
        }
        foreach (CampusVisit::query()->with(['lead.owner'])->whereIn('leadId', $leadIds)->orderByDesc('createdAt')->limit(8)->get() as $visit) {
            $when = $visit->scheduledAt ? Desk::ist($visit->scheduledAt) : strtolower((string) $visit->status);
            $activities->push($this->activityRow(
                'visit',
                'Campus Visit',
                'Visit '.$when,
                $visit->lead->name ?? 'Unknown',
                $visit->lead->phone ?? '—',
                $visit->lead->owner->name ?? 'Priya Mohanty',
                $visit->createdAt,
                $visit->leadId ? '/employee/leads/'.$visit->leadId : '/employee/visits',
            ));
        }
        foreach ($user->scopeLeads()->with('owner')->where('status', 'ENROLLED')->orderByDesc('updatedAt')->limit(8)->get() as $lead) {
            $activities->push($this->activityRow(
                'admit',
                'Admission Confirmed',
                'Marked as admitted',
                $lead->name,
                $lead->phone,
                $lead->owner->name ?? 'System',
                $lead->updatedAt ?: $lead->createdAt,
                '/employee/leads/'.$lead->id,
            ));
        }
        foreach ($user->scopeLeads()->with('owner')->where('score', 'HOT')->orderByDesc('updatedAt')->limit(6)->get() as $lead) {
            $activities->push($this->activityRow(
                'hot',
                'Lead Updated',
                'Marked as Hot (Score: HOT)',
                $lead->name,
                $lead->phone,
                $lead->owner->name ?? 'System',
                $lead->updatedAt ?: $lead->createdAt,
                '/employee/leads/'.$lead->id,
            ));
        }
        foreach (FollowUp::query()->with(['lead', 'counsellor'])->whereIn('leadId', $leadIds)->orderByDesc('createdAt')->limit(8)->get() as $item) {
            $activities->push($this->activityRow(
                'follow',
                'Follow-up Set',
                $item->reason ?: 'Callback scheduled',
                $item->lead->name ?? 'Unknown',
                $item->lead->phone ?? '—',
                $item->counsellor->name ?? 'Priya Mohanty',
                $item->createdAt ?: $item->dueAt,
                '/employee/leads/'.$item->leadId,
            ));
        }
        $recentActivity = $activities->sortByDesc(fn ($row) => $row['sort'] ?? 0)->take(8)->values()->map(function ($row) {
            unset($row['sort']);

            return $row;
        });

        $pct = fn (int $part, int $whole) => $whole > 0 ? (int) round(($part / $whole) * 100) : 0;
        $seatPct = $pct($enrolled, $target);
        $liveOutbound = $liveCalls->where('direction', 'OUTBOUND')->count()
            + $liveMovoice->filter(fn (MovoiceCall $mv) => strtolower((string) $mv->direction) !== 'inbound')->count();
        $liveInbound = $liveCalls->where('direction', 'INBOUND')->count()
            + $liveMovoice->filter(fn (MovoiceCall $mv) => strtolower((string) $mv->direction) === 'inbound')->count();

        return [
            'date' => $day->toDateString(),
            'dateLabel' => $day->isToday() ? 'Today' : $day->format('j M Y'),
            'dateLong' => $day->format('D, j M Y'),
            'clockDate' => $ist->format('D, j M Y'),
            'clockTime' => $ist->format('h:i:s A'),
            'clockIso' => $ist->toIso8601String(),
            'liveCount' => $liveCalls->count() + $liveMovoice->count(),
            'liveOutbound' => $liveOutbound,
            'liveInbound' => $liveInbound,
            'todayLeads' => $todayLeads,
            'yesterdayLeads' => $yesterdayLeads,
            'leadsDelta' => Desk::delta($todayLeads, $yesterdayLeads),
            'enrolled' => $enrolled,
            'target' => $target,
            'seatPct' => $seatPct,
            'yearLabel' => $yearLabel,
            'conversion' => $pct($enrolled, max(1, $leadIds->count())),
            'overdueCount' => FollowUp::query()->whereIn('leadId', $leadIds)->overdue(Carbon::now())->count(),
            'overdueNew' => $overdueNew,
            'hot' => $hot,
            'hotPct' => $pct($hot, max(1, $activeLeads)),
            'openFiles' => $activeLeads,
            'visits' => $visitsOpen,
            'visitsWeek' => $visitsWeek,
            'visitsWeekDelta' => $visitsWeek - $visitsLastWeek,
            'sources' => $sources,
            'sourceMax' => $sourceMax,
            'callStats' => [
                'connected' => $connected,
                'noAnswer' => $noAnswer,
                'busy' => $busy,
                'failed' => $failed,
                'other' => $other,
                'total' => $callSum,
                'connectedPct' => $pct($connected, $callTotal),
                'noAnswerPct' => $pct($noAnswer, $callTotal),
                'busyPct' => $pct($busy, $callTotal),
                'failedPct' => $pct($failed, $callTotal),
                'otherPct' => $pct($other, $callTotal),
                'avgDuration' => Desk::duration($avgDuration ?: null),
                'durationDelta' => $avgDuration && $yestAvg ? Desk::delta($avgDuration, $yestAvg) : null,
            ],
            'months' => array_map(fn ($m) => Carbon::create($year, $m, 1)->format('M'), range(1, 12)),
            'monthly' => $cumulative,
            'monthlyTarget' => array_fill(0, 12, $target),
            'monthlyThrough' => $through,
            'activity' => $activity,
            'counsellors' => $counsellors,
            'overdue' => $overdue->map(function (FollowUp $item) use ($wa) {
                $person = $this->person($item->lead->name ?? 'Unknown');
                $agent = $this->person($item->counsellor->name ?? 'Unassigned');

                return [
                    'id' => $item->id,
                    'leadId' => $item->leadId,
                    'name' => $person['name'],
                    'initials' => $person['initials'],
                    'toneBg' => $person['bg'],
                    'toneFg' => $person['fg'],
                    'phone' => $item->lead->phone ?? '—',
                    'whatsapp' => $item->leadId && $wa->has($item->leadId),
                    'reason' => $item->reason,
                    'due' => Desk::dueLabel($item->dueAt),
                    'assigned' => $agent['name'],
                    'assignedInitials' => $agent['initials'],
                    'assignedBg' => $agent['bg'],
                    'assignedFg' => $agent['fg'],
                    'url' => '/employee/leads/'.$item->leadId,
                ];
            })->values(),
            'activities' => $recentActivity,
            'year' => $year,
        ];
    }

    private function callStatusLabel(string $status): string
    {
        return match ($status) {
            'IN_PROGRESS' => 'Speaking',
            'RINGING' => 'Ringing',
            'QUEUED' => 'Queued',
            'COMPLETED' => 'Connected',
            'NO_ANSWER' => 'No Answer',
            'BUSY' => 'Busy',
            'FAILED' => 'Failed',
            default => str_replace('_', ' ', $status),
        };
    }

    private function person(?string $name): array
    {
        $clean = Desk::englishName(trim((string) $name) ?: 'Unknown') ?: 'Unknown';
        $parts = preg_split('/\s+/', $clean) ?: [];
        $initials = strtoupper(mb_substr((string) ($parts[0] ?? '?'), 0, 1).mb_substr((string) ($parts[1] ?? ''), 0, 1));
        $tones = ['#dbeafe|#1d4ed8', '#dcfce7|#15803d', '#ede9fe|#6d28d9', '#fce7f3|#be185d', '#ffedd5|#c2410c', '#e0f2fe|#0369a1'];
        $pair = $tones[abs(crc32($clean)) % count($tones)];
        [$bg, $fg] = explode('|', $pair);

        return ['name' => $clean, 'initials' => $initials, 'bg' => $bg, 'fg' => $fg];
    }

    private function activityRow(string $kind, string $event, string $details, ?string $student, ?string $phone, ?string $by, mixed $at, string $url): array
    {
        $when = $at ? Carbon::parse($at) : null;

        return [
            'kind' => $kind,
            'event' => $event,
            'details' => $details,
            'student' => Desk::englishName($student) ?: 'Unknown',
            'phone' => $phone ?: '—',
            'by' => Desk::englishName($by) ?: 'Priya Mohanty',
            'time' => $when ? $when->timezone('Asia/Kolkata')->format('h:i A') : '—',
            'ago' => Desk::ago($when),
            'url' => $url,
            'sort' => $when?->timestamp ?? 0,
        ];
    }
}
