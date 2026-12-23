<?php

namespace App\Http\Controllers;

use App\Models\Call;
use App\Models\CampusVisit;
use App\Models\Counsellor;
use App\Models\Course;
use App\Models\DialJob;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\Note;
use App\Models\Setting;
use App\Models\WhatsAppMessage;

use App\Services\Flow;
use App\Services\FollowUpSchedule;
use App\Services\Intake;
use App\Services\WhatsApp;
use App\Support\Desk;
use App\Support\VoiceGrant;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

class EmployeeController extends Controller
{
    public function tasks(Request $request)
    {
        $user = $request->user();
        $nowIst = Carbon::now('Asia/Kolkata');
        $start = $nowIst->copy()->startOfDay()->utc();
        $end = $nowIst->copy()->endOfDay()->utc();
        $now = Carbon::now();
        $leadIds = $user->scopeLeads()->pluck('id');

        $pending = FollowUp::query()->with(['lead', 'counsellor'])->whereIn('leadId', $leadIds)->open()->get();
        $overdue = $pending->filter(fn (FollowUp $item) => $item->isOverdue($now))->sortBy('dueAt')->values();
        $rest = $pending->reject(fn (FollowUp $item) => $item->isOverdue($now))->sortBy('dueAt')->values();
        $dueTodayCount = $pending->filter(fn (FollowUp $item) => ! $item->isOverdue($now) && $item->dueAt && $item->dueAt->between($start, $end))->count();
        $doneToday = FollowUp::query()->whereIn('leadId', $leadIds)->where('status', FollowUp::STATUS_DONE)->whereBetween('completedAt', [$start, $end])->count();

        $visitsToday = CampusVisit::query()->with('lead')
            ->whereIn('leadId', $leadIds)
            ->whereIn('status', ['REQUESTED', 'BOOKED'])
            ->whereBetween('scheduledAt', [$start, $end])
            ->orderBy('scheduledAt')
            ->get();
        $visitsScheduled = CampusVisit::query()->whereIn('leadId', $leadIds)->whereBetween('scheduledAt', [$start, $end])->count();
        $visitsDone = CampusVisit::query()->whereIn('leadId', $leadIds)->whereBetween('scheduledAt', [$start, $end])->whereNotIn('status', ['REQUESTED', 'BOOKED'])->count();

        $callsToday = Call::query()->visibleTo($user)->whereBetween('startedAt', [$start, $end]);
        $callsTotal = (clone $callsToday)->count();
        $callsDone = (clone $callsToday)->where('status', 'COMPLETED')->count();

        $calendar = collect();
        foreach ($pending as $item) {
            if ($item->dueAt && $item->dueAt->between($start, $end)) {
                $calendar->push(['at' => $item->dueAt, 'title' => $item->reason, 'who' => $item->lead->name ?? 'Student', 'kind' => 'follow']);
            }
        }
        foreach ($visitsToday as $visit) {
            $calendar->push(['at' => $visit->scheduledAt, 'title' => 'Campus visit', 'who' => $visit->lead->name ?? 'Student', 'kind' => 'visit']);
        }

        return view('employee.tasks', [
            'nowIst' => $nowIst,
            'tasks' => $overdue->concat($rest),
            'overdueCount' => $overdue->count(),
            'dueTodayCount' => $dueTodayCount,
            'visitCount' => $visitsToday->count(),
            'doneToday' => $doneToday,
            'callsDone' => $callsDone,
            'callsTotal' => $callsTotal,
            'followTotal' => $dueTodayCount + $doneToday,
            'visitsDone' => $visitsDone,
            'visitsScheduled' => $visitsScheduled,
            'calendar' => $calendar->sortBy(fn (array $row) => $row['at']?->getTimestamp() ?? 0)->values(),
        ]);
    }

    public function leads(Request $request)
    {
        $filters = $this->leadFilters($request);
        $scope = $request->user()->scopeLeads();
        $nowIst = Carbon::now('Asia/Kolkata');
        $weekStart = $nowIst->copy()->startOfWeek()->utc();
        $lastWeekStart = $weekStart->copy()->subWeek();
        $todayStart = $nowIst->copy()->startOfDay()->utc();
        $yesterdayStart = $todayStart->copy()->subDay();

        $total = (clone $scope)->count();
        $createdThis = (clone $scope)->where('createdAt', '>=', $weekStart)->count();
        $createdLast = (clone $scope)->where('createdAt', '>=', $lastWeekStart)->where('createdAt', '<', $weekStart)->count();
        $newToday = (clone $scope)->where('createdAt', '>=', $todayStart)->count();
        $newYesterday = (clone $scope)->where('createdAt', '>=', $yesterdayStart)->where('createdAt', '<', $todayStart)->count();
        $hotThis = (clone $scope)->where('score', 'HOT')->where('createdAt', '>=', $weekStart)->count();
        $warmThis = (clone $scope)->where('score', 'WARM')->where('createdAt', '>=', $weekStart)->count();
        $warmLast = (clone $scope)->where('score', 'WARM')->where('createdAt', '>=', $lastWeekStart)->where('createdAt', '<', $weekStart)->count();
        $convertedThis = (clone $scope)->where('status', 'ENROLLED')->where('updatedAt', '>=', $weekStart)->count();

        $leadIds = (clone $scope)->pluck('id');
        $followDue = FollowUp::query()->whereIn('leadId', $leadIds)->where('status', 'PENDING')->count();
        $followOverdue = FollowUp::query()->whereIn('leadId', $leadIds)->where('status', 'PENDING')->where('dueAt', '<', Carbon::now())->count();

        $countQuery = $this->leadQuery($request, false)->reorder();
        $statusCounts = $countQuery->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        $courses = Course::query()->orderBy('name')->pluck('name');
        if ($courses->isEmpty()) {
            $courses = collect(['BHM', 'Diploma']);
        }
        $courses = $courses->merge((clone $scope)->whereNotNull('courseInterest')->distinct()->pluck('courseInterest'))->filter()->unique()->sort()->values();
        $sources = (clone $scope)->whereNotNull('source')->distinct()->orderBy('source')->pluck('source')->filter()->values();
        $cities = (clone $scope)->whereNotNull('city')->distinct()->orderBy('city')->pluck('city')->filter()->values();

        return view('employee.leads', [
            'useMovoice' => \App\Services\Movoice::ready() && \Illuminate\Support\Facades\Schema::hasTable('movoice_calls'),
            'leads' => $this->leadQuery($request)->paginate($filters['per'])->withQueryString(),
            'filters' => $filters,
            'statusCounts' => $statusCounts,
            'courses' => $courses,
            'sources' => $sources,
            'cities' => $cities,
            'counsellors' => Counsellor::query()->orderBy('name')->get(['id', 'name']),
            'cards' => [
                ['label' => 'Total Leads', 'value' => $total, 'hint' => $this->trendHint($createdThis, $createdLast, 'this week'), 'tone' => 'blue', 'icon' => 'users'],
                ['label' => 'New Leads', 'value' => (clone $scope)->where('status', 'NEW')->count(), 'hint' => $this->trendHint($newToday, $newYesterday, 'today'), 'tone' => 'sky', 'icon' => 'user'],
                ['label' => 'Hot Leads', 'value' => (clone $scope)->where('score', 'HOT')->count(), 'hint' => $hotThis > 0 ? ['text' => '+'.$hotThis.' this week', 'tone' => 'up'] : ['text' => 'none this week', 'tone' => 'flat'], 'tone' => 'rose', 'icon' => 'flame'],
                ['label' => 'Warm Leads', 'value' => (clone $scope)->where('score', 'WARM')->count(), 'hint' => $this->trendHint($warmThis, $warmLast, 'this week'), 'tone' => 'amber', 'icon' => 'sun'],
                ['label' => 'Follow-up Due', 'value' => $followDue, 'hint' => ['text' => $followOverdue.' overdue', 'tone' => $followOverdue > 0 ? 'down' : 'flat'], 'tone' => 'orange', 'icon' => 'clock'],
                ['label' => 'Converted', 'value' => (clone $scope)->where('status', 'ENROLLED')->count(), 'hint' => $convertedThis > 0 ? ['text' => '+'.$convertedThis.' this week', 'tone' => 'up'] : ['text' => 'none this week', 'tone' => 'flat'], 'tone' => 'green', 'icon' => 'cap'],
            ],
        ]);
    }

