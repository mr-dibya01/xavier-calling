<?php

namespace App\Http\Controllers;

use App\Models\Call;
use App\Models\DialJob;
use App\Models\MovoiceCall;
use App\Services\Flow;
use App\Services\FollowUpSchedule;
use App\Support\Desk;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CounsellorController extends Controller
{
    public function index(Request $request)
    {
        $request->validate(['q' => 'nullable|string|max:100', 'student' => 'nullable|string', 'view' => 'nullable|string']);
        $user = $request->user();
        $now = now(FollowUpSchedule::ZONE);
        $end = $now->copy()->endOfDay()->utc();
        $start = $now->copy()->startOfDay()->utc();
        $calls = $user->canAccess('desk.calls');
        $tasks = $user->canAccess('desk.followups');
        $visits = $user->canAccess('desk.visits');
        $chat = $user->canAccess('desk.messages');
        $base = $user->scopeLeads()->where('isTest', false);
        $active = (clone $base)->active()->where('status', '!=', 'ENROLLED');
        $pending = fn ($q) => $q->whereIn('status', \App\Models\FollowUp::ACTIVE_STATUSES);
        $queues = ['queue' => ['Call queue', 'phone-out', (clone $active)->where('consent', true)]];
        if ($tasks) {
            $queues['due'] = ['Due by today', 'clock', (clone $active)->whereHas('followUps', fn ($q) => $pending($q)->where('dueAt', '<=', $end))];
            $queues['later'] = ['Upcoming', 'calendar', (clone $active)->whereHas('followUps', fn ($q) => $pending($q)->where('dueAt', '>', $end))];
        }
        $queues['hot'] = ['Hot leads', 'pulse', (clone $active)->where('score', 'HOT')];
        if ($calls) {
            $queues['called'] = ['Called today', 'phone', (clone $base)->whereHas('calls', fn ($q) => $q->where('counsellorId', $user->counsellorId)->whereBetween('startedAt', [$start, $end]))];
        }
        if ($visits) {
            $queues['visits'] = ['Campus visits', 'pin', (clone $base)->whereHas('visits', fn ($q) => $q->whereIn('status', ['BOOKED', 'REQUESTED']))];
        }
        $queues['all'] = ['All students', 'users', $base];
        $filter = $request->query('view') ?: 'queue';
        abort_unless(isset($queues[$filter]), 404);
        $query = clone $queues[$filter][2];
        $search = trim((string) $request->query('q'));
        if ($search !== '') {
            $query->where(fn ($q) => $q->where('name', 'like', "%$search%")->orWhere('phone', 'like', "%$search%")->orWhere('courseInterest', 'like', "%$search%"));
        }
        if ($tasks) {
            $query->withMin(['followUps as next_due' => fn ($q) => $pending($q)->when($filter === 'later', fn ($f) => $f->where('dueAt', '>', $end))], 'dueAt')
                ->orderByRaw('CASE WHEN next_due IS NULL THEN 1 WHEN next_due <= ? THEN 0 ELSE 2 END', [$end])->orderBy('next_due');
        }
        $rows = $query->orderByRaw("CASE WHEN score = 'HOT' THEN 0 ELSE 1 END")->orderByDesc('updatedAt')->orderBy('id')->paginate(15)->appends($request->only('view', 'q'));
        $lead = $request->filled('student') ? (clone $base)->findOrFail($request->query('student')) : $rows->first();
        $ai = null;
        if ($lead) {
            $lead->load(['notes' => fn ($q) => $q->whereNotNull('authorId')->latest('createdAt')->limit(15)]);
            if ($tasks) {
                $lead->load(['followUps' => fn ($q) => $pending($q)->orderBy('dueAt')]);
            }
            if ($visits) {
                $lead->load(['visits' => fn ($q) => $q->latest('scheduledAt')->limit(5)]);
            }
            if ($calls) {
                $lead->load(['calls' => fn ($q) => $q->latest('startedAt')->limit(15)]);
                $ai = MovoiceCall::history($lead->id);
            }
            if ($chat) {
                $lead->load(['messages' => fn ($q) => $q->where('toPhone', $lead->phone)->where('template', '!=', 'hot-alert')->latest('createdAt')->limit(10)]);
            }
        }

        return view('connect', compact('user', 'now', 'queues', 'filter', 'rows', 'lead', 'search', 'calls', 'tasks', 'visits', 'chat', 'ai'));
    }

    public function logCall(Request $request, string $id)
    {
        $user = $request->user();
        $data = $request->validate([
            'outcome' => 'required|in:INTERESTED,NOT_INTERESTED,CALLBACK,NO_ANSWER,BUSY,WRONG_NUMBER,INCOMPLETE',
            'summary' => 'nullable|string|max:1000',
            'dueAt' => 'required_if:outcome,CALLBACK|nullable|date_format:Y-m-d\TH:i',
        ]);
        DB::transaction(function () use ($data, $user, $id) {
            $lead = $user->scopeLeads()->lockForUpdate()->findOrFail($id);
            abort_unless(FollowUpSchedule::eligible($lead), 403);
            $result = $data['outcome'];
            if ($result === 'CALLBACK') {
                abort_unless($user->canAccess('desk.followups'), 403);
                if (FollowUpSchedule::slot($data['dueAt'], false)->isPast()) {
                    throw ValidationException::withMessages(['dueAt' => 'Choose a future callback time in IST.']);
                }
                FollowUpSchedule::save($lead, $data['dueAt'], mb_substr($data['summary'] ?? 'Requested a callback', 0, 240), false);
                $lead->update(['status' => 'FOLLOW_UP']);
            } elseif ($result === 'INTERESTED') {
                Flow::markInterested($lead);
            } elseif ($result === 'NOT_INTERESTED') {
                Flow::markNotInterested($lead);
            } elseif ($result === 'WRONG_NUMBER') {
                $lead->update(['consent' => false, 'callbackOk' => false]);
                DialJob::where('leadId', $id)->where('status', 'PENDING')
                    ->update(['status' => 'CANCELLED', 'lastError' => 'Wrong number reported']);
                $lead->messages()->where('toPhone', $lead->phone)->where('status', 'QUEUED')
                    ->update(['status' => 'SKIPPED', 'lastError' => 'Wrong number reported']);
            }
            Call::create([
                'id' => Desk::id(), 'leadId' => $id, 'counsellorId' => $user->counsellorId,
                'direction' => 'OUTBOUND', 'toNumber' => $lead->phone,
                'status' => in_array($result, ['NO_ANSWER', 'BUSY']) ? $result : 'COMPLETED',
                'outcome' => $result === 'BUSY' ? null : $result,
                'summary' => $data['summary'] ?? null, 'startedAt' => now(), 'endedAt' => now(), 'createdAt' => now(),
            ]);
        });

        return back()->with('status', 'Call logged.'.($data['outcome'] === 'CALLBACK' ? ' Personal reminder scheduled.' : ''));
    }
}