    public function exportLeads(Request $request)
    {
        $leads = $this->leadQuery($request)->get();

        return response()->streamDownload(function () use ($leads) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['name', 'phone', 'city', 'course', 'source', 'score', 'status', 'owner', 'updated']);
            foreach ($leads as $lead) {
                fputcsv($out, [
                    $this->csvCell($lead->name),
                    $this->csvCell($lead->phone),
                    $this->csvCell($lead->city),
                    $this->csvCell($lead->courseInterest),
                    $this->csvCell($lead->source),
                    $this->csvCell($lead->score),
                    $this->csvCell($lead->status),
                    $this->csvCell($lead->owner->name ?? ''),
                    $lead->updatedAt?->copy()->timezone('Asia/Kolkata')->format('d M Y h:i A'),
                ]);
            }
            fclose($out);
        }, 'leads.csv', ['Content-Type' => 'text/csv']);
    }

    public function importLeads(Request $request)
    {
        $request->validate(['file' => ['required', 'file', 'mimes:csv,txt', 'max:2048']]);
        $handle = fopen($request->file('file')->getRealPath(), 'r');
        if ($handle === false) {
            return back()->withErrors(['file' => 'That file could not be read.']);
        }
        $header = fgetcsv($handle) ?: [];
        $keys = array_map(fn ($cell) => strtolower(trim((string) $cell)), $header);
        $map = array_flip($keys);
        $named = isset($map['name']) && isset($map['phone']);
        if (! $named) {
            rewind($handle);
        }
        $user = $request->user();
        $ownerId = $user->isAdmin() ? Intake::ownerId() : ($user->counsellorId ?: Intake::ownerId());
        $added = 0;
        $skipped = 0;
        $rows = 0;
        while (($row = fgetcsv($handle)) !== false && $rows < 500) {
            $rows++;
            $pick = function (string $key, int $index) use ($named, $map, $row): string {
                if ($named && isset($map[$key])) {
                    return trim((string) ($row[$map[$key]] ?? ''));
                }

                return trim((string) ($row[$index] ?? ''));
            };
            $name = $pick('name', 0);
            $phone = $pick('phone', 1);
            if ($name === '' || $phone === '') {
                continue;
            }
            $consent = in_array(strtolower($pick('consent', 5)), ['1', 'yes', 'true'], true);
            $result = Intake::receive([
                'name' => $name,
                'phone' => $phone,
                'city' => $pick('city', 2) ?: null,
                'course' => $pick('course', 3) ?: null,
                'source' => $pick('source', 4) ?: 'import',
                'language' => 'AUTO',
                'consent' => $consent,
                'ownerId' => $ownerId,
            ]);
            if (! $result['ok'] || ! $result['created']) {
                $skipped++;
                continue;
            }
            $added++;
        }
        fclose($handle);

        return redirect('/employee/leads')->with('status', $added.' lead(s) added. '.$skipped.' already on the desk.');
    }

    public function history(Request $request)
    {
        $filters = $this->historyFilters($request);
        $base = $request->user()->scopeLeads()->history();
        $notInterested = (clone $base)->where('status', 'NOT_INTERESTED')->count();
        $closed = (clone $base)->where('status', 'CLOSED')->count();

        return view('employee.history', [
            'leads' => $this->historyQuery($request)->paginate($filters['per'])->withQueryString(),
            'filters' => $filters,
            'cards' => [
                ['label' => 'Closed files', 'value' => $notInterested + $closed, 'hint' => 'Not interested or closed', 'tone' => 'blue', 'status' => '', 'icon' => 'archive'],
                ['label' => 'Not interested', 'value' => $notInterested, 'hint' => 'Said no', 'tone' => 'rose', 'status' => 'NOT_INTERESTED', 'icon' => 'flag'],
                ['label' => 'Closed', 'value' => $closed, 'hint' => 'File closed', 'tone' => 'slate', 'status' => 'CLOSED', 'icon' => 'check'],
            ],
        ]);
    }

    public function exportHistory(Request $request)
    {
        $leads = $this->historyQuery($request)->get();

        return response()->streamDownload(function () use ($leads) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['name', 'phone', 'city', 'course', 'score', 'status', 'owner']);
            foreach ($leads as $lead) {
                fputcsv($out, [
                    $this->csvCell($lead->name),
                    $this->csvCell($lead->phone),
                    $this->csvCell($lead->city),
                    $this->csvCell($lead->courseInterest),
                    $this->csvCell($lead->score),
                    $this->csvCell($lead->status),
                    $this->csvCell($lead->owner->name ?? ''),
                ]);
            }
            fclose($out);
        }, 'closed-files.csv', ['Content-Type' => 'text/csv']);
    }

    public function storeLead(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:20'],
            'city' => ['nullable', 'string', 'max:80'],
            'courseInterest' => ['nullable', 'string', 'max:120'],
            'language' => ['required', 'in:OR,HI,EN,AUTO'],
            'source' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:160'],
            'stream' => ['nullable', 'string', 'max:80'],
            'percentage' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'intakeYear' => ['nullable', 'string', 'max:40'],
            'parentPhone' => ['nullable', 'string', 'max:20'],
            'bestTime' => ['nullable', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        $user = $request->user();
        $result = Intake::receive([
            'name' => $data['name'],
            'phone' => $data['phone'],
            'city' => $data['city'] ?: null,
            'course' => $data['courseInterest'] ?: null,
            'language' => $data['language'],
            'source' => $data['source'] ?: 'walk-in',
            'consent' => $request->boolean('consent'),
            'ownerId' => $user->isAdmin() ? Intake::ownerId() : ($user->counsellorId ?: Intake::ownerId()),
        ]);
        if (! $result['ok']) {
            return back()->withErrors(['phone' => $result['error']])->withInput();
        }
        if (! $result['created']) {
            return back()->withErrors(['phone' => 'That phone is already on the desk.'])->withInput();
        }
        $lead = $result['lead'];
        $lead->update([
            'email' => $data['email'] ?: null,
            'stream' => $data['stream'] ?: null,
            'percentage' => isset($data['percentage']) && $data['percentage'] !== '' ? $data['percentage'] : null,
            'intakeYear' => $data['intakeYear'] ?: $lead->intakeYear,
            'parentPhone' => $data['parentPhone'] ?: null,
            'bestTime' => $data['bestTime'] ?: null,
        ]);
        if (! empty($data['notes'])) {
            Note::query()->create([
                'id' => Desk::id(),
                'leadId' => $lead->id,
                'authorId' => $user->id,
                'body' => $data['notes'],
                'createdAt' => Carbon::now(),
            ]);
        }
        $next = $request->filled('another') ? '/employee/leads#add-lead' : '/employee/leads';

        return redirect($next)->with('status', 'Lead saved.');
    }

    public function showLead(Request $request, string $id)
    {
        $followRelations = array_values(array_filter([
            'counsellor',
            FollowUp::hasCol('parentFollowUpId') ? 'parent' : null,
            FollowUp::hasCol('rescheduledToId') ? 'rescheduledTo' : null,
            FollowUp::hasCol('createdById') ? 'createdBy' : null,
            FollowUp::hasCol('updatedById') ? 'updatedBy' : null,
        ]));
        $lead = $request->user()->scopeLeads()->with([
            'owner',
            'visits',
            'followUps' => fn ($q) => $q->with($followRelations)->orderByDesc('dueAt'),
            'calls' => fn ($q) => $q->with(['turns' => fn ($turns) => $turns->orderBy('createdAt')])->orderByDesc('startedAt'),
        ])->findOrFail($id);
        $notes = Note::query()->with('author')->where('leadId', $lead->id)->orderByDesc('createdAt')->get()
            ->reject(fn (Note $note) => str_starts_with((string) $note->body, 'Call enquiry'))
            ->values();
        $messages = WhatsAppMessage::query()->where('leadId', $lead->id)->orderBy('createdAt')->get();
        $labels = [
            'welcome' => ['Welcome', 'Personal greeting'],
            'brochure' => ['Brochure', 'Courses and campus'],
            'placement-video' => ['Placement video', 'Career stories'],
            'fee-overview' => ['Fee note', 'Not a payment'],
        ];
        $statusLabel = ['QUEUED' => 'Queued', 'SENT' => 'Sent', 'FAILED' => 'Failed', 'SKIPPED' => 'Skipped'];
        $tone = function (string $status): string {
            return match ($status) {
                'Sent', 'Done' => 'ok',
                'Queued', 'Will call', 'Ringing' => 'wait',
                'Failed', 'Did not connect' => 'bad',
                default => 'idle',
            };
        };
        $minute0 = collect($labels)->map(function (array $meta, string $template) use ($messages, $statusLabel, $tone) {
            $row = $messages->where('template', $template)->last();
            $status = $row ? ($statusLabel[$row->status] ?? $row->status) : 'Not sent';

            return [
                'label' => $meta[0],
                'hint' => $meta[1],
                'status' => $status,
                'tone' => $tone($status),
            ];
        })->values();
        $firstFollow = $lead->followUps->first(fn ($follow) => $follow->reason === 'First response call');
        $job = $firstFollow
            ? DialJob::query()->where('followUpId', $firstFollow->id)->orderByDesc('createdAt')->first()
            : null;
        $dialLabel = [
            'PENDING' => 'Will call',
            'DIALING' => 'Ringing',
            'DONE' => 'Done',
            'FAILED' => 'Did not connect',
            'CANCELLED' => 'Cancelled',
        ];
        $dialStatus = $job ? ($dialLabel[$job->status] ?? $job->status) : 'Not started';

        return view('employee.lead', [
            'movoiceCalls' => \App\Models\MovoiceCall::history($lead->id),
            'lead' => $lead,
            'notes' => $notes,
            'counsellors' => $request->user()->isAdmin() ? Counsellor::query()->orderBy('name')->get() : collect(),
            'leadContextPreview' => FollowUpSchedule::buildPreviousContext($lead),
            'minute0' => $minute0,
            'firstDial' => [
                'label' => $dialStatus,
                'tone' => $tone($dialStatus),
                'error' => $job && $job->status === 'FAILED' && filled($job->lastError) ? Desk::dialNote($job->lastError) : null,
            ],
        ]);
    }

    public function updateLead(Request $request, string $id)
    {
        $lead = $request->user()->scopeLeads()->findOrFail($id);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:20'],
            'email' => ['nullable', 'string', 'max:160'],
            'city' => ['nullable', 'string', 'max:80'],
            'stream' => ['nullable', 'string', 'max:80'],
            'percentage' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'courseInterest' => ['nullable', 'string', 'max:120'],
            'entranceExam' => ['nullable', 'string', 'max:80'],
            'intakeYear' => ['nullable', 'string', 'max:40'],
            'parentPhone' => ['nullable', 'string', 'max:20'],
            'bestTime' => ['nullable', 'string', 'max:80'],
            'studyLevel' => ['nullable', 'string', 'max:80'],
            'parentDecision' => ['nullable', 'string', 'max:80'],
            'budgetComfort' => ['nullable', 'string', 'max:80'],
            'interested' => ['nullable', 'in:1,0'],
            'language' => ['required', 'in:OR,HI,EN,AUTO'],
            'source' => ['required', 'string', 'max:40'],
            'status' => ['required', 'in:NEW,CONTACTED,INTERESTED,NOT_INTERESTED,FOLLOW_UP,TRANSFERRED,ENROLLED,CLOSED'],
            'score' => ['required', 'in:UNQUALIFIED,HOT,WARM,COLD'],
            'ownerId' => ['nullable', 'string'],
        ]);
        $phone = Intake::phone($data['phone']);
        if (! $phone) {
            return back()->withErrors(['phone' => 'Enter a valid mobile number.'])->withInput();
        }
        if (Lead::query()->where('phone', $phone)->where('id', '!=', $lead->id)->exists()) {
            return back()->withErrors(['phone' => 'That phone is already on the desk.'])->withInput();
        }
        $row = [
            'name' => $data['name'],
            'phone' => $phone,
            'email' => $data['email'] ?: null,
            'city' => $data['city'] ?: null,
            'stream' => $data['stream'] ?: null,
            'percentage' => $data['percentage'] !== null && $data['percentage'] !== '' ? $data['percentage'] : null,
            'appearing' => $request->boolean('appearing'),
            'courseInterest' => $data['courseInterest'] ?: null,
            'entranceExam' => $data['entranceExam'] ?: null,
            'intakeYear' => $data['intakeYear'] ?: null,
            'parentPhone' => $data['parentPhone'] ?: null,
            'bestTime' => $data['bestTime'] ?: null,
            'studyLevel' => $data['studyLevel'] ?: null,
            'parentDecision' => $data['parentDecision'] ?: null,
            'budgetComfort' => $data['budgetComfort'] ?: null,
            'interested' => $request->filled('interested') ? $request->input('interested') === '1' : null,
            'language' => $data['language'],
            'source' => $data['source'],
            'consent' => $request->boolean('consent'),
            'status' => $data['status'],
            'score' => $data['score'],
        ];
        if ($request->user()->isAdmin()) {
            $ownerId = $data['ownerId'] ?? null;
            if ($ownerId) {
                Counsellor::query()->findOrFail($ownerId);
            }
            $row['ownerId'] = $ownerId ?: null;
        }
        $lead->update($row);
        WhatsApp::syncLeadPhones($lead->id);

        return back()->with('status', 'Lead saved.');
    }

    public function assignLead(Request $request, string $id)
    {
        abort_unless($request->user()->isAdmin(), 403);
        $lead = $request->user()->scopeLeads()->findOrFail($id);
        $data = $request->validate([
            'ownerId' => ['nullable', 'string', 'max:64'],
        ]);
        $ownerId = trim((string) ($data['ownerId'] ?? ''));
        $ownerName = 'Unassigned';
        if ($ownerId !== '') {
            $counsellor = Counsellor::query()->findOrFail($ownerId);
            $ownerName = $counsellor->name;
        }
        $lead->update([
            'ownerId' => $ownerId !== '' ? $ownerId : null,
            'updatedAt' => Carbon::now(),
        ]);

        return back()->with('status', $ownerId !== '' ? "Assigned to {$ownerName}." : 'Lead unassigned.');
    }

    public function assignLeads(Request $request)
    {
        abort_unless($request->user()->isAdmin(), 403);
        $data = $request->validate([
            'leadIds' => ['required', 'array', 'min:1'],
            'leadIds.*' => ['required', 'string', 'max:64'],
            'ownerId' => ['nullable', 'string', 'max:64'],
        ]);
        $ownerId = trim((string) ($data['ownerId'] ?? ''));
        $ownerName = 'Unassigned';
        if ($ownerId !== '') {
            $counsellor = Counsellor::query()->findOrFail($ownerId);
            $ownerName = $counsellor->name;
        }
        $count = $request->user()->scopeLeads()
            ->whereIn('id', $data['leadIds'])
            ->update([
                'ownerId' => $ownerId !== '' ? $ownerId : null,
                'updatedAt' => Carbon::now(),
            ]);

        return back()->with('status', $ownerId !== '' ? "Assigned {$count} lead(s) to {$ownerName}." : "Unassigned {$count} lead(s).");
    }

    public function destroyLead(Request $request, string $id)
    {
        $lead = $request->user()->scopeLeads()->findOrFail($id);
        Call::query()->where('leadId', $lead->id)->update(['leadId' => null]);
        DialJob::query()->where('leadId', $lead->id)->delete();
        Note::query()->where('leadId', $lead->id)->delete();
        FollowUp::query()->where('leadId', $lead->id)->delete();
        CampusVisit::query()->where('leadId', $lead->id)->delete();
        WhatsAppMessage::query()->where('leadId', $lead->id)->delete();
        $lead->delete();

        return redirect('/employee/leads')->with('status', 'Lead deleted.');
    }

    public function addNote(Request $request, string $id)
    {
        $lead = $request->user()->scopeLeads()->findOrFail($id);
        $data = $request->validate(['body' => ['required', 'string', 'max:4000']]);
        Note::query()->create([
            'id' => Desk::id(),
            'leadId' => $lead->id,
            'authorId' => $request->user()->id,
            'body' => $data['body'],
            'createdAt' => Carbon::now(),
        ]);

        return back()->with('status', 'Note saved.');
    }

    public function updateNote(Request $request, string $id, string $noteId)
    {
        $lead = $request->user()->scopeLeads()->findOrFail($id);
        $data = $request->validate(['body' => ['required', 'string', 'max:4000']]);
        $note = Note::query()->where('leadId', $lead->id)->findOrFail($noteId);
        $note->update(['body' => $data['body']]);

        return back()->with('status', 'Note updated.');
    }

    public function destroyNote(Request $request, string $id, string $noteId)
    {
        $lead = $request->user()->scopeLeads()->findOrFail($id);
        Note::query()->where('leadId', $lead->id)->whereKey($noteId)->delete();

        return back()->with('status', 'Note deleted.');
    }

    public function placeCall(Request $request, string $id)
    {
        $lead = $request->user()->scopeLeads()->findOrFail($id);
        try {
            $grant = VoiceGrant::sign('dial', $request->user()->id, $lead->id, 60);
        } catch (\Throwable) {
            return back()->withErrors(['dial' => 'Voice server is not configured.']);
        }
        try {
            $response = Http::withToken($grant)
                ->timeout(20)
                ->acceptJson()
                ->post(rtrim((string) config('services.voice.internal_url'), '/').'/dial', [
                    'leadId' => $lead->id,
                ]);
        } catch (\Throwable) {
            return back()->withErrors(['dial' => 'Voice server is not reachable.']);
        }
        if (! $response->successful()) {
            return back()->withErrors(['dial' => $response->json('error') ?: 'The call could not be placed.']);
        }

        return back()->with('status', 'Call started.');
    }

    public function followUps(Request $request)
    {
        return view('employee.followups', $this->followPack($request));
    }

    public function exportFollowUps(Request $request)
    {
        $rows = $this->followPack($request)['rows'];

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['name', 'phone', 'city', 'course', 'status', 'due', 'reason', 'note', 'previous_context', 'resolution_note', 'owner', 'type']);
            foreach ($rows as $row) {
                fputcsv($out, [
                    $this->csvCell($row->name),
                    $this->csvCell($row->phone),
                    $this->csvCell($row->city),
                    $this->csvCell($row->course),
                    $this->csvCell($row->effectiveStatus),
                    $row->due?->copy()->timezone('Asia/Kolkata')->format('d M Y h:i A'),
                    $this->csvCell($row->reason),
                    $this->csvCell($row->note),
                    $this->csvCell($row->previousContext),
                    $this->csvCell($row->resolutionNote),
                    $this->csvCell($row->owner),
                    $this->csvCell($row->kind),
                ]);
            }
            fclose($out);
        }, 'follow-ups.csv', ['Content-Type' => 'text/csv']);
    }

    public function storeFollowUp(Request $request)
    {
        $data = $request->validate([
            'leadId' => ['required', 'string'],
            'reason' => ['required', 'string', 'min:2', 'max:240'],
            'dueAt' => ['required', 'date'],
            'dueTime' => ['nullable', 'date_format:H:i'],
            'note' => ['nullable', 'string', 'max:2000'],
            'previousContext' => ['nullable', 'string', 'max:2000'],
            'counsellorId' => ['nullable', 'string'],
        ]);
        $user = $request->user();
        $lead = $user->scopeLeads()->findOrFail($data['leadId']);
        $when = FollowUpSchedule::parseWhen($data['dueAt'], $data['dueTime'] ?? null);
        $auto = $request->boolean('autoCall', true);
        if (! $auto) {
            $parsed = FollowUpSchedule::slot($when, false);
            if ($parsed->lt(now()->subMinutes(2))) {
                return back()->withErrors(['dueAt' => 'Choose a valid current or future callback date and time in IST.'])->withInput();
            }
        }
        $meta = [
            'note' => $data['note'] ?? null,
            'userId' => $user->id,
            'counsellorId' => $this->resolveFollowUpOwner($user, $lead->ownerId, $data['counsellorId'] ?? null),
        ];
        if ($request->filled('previousContext')) {
            $meta['previousContext'] = $data['previousContext'];
        }
        $follow = FollowUpSchedule::save($lead, $when, $data['reason'], $auto, null, $meta);

        return $this->scheduleResponse($follow);
    }

    private function resolveFollowUpOwner($user, ?string $fallbackCounsellorId, ?string $requestedCounsellorId): ?string
    {
        if (! $user->isAdmin()) {
            return $fallbackCounsellorId ?: $user->counsellorId;
        }
        $clean = trim((string) $requestedCounsellorId);
        if ($clean === '') {
            return $fallbackCounsellorId;
        }
        abort_unless(Counsellor::query()->whereKey($clean)->exists(), 422, 'Invalid counsellor selected.');

        return $clean;
    }

    private function scheduleResponse(FollowUp $follow, string $prefix = 'Saved for ')
    {
        return back()->with('status', $prefix.Desk::ist($follow->dueAt).' · '.FollowUpSchedule::summary($follow));
    }

    private function ownedFollowUp(Request $request, string $id): FollowUp
    {
        return FollowUp::whereIn('leadId', $request->user()->scopeLeads()->select('id'))->findOrFail($id);
    }

    public function completeFollowUp(Request $request, string $id)
    {
        $follow = $this->ownedFollowUp($request, $id);
        $data = $request->validate([
            'resolutionNote' => ['nullable', 'string', 'max:2000'],
            'note' => ['nullable', 'string', 'max:2000'],
            'scheduleNext' => ['nullable', 'boolean'],
            'nextDueAt' => ['required_if:scheduleNext,1', 'nullable', 'date'],
            'nextDueTime' => ['nullable', 'date_format:H:i'],
            'nextReason' => ['required_if:scheduleNext,1', 'nullable', 'string', 'min:2', 'max:240'],
            'nextNote' => ['nullable', 'string', 'max:2000'],
            'nextAutoCall' => ['nullable', 'boolean'],
            'nextCounsellorId' => ['nullable', 'string'],
        ]);

        $nextData = null;
        if ($request->boolean('scheduleNext')) {
            $nextDue = FollowUpSchedule::parseWhen((string) $data['nextDueAt'], $data['nextDueTime'] ?? null);
            $nextData = [
                'when' => $nextDue,
                'reason' => (string) $data['nextReason'],
                'note' => $data['nextNote'] ?? null,
                'autoCall' => $request->boolean('nextAutoCall', false),
                'counsellorId' => $this->resolveFollowUpOwner(
                    $request->user(),
                    $follow->counsellorId ?: $follow->lead?->ownerId,
                    $data['nextCounsellorId'] ?? null
                ),
            ];
        }

        $result = FollowUpSchedule::complete($follow, [
            'resolutionNote' => $data['resolutionNote'] ?? $data['note'] ?? null,
            'userId' => $request->user()->id,
        ], $nextData);

        if ($result['next']) {
            return $this->scheduleResponse($result['next'], 'Follow-up completed & next follow-up scheduled for ');
        }

        return back()->with('status', 'Follow-up marked completed.');
    }

    public function rescheduleFollowUp(Request $request, string $id)
    {
        $follow = $this->ownedFollowUp($request, $id);
        $data = $request->validate([
            'dueAt' => ['required', 'date'],
            'dueTime' => ['nullable', 'date_format:H:i'],
            'reason' => ['nullable', 'string', 'min:2', 'max:240'],
            'note' => ['nullable', 'string', 'max:2000'],
            'resolutionNote' => ['nullable', 'string', 'max:500'],
            'counsellorId' => ['nullable', 'string'],
        ]);
        $when = FollowUpSchedule::parseWhen($data['dueAt'], $data['dueTime'] ?? null);
        $auto = $request->has('autoCall') ? $request->boolean('autoCall') : (bool) $follow->autoCall;

        $next = FollowUpSchedule::reschedule(
            $follow,
            $when,
            $data['reason'] ?? null,
            $auto,
            [
                'note' => $request->has('note') ? ($data['note'] ?? null) : $follow->note,
                'resolutionNote' => $data['resolutionNote'] ?? null,
                'userId' => $request->user()->id,
                'counsellorId' => $this->resolveFollowUpOwner(
                    $request->user(),
                    $follow->counsellorId ?: $follow->lead?->ownerId,
                    $data['counsellorId'] ?? null
                ),
            ]
        );

        return $this->scheduleResponse($next, 'Rescheduled (old history preserved). Next follow-up on ');
    }

    public function updateFollowUp(Request $request, string $id)
    {
        $follow = $this->ownedFollowUp($request, $id);
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:2', 'max:240'],
            'dueAt' => ['required', 'date'],
            'dueTime' => ['nullable', 'date_format:H:i'],
            'note' => ['nullable', 'string', 'max:2000'],
            'previousContext' => ['nullable', 'string', 'max:2000'],
            'counsellorId' => ['nullable', 'string'],
        ]);
        $when = FollowUpSchedule::parseWhen($data['dueAt'], $data['dueTime'] ?? null);
        $meta = [
            'userId' => $request->user()->id,
        ];
        if ($request->has('note')) {
            $meta['note'] = $data['note'];
        }
        if ($request->has('previousContext')) {
            $meta['previousContext'] = $data['previousContext'];
        }
        if ($request->user()->isAdmin() && $request->has('counsellorId')) {
            $meta['counsellorId'] = $this->resolveFollowUpOwner($request->user(), $follow->counsellorId, $data['counsellorId'] ?? null);
        }

        return $this->scheduleResponse(
            FollowUpSchedule::save($follow->lead, $when, $data['reason'], $request->boolean('autoCall'), $follow, $meta),
            'Follow-up updated for '
        );
    }

    public function cancelFollowUp(Request $request, string $id)
    {
        $follow = $this->ownedFollowUp($request, $id);
        $data = $request->validate([
            'cancelReason' => ['nullable', 'string', 'max:500'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        FollowUpSchedule::cancel(
            $follow,
            $data['cancelReason'] ?? $data['note'] ?? null,
            $request->user()->id
        );

        return back()->with('status', 'Follow-up cancelled (history preserved).');
    }

    public function destroyFollowUp(Request $request, string $id)
    {
        FollowUpSchedule::finish($this->ownedFollowUp($request, $id), true);

        return back()->with('status', 'Follow-up deleted.');
    }

    public function reminders(Request $request)
    {
        $leadIds = $request->user()->scopeLeads()->pluck('id');
        $nowIst = Carbon::now('Asia/Kolkata');
        $nowUtc = Carbon::now();
        $start = $nowIst->copy()->startOfDay()->utc();
        $end = $nowIst->copy()->endOfDay()->utc();
        $upcomingEnd = $end->copy()->addDays(7);
        $weekStart = $nowIst->copy()->startOfWeek()->utc();
        $with = ['lead.owner', 'counsellor'];

        $pending = FollowUp::query()->with($with)
            ->whereIn('leadId', $leadIds)
            ->open()
            ->where('dueAt', '<=', $upcomingEnd)
            ->get();
        $done = FollowUp::query()->with($with)
            ->whereIn('leadId', $leadIds)
            ->where('status', FollowUp::STATUS_DONE)
            ->where('completedAt', '>=', $weekStart)
            ->get();

        $items = $pending->concat($done)->map(function (FollowUp $item) use ($nowUtc, $start, $end) {
            $bucket = 'upcoming';
            if ($item->status === FollowUp::STATUS_DONE) {
                $bucket = 'completed';
            } elseif ($item->isOverdue($nowUtc)) {
                $bucket = 'overdue';
            } elseif ($item->dueAt && $item->dueAt->between($start, $end)) {
                $bucket = 'today';
            }
            $reason = trim((string) $item->reason) ?: 'Follow up';
            $parts = preg_split('/\r?\n|\.\s+/', $reason, 2) ?: [$reason];
            $title = trim((string) ($parts[0] ?? $reason));
            $detail = trim((string) ($parts[1] ?? ''));
            if ($detail === '') {
                $detail = match ($bucket) {
                    'completed' => 'This reminder is completed.',
                    'overdue' => 'Overdue. Call again and update status.',
                    default => 'Follow up with the student.',
                };
            }

            return (object) [
                'id' => $item->id,
                'leadId' => $item->leadId,
                'name' => Desk::englishName($item->lead->name ?? 'Student') ?: 'Student',
                'phone' => (string) ($item->lead->phone ?? ''),
                'city' => (string) ($item->lead->city ?? ''),
                'title' => $title,
                'detail' => $detail,
                'reason' => $reason,
                'note' => (string) ($item->note ?? ''),
                'previousContext' => (string) ($item->previousContext ?? ''),
                'due' => $item->dueAt,
                'dispatchSummary' => FollowUpSchedule::summary($item),
                'owner' => $item->counsellor->name ?? $item->lead?->owner?->name,
                'ownerId' => $item->counsellorId ?: $item->lead?->ownerId,
                'role' => ($item->counsellor || $item->lead?->owner) ? 'Counsellor' : 'Unassigned',
                'bucket' => $bucket,
                'effectiveStatus' => $item->effectiveStatus($nowUtc),
                'pending' => $item->isOpen(),
            ];
        })->values();

        $counts = [
            'today' => $items->where('bucket', 'today')->count(),
            'upcoming' => $items->where('bucket', 'upcoming')->count(),
            'completed' => $items->where('bucket', 'completed')->count(),
            'overdue' => $items->where('bucket', 'overdue')->count(),
        ];
        $owner = (string) $request->query('owner', '');
        $bucket = (string) $request->query('bucket', '');
        $q = trim((string) $request->query('q', ''));
        $from = (string) $request->query('from', '');
        $to = (string) $request->query('to', '');
        if (! in_array($bucket, ['', 'today', 'upcoming', 'completed', 'overdue'], true)) {
            $bucket = '';
        }
        $fromAt = null;
        $toAt = null;
        try {
            if ($from !== '') {
                $fromAt = Carbon::parse($from, 'Asia/Kolkata')->startOfDay()->utc();
            }
            if ($to !== '') {
                $toAt = Carbon::parse($to, 'Asia/Kolkata')->endOfDay()->utc();
            }
        } catch (\Throwable) {
            $fromAt = null;
            $toAt = null;
        }
        $matched = $items->filter(function (object $row) use ($owner, $q, $fromAt, $toAt) {
            if ($owner === 'none' && $row->ownerId) {
                return false;
            }
            if ($owner !== '' && $owner !== 'none' && $row->ownerId !== $owner) {
                return false;
            }
            if ($fromAt && (! $row->due || $row->due->lt($fromAt))) {
                return false;
            }
            if ($toAt && (! $row->due || $row->due->gt($toAt))) {
                return false;
            }
            if ($q !== '') {
                $hay = strtolower($row->name.' '.$row->phone.' '.$row->city.' '.$row->title.' '.$row->reason);

                return str_contains($hay, strtolower($q));
            }

            return true;
        })->values();
        $chips = [
            'all' => $matched->count(),
            'today' => $matched->where('bucket', 'today')->count(),
            'upcoming' => $matched->where('bucket', 'upcoming')->count(),
            'completed' => $matched->where('bucket', 'completed')->count(),
            'overdue' => $matched->where('bucket', 'overdue')->count(),
        ];
        $filtered = $matched->when($bucket !== '', fn ($set) => $set->where('bucket', $bucket))->values();
        $rank = ['overdue' => 0, 'today' => 1, 'upcoming' => 2, 'completed' => 3];
        $sorted = $filtered->sortBy(fn (object $row) => sprintf('%d-%010d', $rank[$row->bucket] ?? 9, $row->due?->getTimestamp() ?? 0))->values();
        $per = (int) $request->query('per', 10);
        if (! in_array($per, [10, 20, 50], true)) {
            $per = 10;
        }
        $page = max(1, (int) $request->query('page', 1));
        $rows = new LengthAwarePaginator(
            $sorted->forPage($page, $per)->values(),
            $sorted->count(),
            $per,
            $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        return view('employee.reminders', [
            'rows' => $rows,
            'counts' => $counts,
            'chips' => $chips,
            'filters' => [
                'bucket' => $bucket,
                'owner' => $owner,
                'q' => $q,
                'from' => $from,
                'to' => $to,
                'per' => $per,
            ],
            'counsellors' => Counsellor::query()->orderBy('name')->get(['id', 'name']),
            'leads' => $request->user()->scopeLeads()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function calls(Request $request)
    {
        $filters = $this->callFilters($request);
        $base = Call::query()->visibleTo($request->user());
        $nowIst = Carbon::now('Asia/Kolkata');
        $weekStart = $nowIst->copy()->startOfWeek()->utc();
        $lastWeekStart = $weekStart->copy()->subWeek();
        $between = function ($query, Carbon $from, Carbon $to) {
            return $query->where('startedAt', '>=', $from)->where('startedAt', '<', $to);
        };
        $total = (clone $base)->count();
        $completed = (clone $base)->where('status', 'COMPLETED')->count();
        $missed = (clone $base)->whereIn('status', ['NO_ANSWER', 'BUSY', 'FAILED'])->count();
        $open = null;
        if ($filters['open'] !== '') {
            $open = Call::query()->visibleTo($request->user())->with(['counsellor', 'turns'])->find($filters['open']);
            if ($open) {
                $open->setRelation('turns', $open->turns->sortBy('createdAt')->reject(fn ($turn) => str_starts_with((string) $turn->text, '__FLOW_STATE__:'))->values());
            }
        }

        return view('employee.calls', [
            'calls' => $this->callQuery($request)->with(['turns' => fn ($query) => $query->orderBy('createdAt')])->paginate($filters['per'])->withQueryString(),
            'filters' => $filters,
            'open' => $open,
            'cards' => [
                ['label' => 'Total Calls', 'value' => $total, 'icon' => 'phone', 'hint' => $this->trendHint($between(clone $base, $weekStart, $nowIst->copy()->utc())->count(), $between(clone $base, $lastWeekStart, $weekStart)->count(), 'this week'), 'tone' => 'cyan'],
                ['label' => 'Inbound Calls', 'value' => (clone $base)->where('direction', 'INBOUND')->count(), 'icon' => 'phone-in', 'hint' => $this->trendHint($between((clone $base)->where('direction', 'INBOUND'), $weekStart, $nowIst->copy()->utc())->count(), $between((clone $base)->where('direction', 'INBOUND'), $lastWeekStart, $weekStart)->count(), 'this week'), 'tone' => 'green'],
                ['label' => 'Outbound Calls', 'value' => (clone $base)->where('direction', 'OUTBOUND')->count(), 'icon' => 'phone-out', 'hint' => $this->trendHint($between((clone $base)->where('direction', 'OUTBOUND'), $weekStart, $nowIst->copy()->utc())->count(), $between((clone $base)->where('direction', 'OUTBOUND'), $lastWeekStart, $weekStart)->count(), 'this week'), 'tone' => 'blue'],
                ['label' => 'Completed', 'value' => $completed, 'icon' => 'check', 'hint' => ['text' => ($total > 0 ? (int) round($completed / $total * 100) : 0).'% connected', 'tone' => 'flat'], 'tone' => 'mint'],
                ['label' => 'Missed', 'value' => $missed, 'icon' => 'missed', 'hint' => ['text' => ($total > 0 ? (int) round($missed / $total * 100) : 0).'% of total', 'tone' => $missed > 0 ? 'down' : 'flat'], 'tone' => 'rose'],
            ],
        ]);
    }

    public function exportCalls(Request $request)
    {
        $calls = $this->callQuery($request)->get();

        return response()->streamDownload(function () use ($calls) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['student', 'phone', 'direction', 'status', 'outcome', 'duration', 'when', 'handled by']);
            foreach ($calls as $call) {
                fputcsv($out, [
                    $this->csvCell($call->lead->name ?? ''),
                    $this->csvCell($call->lead->phone ?? ''),
                    $this->csvCell($call->direction),
                    $this->csvCell($call->status),
                    $this->csvCell($call->outcome),
                    Desk::duration($call->durationSec),
                    $call->startedAt?->copy()->timezone('Asia/Kolkata')->format('d M Y h:i A'),
                    $this->csvCell($call->counsellor->name ?? 'AI'),
                ]);
            }
            fclose($out);
        }, 'calls.csv', ['Content-Type' => 'text/csv']);
    }

    public function showCall(Request $request, string $id)
    {
        $call = Call::query()->visibleTo($request->user())->with(['lead', 'turns'])->findOrFail($id);
        $call->setRelation('turns', $call->turns->sortBy('createdAt')->reject(fn ($turn) => str_starts_with((string) $turn->text, '__FLOW_STATE__:'))->values());

        return view('employee.call', ['call' => $call]);
    }

    public function admit(Request $request, string $id)
    {
        $lead = $request->user()->scopeLeads()->findOrFail($id);
        Flow::admit($lead);

        return back()->with('status', 'Marked admitted. Welcome and document messages are queued when the student opted in.');
    }

    public function bookVisit(Request $request, string $id)
    {
        $data = $request->validate(['scheduledAt' => ['required', 'date']]);
        $lead = $request->user()->scopeLeads()->findOrFail($id);
        Flow::ensureVisit($lead, Carbon::parse($data['scheduledAt'], 'Asia/Kolkata')->utc());
        if ($lead->score !== 'HOT') {
            Flow::markHot($lead, 'Campus visit booked. Counsellor confirms it. No automatic AI call.');
        }

        return back()->with('status', 'Campus visit saved.');
    }

    public function storeVisit(Request $request)
    {
        $data = $request->validate(['leadId' => ['required', 'string']]);

        return $this->bookVisit($request, $data['leadId']);
    }

    public function updateVisit(Request $request, string $id)
    {
        $data = $request->validate(['scheduledAt' => ['required', 'date']]);
        $leadIds = $request->user()->scopeLeads()->pluck('id');
        $visit = CampusVisit::query()->whereIn('leadId', $leadIds)->findOrFail($id);
        $visit->update([
            'scheduledAt' => Carbon::parse($data['scheduledAt'], 'Asia/Kolkata')->utc(),
            'status' => 'BOOKED',
        ]);

        return back()->with('status', 'Visit updated.');
    }

    public function destroyVisit(Request $request, string $id)
    {
        $leadIds = $request->user()->scopeLeads()->pluck('id');
        CampusVisit::query()->whereIn('leadId', $leadIds)->whereKey($id)->delete();

        return back()->with('status', 'Visit deleted.');
    }

    public function destroyCall(Request $request, string $id)
    {
        $call = Call::query()->visibleTo($request->user())->findOrFail($id);
        $call->turns()->delete();
        $call->delete();

        return redirect('/employee/calls')->with('status', 'Call removed.');
    }

    public function visits(Request $request)
    {
        $leadIds = $request->user()->scopeLeads()->pluck('id');
        $start = Carbon::now('Asia/Kolkata')->startOfDay()->utc();
        $from = $request->query('from') ? Carbon::parse((string) $request->query('from'), 'Asia/Kolkata')->startOfDay()->utc() : null;
        $to = $request->query('to') ? Carbon::parse((string) $request->query('to'), 'Asia/Kolkata')->endOfDay()->utc() : null;
        $visits = CampusVisit::query()->with('lead.owner')->whereIn('leadId', $leadIds)->get();
        $items = $visits->map(function (CampusVisit $visit) use ($start) {
            $when = $visit->scheduledAt;
            if ($when && $when->lt($start)) {
                $bucket = 'past';
            } elseif ($visit->status === 'BOOKED') {
                $bucket = 'booked';
            } else {
                $bucket = 'requested';
            }

            return (object) [
                'id' => $visit->id,
                'leadId' => $visit->leadId,
                'name' => Desk::englishName($visit->lead->name ?? 'Student') ?: 'Student',
                'phone' => $visit->lead->phone ?? '',
                'city' => (string) ($visit->lead->city ?? ''),
                'course' => $visit->lead->courseInterest ?? '',
                'when' => $when,
                'owner' => $visit->lead?->owner?->name,
                'ownerId' => $visit->lead?->ownerId,
                'bucket' => $bucket,
            ];
        });
        $counts = [
            'total' => $items->count(),
            'booked' => $items->where('bucket', 'booked')->count(),
            'requested' => $items->where('bucket', 'requested')->count(),
            'past' => $items->where('bucket', 'past')->count(),
        ];
        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'bucket' => in_array($request->query('bucket'), ['booked', 'requested', 'past'], true) ? (string) $request->query('bucket') : '',
            'owner' => (string) $request->query('owner', ''),
            'course' => (string) $request->query('course', ''),
            'from' => (string) $request->query('from', ''),
            'to' => (string) $request->query('to', ''),
        ];
        $matched = $items->filter(function (object $row) use ($filters, $from, $to) {
            if ($filters['q'] !== '') {
                $hay = strtolower($row->name.' '.$row->phone.' '.$row->course);
                if (! str_contains($hay, strtolower($filters['q']))) {
                    return false;
                }
            }
            if ($filters['owner'] === 'none' && $row->ownerId) {
                return false;
            }
            if ($filters['owner'] !== '' && $filters['owner'] !== 'none' && $row->ownerId !== $filters['owner']) {
                return false;
            }
            if ($filters['course'] !== '' && $row->course !== $filters['course']) {
                return false;
            }
            if ($from || $to) {
                if (! $row->when || ($from && $row->when->lt($from)) || ($to && $row->when->gt($to))) {
                    return false;
                }
            }

            return true;
        })->values();
        $chips = [
            'all' => $matched->count(),
            'booked' => $matched->where('bucket', 'booked')->count(),
            'requested' => $matched->where('bucket', 'requested')->count(),
            'past' => $matched->where('bucket', 'past')->count(),
        ];
        $rows = $matched->when($filters['bucket'] !== '', fn ($set) => $set->where('bucket', $filters['bucket']))->values();
        $rank = ['booked' => 0, 'requested' => 1, 'past' => 2];
        $rows = $rows->sortBy(fn (object $row) => sprintf('%d-%010d', $rank[$row->bucket] ?? 9, $row->when?->getTimestamp() ?? PHP_INT_MAX))->values();

        return view('employee.visits', [
            'rows' => $rows,
            'counts' => $counts,
            'chips' => $chips,
            'filters' => $filters,
            'courses' => $items->pluck('course')->filter()->unique()->sort()->values(),
            'counsellors' => Counsellor::query()->orderBy('name')->get(['id', 'name']),
            'leads' => $request->user()->scopeLeads()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function messages(Request $request)
    {
        $filters = $this->messageFilters($request);
        $base = $this->messageBase($request);
        $count = fn (string $status) => (clone $base)->where('status', $status)->count();
        $all = $this->messageQuery($request)->get();
        $leadIds = $all->pluck('leadId')->filter()->unique()->values();
        $stateNotes = $leadIds->isNotEmpty()
            ? Note::query()
                ->whereIn('leadId', $leadIds)
                ->where('body', 'like', "Call enquiry whatsapp-state\n%")
                ->orderByDesc('createdAt')
                ->get()
                ->unique('leadId')
                ->keyBy('leadId')
            : collect();

        // Historical recipients can differ from the student's current number.
        $staff = Counsellor::all(['name', 'phone'])->groupBy(fn ($person) => Intake::phone($person->phone));
        $numbers = $all->map(fn ($message) => Intake::phone($message->toPhone ?: $message->lead?->phone))
            ->filter()->unique()->flatMap(fn ($phone) => str_starts_with($phone, '+91')
                ? [$phone, substr($phone, 1), substr($phone, 3)] : [$phone, substr($phone, 1)]);
        $contacts = $request->user()->scopeLeads()->whereIn('phone', $numbers)
            ->get(['id', 'name', 'phone'])->groupBy(fn ($person) => Intake::phone($person->phone));
        $threads = $all->groupBy(function (WhatsAppMessage $message) {
            $phone = Intake::phone($message->toPhone ?: $message->lead?->phone);
            if ($phone) {
                return 'phone:'.$phone;
            }

            return $message->leadId ? 'lead:'.$message->leadId : 'msg:'.$message->id;
        })->map(function ($group, $key) use ($staff, $contacts, $stateNotes) {
            $latest = $group->first();
            $phone = Intake::phone($latest->toPhone ?: $latest->lead?->phone);
            $linked = $group->pluck('lead')->filter()->unique('id');
            $direct = $linked->filter(fn ($lead) => $phone && Intake::phone($lead->phone) === $phone);
            $direct = $contacts->get($phone, collect())->concat($direct)->unique('id');
            $lead = $direct->count() === 1 ? $direct->first() : null;
            $recipient = $phone ? $staff->get($phone, collect()) : collect();
            $role = 'Contact';
            $name = null;
            $isParent = $phone && $linked->contains(fn ($item) => Intake::phone($item->parentPhone) === $phone && Intake::phone($item->phone) !== $phone);
            if ($recipient->isNotEmpty() && ! $isParent && (! $lead || in_array($latest->template, ['hot-alert', 'morning'], true))) {
                $role = 'Counsellor';
                $name = $recipient->count() === 1 ? $recipient->first()->name : null;
            } elseif ($isParent) {
                $role = 'Parent';
                $name = $lead?->name;
                if (\App\Services\Copy::isPlaceholderName($name) && $recipient->count() === 1) {
                    $name = $recipient->first()->name;
                }
            } elseif ($lead) {
                $role = 'Student';
                $name = $lead->name;
            }
            $lead ??= $linked->count() === 1 ? $linked->first() : null;
            $leadId = $lead?->id;

            $timeline = $group->map(function (WhatsAppMessage $msg) {
                $at = $msg->sendAt ?: $msg->createdAt;

                return [
                    'dir' => 'out',
                    'body' => trim((string) $msg->body),
                    'template' => (string) $msg->template,
                    'status' => (string) $msg->status,
                    'lastError' => $msg->lastError,
                    'at' => $at,
                    'sendAt' => $msg->sendAt,
                    'ts' => $at ? $at->getTimestamp() : 0,
                ];
            });

            $outTexts = $timeline->pluck('body')->map(fn ($b) => mb_strtolower(trim((string) $b)))->flip();

            if ($leadId && $phone && Intake::phone($lead->phone) === $phone && $stateNotes->has($leadId)) {
                $rawBody = (string) $stateNotes->get($leadId)->body;
                $json = substr($rawBody, strlen("Call enquiry whatsapp-state\n"));
                $decoded = json_decode($json, true);
                foreach ((array) ($decoded['history'] ?? []) as $turn) {
                    if (! is_array($turn)) {
                        continue;
                    }
                    $turnRole = (string) ($turn['role'] ?? '');
                    $content = trim((string) ($turn['content'] ?? ''));
                    if ($content === '' || ! in_array($turnRole, ['user', 'assistant'], true)) {
                        continue;
                    }
                    if ($turnRole === 'assistant' && $outTexts->has(mb_strtolower($content))) {
                        continue;
                    }
                    try {
                        $at = ! empty($turn['at']) ? Carbon::parse((string) $turn['at']) : null;
                    } catch (\Throwable) {
                        $at = null;
                    }
                    $timeline->push([
                        'dir' => $turnRole === 'user' ? 'in' : 'out',
                        'body' => $content,
                        'template' => $turnRole === 'user' ? 'student-inbound' : 'whatsapp-reply',
                        'status' => 'SENT',
                        'lastError' => null,
                        'at' => $at,
                        'sendAt' => null,
                        'ts' => $at ? $at->getTimestamp() : 0,
                    ]);
                }
            }

            $history = $timeline->sortBy('ts')->values();

            return [
                'key' => $key,
                'lead' => $lead,
                'leadId' => $leadId,
                'name' => \App\Services\Copy::isPlaceholderName($name) ? 'Name pending' : $name,
                'role' => $role,
                'phone' => $phone ?: $latest->toPhone,
                'latest' => $latest,
                'history' => $history,
                'count' => $history->count(),
            ];
        })->values();

        $page = max(1, (int) $request->query('page', 1));
        $per = $filters['per'];
        $paginator = new LengthAwarePaginator(
            $threads->forPage($page, $per)->values(),
            $threads->count(),
            $per,
            $page,
            ['path' => $request->url(), 'query' => $request->query()],
        );

        return view('employee.messages', [
            'threads' => $paginator,
            'filters' => $filters,
            'cards' => [
                ['label' => 'Messages', 'value' => (clone $base)->count(), 'hint' => 'On this desk', 'tone' => 'blue', 'status' => '', 'icon' => 'chat'],
                ['label' => 'Queued', 'value' => $count('QUEUED'), 'hint' => 'Waiting to send', 'tone' => 'amber', 'status' => 'QUEUED', 'icon' => 'clock'],
                ['label' => 'Sent', 'value' => $count('SENT'), 'hint' => 'Delivered to WhatsApp', 'tone' => 'green', 'status' => 'SENT', 'icon' => 'check'],
                ['label' => 'Failed', 'value' => $count('FAILED'), 'hint' => 'Did not send', 'tone' => 'rose', 'status' => 'FAILED', 'icon' => 'missed'],
                ['label' => 'Skipped', 'value' => $count('SKIPPED'), 'hint' => 'No number to use', 'tone' => 'slate', 'status' => 'SKIPPED', 'icon' => 'archive'],
            ],
        ]);
    }

    public function morning(Request $request)
    {
        $raw = Setting::value('morningReport', '');
        $report = $raw ? json_decode($raw, true) : null;
        if ($request->isMethod('post')) {
            $report = Flow::morning();
        }

        return view('employee.morning', ['report' => $report]);
    }

    private function leadFilters(Request $request): array
    {
        $per = (int) $request->query('per', 100);
        $status = (string) $request->query('status', '');
        $score = (string) $request->query('score', '');
        $allowed = ['NEW', 'CONTACTED', 'INTERESTED', 'FOLLOW_UP', 'TRANSFERRED', 'NOT_INTERESTED', 'ENROLLED', 'CLOSED'];

        return [
            'q' => trim((string) $request->query('q', '')),
            'status' => in_array($status, $allowed, true) ? $status : '',
            'course' => trim((string) $request->query('course', '')),
            'source' => trim((string) $request->query('source', '')),
            'score' => in_array($score, ['UNQUALIFIED', 'HOT', 'WARM', 'COLD'], true) ? $score : '',
            'owner' => trim((string) $request->query('owner', '')),
            'per' => in_array($per, [20, 50, 100], true) ? $per : 100,
        ];
    }

    private function leadQuery(Request $request, bool $withStatus = true)
    {
        $filters = $this->leadFilters($request);
        $query = $request->user()->scopeLeads()->with('owner')->orderByDesc('updatedAt');
        if ($filters['q'] !== '') {
            $search = str_replace(['%', '_'], ['\\%', '\\_'], $filters['q']);
            $query->where(function ($inner) use ($search) {
                $inner->where('name', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->orWhere('city', 'like', "%{$search}%")
                    ->orWhere('courseInterest', 'like', "%{$search}%")
                    ->orWhere('id', $search)
                    ->orWhere('referralCode', 'like', "%{$search}%");
            });
        }
        if ($withStatus && $filters['status'] !== '') {
            $query->where('status', $filters['status']);
        }
        if ($filters['course'] !== '') {
            $query->where('courseInterest', $filters['course']);
        }
        if ($filters['source'] !== '') {
            $query->where('source', $filters['source']);
        }
        if ($filters['score'] !== '') {
            $query->where('score', $filters['score']);
        }
        if ($filters['owner'] === 'none') {
            $query->whereNull('ownerId');
        } elseif ($filters['owner'] !== '') {
            $query->where('ownerId', $filters['owner']);
        }

        return $query;
    }

    private function trendHint(int $now, int $then, string $period): array
    {
        if ($now === $then) {
            return ['text' => $period === 'today' ? 'same as yesterday' : 'same as last week', 'tone' => 'flat'];
        }
        if ($then === 0) {
            return ['text' => '↑ '.$now.' '.$period, 'tone' => 'up'];
        }
        $delta = (int) round((($now - $then) / $then) * 100);
        if ($delta === 0) {
            return ['text' => $period === 'today' ? 'same as yesterday' : 'same as last week', 'tone' => 'flat'];
        }

        return ['text' => ($delta > 0 ? '↑ ' : '↓ ').abs($delta).'% '.$period, 'tone' => $delta > 0 ? 'up' : 'down'];
    }

    private function followPack(Request $request): array
    {
        $user = $request->user();
        $leadQuery = $user->scopeLeads();
        $leadIdsSub = (clone $leadQuery)->select('id');

        $nowIst = Carbon::now('Asia/Kolkata');
        $now = Carbon::now();
        $start = $nowIst->copy()->startOfDay()->utc();
        $end = $nowIst->copy()->endOfDay()->utc();
        $weekStart = $nowIst->copy()->startOfWeek()->utc();
        $weekEnd = $nowIst->copy()->endOfWeek()->utc();

        $from = null;
        $to = null;
        try {
            if ($request->filled('from')) {
                $from = Carbon::parse((string) $request->query('from'), 'Asia/Kolkata')->startOfDay()->utc();
            }
            if ($request->filled('to')) {
                $to = Carbon::parse((string) $request->query('to'), 'Asia/Kolkata')->endOfDay()->utc();
            }
        } catch (\Throwable) {
            $from = null;
            $to = null;
        }

        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'bucket' => (string) $request->query('bucket', ''),
            'owner' => $user->isAdmin() ? (string) $request->query('owner', '') : '',
            'type' => (string) $request->query('type', ''),
            'mode' => in_array($request->query('mode'), ['ai', 'manual'], true) ? (string) $request->query('mode') : '',
            'from' => $from ? (string) $request->query('from') : '',
            'to' => $to ? (string) $request->query('to') : '',
            'when' => in_array($request->query('when'), ['today', 'week'], true) ? (string) $request->query('when') : '',
        ];
        $allowedBuckets = ['', 'overdue', 'today', 'pending', 'upcoming', 'completed', 'rescheduled', 'cancelled'];
        if (! in_array($filters['bucket'], $allowedBuckets, true)) {
            $filters['bucket'] = '';
        }

        $applyScopeFilters = function ($query) use ($filters, $start, $end, $weekStart, $weekEnd, $from, $to, $user) {
            if ($filters['q'] !== '') {
                $search = str_replace(['%', '_'], ['\\%', '\\_'], $filters['q']);
                $query->where(function ($inner) use ($search) {
                    $inner->where('reason', 'like', "%{$search}%");
                    if (FollowUp::hasCol('note')) {
                        $inner->orWhere('note', 'like', "%{$search}%");
                    }
                    if (FollowUp::hasCol('previousContext')) {
                        $inner->orWhere('previousContext', 'like', "%{$search}%");
                    }
                    if (FollowUp::hasCol('resolutionNote')) {
                        $inner->orWhere('resolutionNote', 'like', "%{$search}%");
                    }
                    $inner->orWhereHas('lead', function ($lead) use ($search) {
                        $lead->where('name', 'like', "%{$search}%")
                            ->orWhere('phone', 'like', "%{$search}%")
                            ->orWhere('city', 'like', "%{$search}%")
                            ->orWhere('courseInterest', 'like', "%{$search}%");
                    });
                });
            }

            if ($user->isAdmin() && $filters['owner'] !== '') {
                if ($filters['owner'] === 'none') {
                    $query->whereNull('counsellorId')->whereHas('lead', fn ($l) => $l->whereNull('ownerId'));
                } else {
                    $ownerId = $filters['owner'];
                    $query->where(function ($w) use ($ownerId) {
                        $w->where('counsellorId', $ownerId)
                            ->orWhere(fn ($w2) => $w2->whereNull('counsellorId')->whereHas('lead', fn ($l) => $l->where('ownerId', $ownerId)));
                    });
                }
            }

            if ($filters['mode'] === 'ai') {
                $query->where('autoCall', true);
            } elseif ($filters['mode'] === 'manual') {
                $query->where('autoCall', false);
            }

            if ($from || $to) {
                $query->where(function ($dateQ) use ($from, $to) {
                    $dateQ->where(function ($openQ) use ($from, $to) {
                        $openQ->whereIn('status', FollowUp::ACTIVE_STATUSES);
                        if ($from) {
                            $openQ->where('dueAt', '>=', $from);
                        }
                        if ($to) {
                            $openQ->where('dueAt', '<=', $to);
                        }
                    })->orWhere(function ($closedQ) use ($from, $to) {
                        $closedQ->whereNotIn('status', FollowUp::ACTIVE_STATUSES);
                        if ($from) {
                            $closedQ->where('dueAt', '>=', $from);
                        }
                        if ($to) {
                            $closedQ->where('dueAt', '<=', $to);
                        }
                    });
                });
            }

            if ($filters['when'] === 'today') {
                $query->where(function ($w) use ($start, $end) {
                    $w->whereBetween('dueAt', [$start, $end])
                        ->orWhereBetween('completedAt', [$start, $end]);
                });
            } elseif ($filters['when'] === 'week') {
                $query->where(function ($w) use ($weekStart, $weekEnd) {
                    $w->whereBetween('dueAt', [$weekStart, $weekEnd])
                        ->orWhereBetween('completedAt', [$weekStart, $weekEnd]);
                });
            }

            if ($filters['type'] !== '') {
                $map = [
                    'campus-visit' => ['campus', 'visit'],
                    'fee-query' => ['fee'],
                    'first-call' => ['first'],
                    'brochure' => ['brochure'],
                    'information' => ['eligib', 'information', 'course detail'],
                    'no-response' => ['no answer', 'no response'],
                    'nurture' => ['nurture'],
                ];
                if (isset($map[$filters['type']])) {
                    $terms = $map[$filters['type']];
                    $query->where(function ($w) use ($terms) {
                        foreach ($terms as $term) {
                            $w->orWhere('reason', 'like', "%{$term}%");
                        }
                    });
                } elseif ($filters['type'] === 'call-back') {
                    foreach (['campus', 'visit', 'fee', 'first', 'brochure', 'eligib', 'information', 'course detail', 'no answer', 'no response', 'nurture'] as $excl) {
                        $query->where('reason', 'not like', "%{$excl}%");
                    }
                }
            }
        };

        $baseQuery = FollowUp::query()->whereIn('leadId', $leadIdsSub);
        $nowUtcSql = $now->copy()->utc()->toDateTimeString();
        $endUtcSql = $end->copy()->utc()->toDateTimeString();

        $summaryAgg = (clone $baseQuery)->selectRaw(
            "SUM(CASE WHEN status = 'OVERDUE' OR (status = 'PENDING' AND dueAt < ?) THEN 1 ELSE 0 END) as overdue_cnt,
             SUM(CASE WHEN status = 'PENDING' AND dueAt >= ? AND dueAt <= ? THEN 1 ELSE 0 END) as today_cnt,
             SUM(CASE WHEN status IN ('PENDING','OVERDUE') AND dueAt > ? THEN 1 ELSE 0 END) as upcoming_cnt,
             SUM(CASE WHEN status = 'DONE' THEN 1 ELSE 0 END) as completed_cnt,
             SUM(CASE WHEN status = 'RESCHEDULED' THEN 1 ELSE 0 END) as rescheduled_cnt,
             SUM(CASE WHEN status = 'CANCELLED' THEN 1 ELSE 0 END) as cancelled_cnt,
             SUM(CASE WHEN status = 'PENDING' AND dueAt >= ? THEN 1 ELSE 0 END) as pending_cnt",
            [$nowUtcSql, $nowUtcSql, $endUtcSql, $endUtcSql, $nowUtcSql]
        )->first();

        $counts = [
            'overdue' => (int) ($summaryAgg->overdue_cnt ?? 0),
            'today' => (int) ($summaryAgg->today_cnt ?? 0),
            'upcoming' => (int) ($summaryAgg->upcoming_cnt ?? 0),
            'completed' => (int) ($summaryAgg->completed_cnt ?? 0),
            'rescheduled' => (int) ($summaryAgg->rescheduled_cnt ?? 0),
            'cancelled' => (int) ($summaryAgg->cancelled_cnt ?? 0),
            'pending' => (int) ($summaryAgg->pending_cnt ?? 0),
        ];

        $filteredBase = (clone $baseQuery);
        $applyScopeFilters($filteredBase);

        $filteredAgg = (clone $filteredBase)->selectRaw(
            "COUNT(*) as all_cnt,
             SUM(CASE WHEN status = 'OVERDUE' OR (status = 'PENDING' AND dueAt < ?) THEN 1 ELSE 0 END) as overdue_cnt,
             SUM(CASE WHEN status = 'PENDING' AND dueAt >= ? AND dueAt <= ? THEN 1 ELSE 0 END) as today_cnt,
             SUM(CASE WHEN status IN ('PENDING','OVERDUE') AND dueAt > ? THEN 1 ELSE 0 END) as upcoming_cnt,
             SUM(CASE WHEN status = 'DONE' THEN 1 ELSE 0 END) as completed_cnt,
             SUM(CASE WHEN status = 'RESCHEDULED' THEN 1 ELSE 0 END) as rescheduled_cnt,
             SUM(CASE WHEN status = 'CANCELLED' THEN 1 ELSE 0 END) as cancelled_cnt,
             SUM(CASE WHEN status = 'PENDING' AND dueAt >= ? THEN 1 ELSE 0 END) as pending_cnt",
            [$nowUtcSql, $nowUtcSql, $endUtcSql, $endUtcSql, $nowUtcSql]
        )->first();

        $chipCounts = [
            'all' => (int) ($filteredAgg->all_cnt ?? 0),
            'overdue' => (int) ($filteredAgg->overdue_cnt ?? 0),
            'today' => (int) ($filteredAgg->today_cnt ?? 0),
            'pending' => (int) ($filteredAgg->pending_cnt ?? 0),
            'upcoming' => (int) ($filteredAgg->upcoming_cnt ?? 0),
            'completed' => (int) ($filteredAgg->completed_cnt ?? 0),
            'rescheduled' => (int) ($filteredAgg->rescheduled_cnt ?? 0),
            'cancelled' => (int) ($filteredAgg->cancelled_cnt ?? 0),
        ];

        $rowsQuery = (clone $filteredBase);
        if ($filters['bucket'] === 'overdue') {
            $rowsQuery->overdue($now)->orderBy('dueAt');
        } elseif ($filters['bucket'] === 'today') {
            $rowsQuery->dueToday($start, $end, $now)->orderBy('dueAt');
        } elseif ($filters['bucket'] === 'pending') {
            $rowsQuery->where('status', FollowUp::STATUS_PENDING)->where('dueAt', '>=', $now)->orderBy('dueAt');
        } elseif ($filters['bucket'] === 'upcoming') {
            $rowsQuery->upcoming($end)->orderBy('dueAt');
        } elseif ($filters['bucket'] === 'completed') {
            $rowsQuery->where('status', FollowUp::STATUS_DONE)->orderByDesc('completedAt')->orderByDesc('dueAt');
        } elseif ($filters['bucket'] === 'rescheduled') {
            $rowsQuery->where('status', FollowUp::STATUS_RESCHEDULED)->orderByDesc('rescheduledAt')->orderByDesc('dueAt');
        } elseif ($filters['bucket'] === 'cancelled') {
            $rowsQuery->where('status', FollowUp::STATUS_CANCELLED)->orderByDesc('cancelledAt')->orderByDesc('dueAt');
        } else {
            $rowsQuery->orderByRaw(
                "CASE
                    WHEN status = 'OVERDUE' OR (status = 'PENDING' AND dueAt < ?) THEN 0
                    WHEN status = 'PENDING' AND dueAt <= ? THEN 1
                    WHEN status IN ('PENDING','OVERDUE') THEN 2
                    WHEN status = 'DONE' THEN 3
                    WHEN status = 'RESCHEDULED' THEN 4
                    ELSE 5
                END ASC, dueAt ASC",
                [$nowUtcSql, $endUtcSql]
            );
        }

        $relations = array_values(array_filter([
            'lead.owner',
            'counsellor',
            FollowUp::hasCol('parentFollowUpId') ? 'parent' : null,
            FollowUp::hasCol('rescheduledToId') ? 'rescheduledTo' : null,
        ]));

        $fetched = $rowsQuery->with($relations)->limit(250)->get();
        $rows = $fetched->map(function (FollowUp $item) use ($nowIst, $now) {
            $bucket = $item->sectionBucket($nowIst);
            $owner = $item->counsellor->name ?? $item->lead?->owner?->name;

            return (object) [
                'id' => $item->id,
                'leadId' => $item->leadId,
                'name' => $item->lead->name ?? 'Student',
                'phone' => $item->lead->phone ?? '',
                'city' => $item->lead->city ?? '',
                'course' => $item->lead->courseInterest ?? '',
                'reason' => (string) $item->reason,
                'note' => (string) ($item->note ?? ''),
                'previousContext' => (string) ($item->previousContext ?? ''),
                'resolutionNote' => (string) ($item->resolutionNote ?? ''),
                'parentId' => $item->parentFollowUpId ?? null,
                'parentDue' => $item->parent?->dueAt,
                'rescheduledToId' => $item->rescheduledToId ?? null,
                'rescheduledToDue' => $item->rescheduledTo?->dueAt,
                'due' => $item->dueAt,
                'dispatchSummary' => FollowUpSchedule::summary($item),
                'completedAt' => $item->completedAt,
                'rescheduledAt' => $item->rescheduledAt ?? null,
                'cancelledAt' => $item->cancelledAt ?? null,
                'owner' => $owner,
                'ownerId' => $item->counsellorId ?: $item->lead?->ownerId,
                'status' => $item->status,
                'effectiveStatus' => $item->effectiveStatus($now),
                'bucket' => $bucket,
                'kind' => $this->followKind((string) $item->reason),
                'autoCall' => (bool) $item->autoCall,
                'pending' => $item->isOpen(),
                'isOverdue' => $item->isOverdue($now),
            ];
        })->values();

        $sections = [
            'overdue' => $rows->where('bucket', 'overdue')->values(),
            'today' => $rows->where('bucket', 'today')->values(),
            'upcoming' => $rows->where('bucket', 'upcoming')->values(),
            'completed' => $rows->where('bucket', 'completed')->values(),
            'rescheduled' => $rows->where('bucket', 'rescheduled')->values(),
            'cancelled' => $rows->where('bucket', 'cancelled')->values(),
        ];

        $types = collect(['Call Back', 'Fee Query', 'Campus Visit', 'First Call', 'Brochure', 'Information', 'No Response', 'Nurture']);

        return [
            'rows' => $rows,
            'sections' => $sections,
            'counts' => $counts,
            'chips' => $chipCounts,
            'filters' => $filters,
            'counsellors' => $user->isAdmin() ? Counsellor::query()->orderBy('name')->get(['id', 'name']) : collect(),
            'leads' => $user->scopeLeads()->orderBy('name')->get(['id', 'name']),
            'types' => $types,
        ];
    }

    private function followKind(string $reason): string
    {
        $text = strtolower($reason);
        if (str_contains($text, 'campus') || str_contains($text, 'visit')) {
            return 'Campus Visit';
        }
        if (str_contains($text, 'fee')) {
            return 'Fee Query';
        }
        if (str_contains($text, 'first')) {
            return 'First Call';
        }
        if (str_contains($text, 'brochure')) {
            return 'Brochure';
        }
        if (str_contains($text, 'eligib') || str_contains($text, 'information') || str_contains($text, 'course detail')) {
            return 'Information';
        }
        if (str_contains($text, 'no answer') || str_contains($text, 'no response')) {
            return 'No Response';
        }
        if (str_contains($text, 'nurture')) {
            return 'Nurture';
        }

        return 'Call Back';
    }

    private function callFilters(Request $request): array
    {
        $per = (int) $request->query('per', 10);
        $direction = (string) $request->query('direction', '');
        $status = (string) $request->query('status', '');
        $outcome = (string) $request->query('outcome', '');
        $agent = (string) $request->query('agent', '');

        return [
            'q' => trim((string) $request->query('q', '')),
            'direction' => in_array($direction, ['INBOUND', 'OUTBOUND', 'BROWSER'], true) ? $direction : '',
            'status' => in_array($status, ['QUEUED', 'RINGING', 'IN_PROGRESS', 'COMPLETED', 'NO_ANSWER', 'BUSY', 'FAILED'], true) ? $status : '',
            'outcome' => in_array($outcome, ['INTERESTED', 'NOT_INTERESTED', 'CALLBACK', 'TRANSFERRED', 'NO_ANSWER', 'WRONG_NUMBER', 'INCOMPLETE', 'ENROLLED'], true) ? $outcome : '',
            'agent' => in_array($agent, ['ai', 'staff'], true) ? $agent : '',
            'from' => (string) $request->query('from', ''),
            'to' => (string) $request->query('to', ''),
            'per' => in_array($per, [10, 20, 50], true) ? $per : 10,
            'open' => (string) $request->query('open', ''),
        ];
    }

    private function callQuery(Request $request)
    {
        $filters = $this->callFilters($request);
        $query = Call::query()->visibleTo($request->user())->with('counsellor')->orderByDesc('startedAt');
        if ($filters['q'] !== '') {
            $search = str_replace(['%', '_'], ['\\%', '\\_'], $filters['q']);
            $query->whereHas('lead', function ($lead) use ($search) {
                $lead->where('name', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$search}%");
            });
        }
        if ($filters['direction'] !== '') {
            $query->where('direction', $filters['direction']);
        }
        if ($filters['status'] !== '') {
            $query->where('status', $filters['status']);
        }
        if ($filters['outcome'] !== '') {
            $query->where('outcome', $filters['outcome']);
        }
        if ($filters['agent'] === 'ai') {
            $query->whereNull('counsellorId');
        }
        if ($filters['agent'] === 'staff') {
            $query->whereNotNull('counsellorId');
        }
        if ($filters['from'] !== '') {
            $query->where('startedAt', '>=', Carbon::parse($filters['from'], 'Asia/Kolkata')->startOfDay()->utc());
        }
        if ($filters['to'] !== '') {
            $query->where('startedAt', '<=', Carbon::parse($filters['to'], 'Asia/Kolkata')->endOfDay()->utc());
        }

        return $query;
    }

    private function historyFilters(Request $request): array
    {
        $per = (int) $request->query('per', 10);
        $status = (string) $request->query('status', '');

        return [
            'q' => trim((string) $request->query('q', '')),
            'status' => in_array($status, ['NOT_INTERESTED', 'CLOSED'], true) ? $status : '',
            'per' => in_array($per, [10, 20, 50], true) ? $per : 10,
        ];
    }

    private function historyQuery(Request $request)
    {
        $filters = $this->historyFilters($request);
        $query = $request->user()->scopeLeads()->history()->with('owner')->withCount('calls')->orderByDesc('updatedAt');
        if ($filters['q'] !== '') {
            $search = str_replace(['%', '_'], ['\\%', '\\_'], $filters['q']);
            $query->where(function ($inner) use ($search) {
                $inner->where('name', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->orWhere('city', 'like', "%{$search}%");
            });
        }
        if ($filters['status'] !== '') {
            $query->where('status', $filters['status']);
        }

        return $query;
    }

    private function messageFilters(Request $request): array
    {
        $per = (int) $request->query('per', 10);
        $status = (string) $request->query('status', '');

        return [
            'q' => trim((string) $request->query('q', '')),
            'status' => in_array($status, ['QUEUED', 'SENT', 'FAILED', 'SKIPPED'], true) ? $status : '',
            'per' => in_array($per, [10, 20, 50], true) ? $per : 10,
        ];
    }

    private function messageBase(Request $request)
    {
        $query = WhatsAppMessage::query();
        $user = $request->user();
        if (! $user->isAdmin()) {
            $query->whereIn('leadId', $user->scopeLeads()->pluck('id'));
        }

        return $query;
    }

    private function messageQuery(Request $request)
    {
        $filters = $this->messageFilters($request);
        $query = $this->messageBase($request)->with('lead')->orderByDesc('createdAt');
        if ($filters['q'] !== '') {
            $search = str_replace(['%', '_'], ['\\%', '\\_'], $filters['q']);
            $staffNumbers = Counsellor::where('name', 'like', "%{$search}%")->pluck('phone');
            $query->where(function ($inner) use ($search, $staffNumbers) {
                $inner->whereIn('toPhone', $staffNumbers)->orWhere('template', 'like', "%{$search}%")
                    ->orWhere('toPhone', 'like', "%{$search}%")
                    ->orWhereHas('lead', function ($lead) use ($search) {
                        $lead->where('name', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$search}%");
                    });
            });
        }
        if ($filters['status'] !== '') {
            $query->where('status', $filters['status']);
        }

        return $query;
    }

    private function csvCell(mixed $value): string
    {
        $text = (string) ($value ?? '');
        if (preg_match('/^[=+\-@]/', $text)) {
            return "'".$text;
        }

        return $text;
    }

    public function speakTts(Request $request)
    {
        $data = $request->validate([
            'text' => ['required', 'string', 'max:1200'],
            'role' => ['nullable', 'string', 'in:agent,customer'],
            'speaker' => ['nullable', 'string', 'in:kavya,grok_ara,grok_eve,ishita,ishita_lively,ishita_studio,suhani,shreya,tanya,shruti,priya,simran,ritu,roopa,aditya,rahul'],
        ]);
        $rawText = trim(preg_replace('/\s*[—–]+\s*/u', ', ', $data['text']) ?? $data['text']);
        if ($rawText === '') {
            return response()->json(['ok' => false], 422);
        }

        $role = ($data['role'] ?? 'agent') === 'customer' ? 'customer' : 'agent';
        $requestedSpeaker = trim((string) ($data['speaker'] ?? 'kavya')) ?: 'kavya';
        $lang = preg_match('/[\x{0B00}-\x{0B7F}]/u', $rawText)
            ? 'od-IN'
            : (preg_match('/[\x{0900}-\x{097F}]/u', $rawText) ? 'hi-IN' : 'en-IN');

        $plan = \App\Services\VoiceDirector::plan($rawText, $role === 'customer');
        $prosody = $plan;
        $shapedText = $this->shapeConversationalText($plan['plain']);

        // Realistic human voice first: emotion-directed Grok TTS for Kavya and studio voices.
        // Falls through to Sarvam bulbul v4 when xAI is unavailable or the line is Odia.
        if ($role === 'agent'
            && in_array($requestedSpeaker, ['kavya', 'grok_ara', 'grok_eve', 'ishita_studio'], true)
            && $plan['expressiveLanguage'] !== null) {
            $xaiAudio = $this->synthesizeXaiTts($plan, $requestedSpeaker);
            if ($xaiAudio !== null) {
                return response()->json([
                    'ok' => true,
                    'audio' => $xaiAudio,
                    'mime' => 'audio/mpeg',
                    'engine' => 'xai',
                    'emotion' => $plan['emotion'],
                ]);
            }
        }

        $key = trim((string) env('SARVAM_TTS_API_KEY', env('SARVAM_API_KEY', '')));
        if ($key === '') {
            return response()->json(['ok' => false]);
        }

        $v4Map = [
            'kavya' => 'kavya_hi_conversational',
            'ishita' => 'ishita_enhi_companion',
            'ishita_lively' => 'ishita_hi_social',
            'ishita_studio' => 'ishita_enhi_companion',
            'ritu' => 'ritu_hi_customer_warm',
            'shreya' => 'shreya_hi_conversational',
            'simran' => 'simran_enhi_companion',
            'suhani' => 'suhani_hi_social',
            'roopa' => 'roopa_hi_conversational',
            'tanya' => 'tanya_hi_narration',
            'shruti' => 'shruti_hi_edtech',
            'priya' => 'priya_hi_recovery',
        ];
        $v4Speaker = $role === 'customer'
            ? 'aditya_hi_conversational'
            : ($v4Map[$requestedSpeaker] ?? 'kavya_hi_conversational');

        $cacheKey = 'tts_v4_human_v2_'.sha1($v4Speaker.'|'.$lang.'|'.$prosody['pace'].'|'.$prosody['temperature'].'|'.$shapedText);
        $result = \Illuminate\Support\Facades\Cache::remember($cacheKey, now()->addHours(24), function () use ($key, $shapedText, $lang, $v4Speaker, $requestedSpeaker, $role, $prosody) {
            // Primary: bulbul:v4-flash conversational personas at 48kHz without artificial pitch warp
            $v4Payload = [
                'text' => $shapedText,
                'language_code' => $lang,
                'speaker' => $v4Speaker,
                'model' => 'bulbul:v4-flash',
                'pace' => $prosody['pace'],
                'temperature' => $prosody['temperature'],
                'enable_preprocessing' => true,
                'speech_sample_rate' => 48000,
                'output_audio_codec' => 'mp3',
            ];
            $res = \Illuminate\Support\Facades\Http::withHeaders([
                'api-subscription-key' => $key,
                'Content-Type' => 'application/json',
            ])->timeout(15)->post('https://api.sarvam.ai/text-to-speech', $v4Payload);

            $b64 = $res->successful() ? $res->json('audios.0') : null;
            if (is_string($b64) && $b64 !== '') {
                return ['audio' => $b64, 'mime' => 'audio/mpeg'];
            }

            // Fallback: bulbul:v3 only if v4-flash failed upstream
            $v3Speaker = $role === 'customer'
                ? 'aditya'
                : (in_array($requestedSpeaker, ['grok_ara', 'grok_eve', 'ishita_studio'], true)
                    ? 'ishita'
                    : ($requestedSpeaker === 'ishita_lively' ? 'ishita' : $requestedSpeaker));
            $v3Res = \Illuminate\Support\Facades\Http::withHeaders([
                'api-subscription-key' => $key,
                'Content-Type' => 'application/json',
            ])->timeout(15)->post('https://api.sarvam.ai/text-to-speech', [
                'text' => $shapedText,
                'language_code' => $lang,
                'target_language_code' => $lang,
                'speaker' => $v3Speaker,
                'model' => 'bulbul:v3',
                'pace' => $prosody['pace'],
                'temperature' => $prosody['temperature'],
                'enable_preprocessing' => true,
                'speech_sample_rate' => 24000,
            ]);
            $fallbackB64 = $v3Res->successful() ? $v3Res->json('audios.0') : null;

            return is_string($fallbackB64) && $fallbackB64 !== '' ? ['audio' => $fallbackB64, 'mime' => 'audio/wav'] : null;
        });

        if (! is_array($result) || empty($result['audio'])) {
            return response()->json(['ok' => false]);
        }

        return response()->json([
            'ok' => true,
            'audio' => $result['audio'],
            'mime' => $result['mime'] ?? 'audio/mpeg',
        ]);
    }

    private function shapeConversationalText(string $text): string
    {
        $clean = trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
        $clean = preg_replace('/\s*;\s*/u', ', ', $clean) ?? $clean;
        // Gentle breathing comma after conversational openers when unpunctuated
        $clean = preg_replace('/^(जी|अच्छा|हाँ|हां|देखिए|सुनिए|बिल्कुल)\s+(?![,।.?!])/u', '$1, ', $clean) ?? $clean;
        $clean = preg_replace('/([।.?!])\s+(जी|अच्छा|हाँ|हां|देखिए)\s+(?![,।.?!])/u', '$1 $2, ', $clean) ?? $clean;
        // Natural conversational ellipsis pause after empathetic or warm phrases
        $clean = preg_replace('/(नमस्ते|नमस्कार|जी,\s*बिल्कुल|बहुत अच्छा|माफ़ कीजिए|माफ कीजिए|मुझे समझ नहीं आया)[।.]\s+/u', '$1... ', $clean) ?? $clean;
        // Soft mid-sentence breath before Hindi transition clauses
        $clean = preg_replace('/([^\s,।.?!])\s+(तो मैं|लेकिन आप|तो आप)\s+/u', '$1, $2 ', $clean) ?? $clean;

        return trim($clean);
    }

    private function synthesizeXaiTts(array $plan, string $speaker): ?string
    {
        $xaiKey = trim((string) env('XAI_API_KEY', ''));
        if ($xaiKey === '' || $plan['expressiveLanguage'] === null) {
            return null;
        }
        $voiceId = match ($speaker) {
            'grok_eve' => 'eve',
            'ishita_studio' => 'iris',
            default => 'ara',
        };
        $tagged = $plan['expressive'];
        $language = $plan['expressiveLanguage'];
        $speed = max(0.7, min(1.5, (float) $plan['pace']));
        $cacheKey = 'tts_xai_directed_v3_'.sha1($voiceId.'|'.$language.'|'.$speed.'|'.$tagged);

        return \Illuminate\Support\Facades\Cache::remember($cacheKey, now()->addHours(24), function () use ($xaiKey, $voiceId, $language, $speed, $tagged) {
            try {
                $res = \Illuminate\Support\Facades\Http::withToken($xaiKey)
                    ->timeout(20)
                    ->post('https://api.x.ai/v1/tts', [
                        'text' => $tagged,
                        'voice_id' => $voiceId,
                        'language' => $language,
                        'speed' => $speed,
                        'text_normalization' => true,
                        'output_format' => ['codec' => 'mp3', 'sample_rate' => 44100, 'bit_rate' => 128000],
                    ]);
            } catch (\Illuminate\Http\Client\ConnectionException) {
                return null;
            }

            if (! $res->successful() || $res->body() === '') {
                return null;
            }

            return base64_encode($res->body());
        });
    }
}




