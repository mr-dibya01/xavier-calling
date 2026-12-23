<?php

namespace App\Http\Controllers;

use App\Models\Call;
use App\Models\Campaign;
use App\Models\CampusVisit;
use App\Models\Counsellor;
use App\Models\DialJob;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\Setting;
use App\Models\User;
use App\Services\Intake;
use App\Support\Access;
use App\Support\Desk;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class AdminController extends Controller
{
    public function home()
    {
        $ist = Carbon::now('Asia/Kolkata');
        $year = (int) $ist->year;
        $dayStart = $ist->copy()->startOfDay()->utc();
        $dayEnd = $ist->copy()->endOfDay()->utc();
        $yesterdayStart = $ist->copy()->subDay()->startOfDay()->utc();
        $weekStart = $ist->copy()->startOfWeek()->utc();
        $prevWeekStart = $ist->copy()->startOfWeek()->subWeek()->utc();

        $totalLeads = Lead::query()->count();
        $leadsThisWeek = Lead::query()->where('createdAt', '>=', $weekStart)->count();
        $leadsLastWeek = Lead::query()->whereBetween('createdAt', [$prevWeekStart, $weekStart])->count();
        $enrolled = Lead::query()->where('status', 'ENROLLED')->count();
        $target = Desk::target();
        $callsToday = Call::query()->whereBetween('startedAt', [$dayStart, $dayEnd])->count();
        $callsYesterday = Call::query()->whereBetween('startedAt', [$yesterdayStart, $dayStart])->count();
        $overdue = FollowUp::query()->overdue(Carbon::now())->count();
        $overdueNew = FollowUp::query()->overdue(Carbon::now())->where('dueAt', '>=', Carbon::now()->subDay())->count();
        $counsellors = Counsellor::query()->orderBy('name')->get();
        $available = $counsellors->where('available', true)->count();
        $running = Campaign::query()->where('status', 'RUNNING')->orderByDesc('updatedAt')->get();

        $monthStart = $ist->copy()->startOfMonth()->utc();
        $openLeads = Lead::query()->whereNotIn('status', ['ENROLLED', 'CLOSED'])->count();
        $openWeek = Lead::query()->whereNotIn('status', ['ENROLLED', 'CLOSED'])->where('createdAt', '>=', $weekStart)->count();
        $openLastWeek = Lead::query()->whereNotIn('status', ['ENROLLED', 'CLOSED'])->whereBetween('createdAt', [$prevWeekStart, $weekStart])->count();
        $hotLeads = Lead::query()->where('score', 'HOT')->whereNotIn('status', ['NOT_INTERESTED', 'CLOSED'])->count();
        $hotWeek = Lead::query()->where('score', 'HOT')->where('createdAt', '>=', $weekStart)->count();
        $hotLastWeek = Lead::query()->where('score', 'HOT')->whereBetween('createdAt', [$prevWeekStart, $weekStart])->count();
        $visitsWeek = CampusVisit::query()->where('createdAt', '>=', $weekStart)->count();
        $visitsLastWeek = CampusVisit::query()->whereBetween('createdAt', [$prevWeekStart, $weekStart])->count();
        $visitsPending = CampusVisit::query()->where('status', 'REQUESTED')->count();
        $unassignedHot = Lead::query()->where('score', 'HOT')->whereNull('ownerId')->whereNotIn('status', ['ENROLLED', 'CLOSED', 'NOT_INTERESTED'])->count();
        $activeCalls = Call::query()->whereIn('status', ['QUEUED', 'RINGING', 'IN_PROGRESS'])->count();
        $completedToday = Call::query()->where('status', 'COMPLETED')->whereBetween('startedAt', [$dayStart, $dayEnd])->count();
        $completedYesterday = Call::query()->where('status', 'COMPLETED')->whereBetween('startedAt', [$yesterdayStart, $dayStart])->count();
        $failedToday = Call::query()->where('status', 'FAILED')->whereBetween('startedAt', [$dayStart, $dayEnd])->count();
        $failedYesterday = Call::query()->where('status', 'FAILED')->whereBetween('startedAt', [$yesterdayStart, $dayStart])->count();
        $contacted = Lead::query()->whereNotIn('status', ['NEW'])->count();
        $interested = Lead::query()->whereIn('status', ['INTERESTED', 'FOLLOW_UP', 'TRANSFERRED', 'ENROLLED'])->count();
        $visitLeads = (int) CampusVisit::query()->selectRaw('count(distinct leadId) as total')->value('total');
        $botOn = filled(env('SARVAM_API_KEY')) || filled(env('EXOTEL_API_KEY')) || filled(env('EXOTEL_SID'));

        $sourceCounts = Lead::query()->where('createdAt', '>=', $monthStart)->get(['source'])
            ->groupBy(fn (Lead $lead) => Desk::sourceLabel($lead->source))
            ->map->count();
        $sourceOrder = ['Website', 'QR', 'Referral', 'Facebook', 'Instagram', 'Google', 'Shiksha', 'CollegeDunia', 'CollegeDekho', 'Walk-in'];
        $sourceColors = ['#3b82f6', '#22c55e', '#eab308', '#8b5cf6', '#ec4899', '#0ea5e9', '#94a3b8', '#14b8a6', '#f43f5e', '#f97316'];
        $sourceMonthTotal = max(1, (int) $sourceCounts->sum());
        $sources = [];
        foreach ($sourceOrder as $i => $label) {
            $total = (int) ($sourceCounts[$label] ?? 0);
            $sources[] = [
                'label' => $label,
                'total' => $total,
                'pct' => (int) round(($total / $sourceMonthTotal) * 100),
                'color' => $sourceColors[$i % count($sourceColors)],
            ];
        }
        $sourceMax = max(1, collect($sources)->max('total'));
        $funnel = [
            ['label' => 'Enquiries', 'total' => $totalLeads, 'color' => '#1d4ed8'],
            ['label' => 'Contacted', 'total' => $contacted, 'color' => '#38bdf8'],
            ['label' => 'Interested', 'total' => $interested, 'color' => '#7c3aed'],
            ['label' => 'Campus visit', 'total' => $visitLeads, 'color' => '#f59e0b'],
            ['label' => 'Admitted', 'total' => $enrolled, 'color' => '#8b5cf6'],
        ];
        $funnelMax = max(1, $totalLeads);
        $recentLeads = Lead::query()->with('owner')->orderByDesc('updatedAt')->limit(6)->get()->map(function (Lead $lead) {
            return [
                'id' => $lead->id,
                'name' => $lead->name,
                'phone' => $lead->phone,
                'source' => Desk::sourceLabel($lead->source),
                'owner' => $lead->owner->name ?? 'Unassigned',
                'score' => $lead->score,
                'status' => $lead->status,
                'when' => Desk::ago($lead->updatedAt),
            ];
        })->values();

        $monthly = array_fill(1, 12, 0);
        foreach (Lead::query()->where('status', 'ENROLLED')->get(['createdAt']) as $lead) {
            $when = Carbon::parse($lead->createdAt)->timezone('Asia/Kolkata');
            if ((int) $when->year === $year) {
                $monthly[(int) $when->month]++;
            }
        }
        $cumulative = [];
        $runningTotal = 0;
        $through = (int) $ist->month;
        for ($m = 1; $m <= $through; $m++) {
            $runningTotal += $monthly[$m];
            $cumulative[] = $runningTotal;
        }

        $statusOrder = [
            'CONTACTED' => ['Contacted', '#3b82f6'],
            'INTERESTED' => ['Interested', '#8b5cf6'],
            'FOLLOW_UP' => ['Follow-up', '#eab308'],
            'ENROLLED' => ['Enrolled', '#22c55e'],
            'NEW' => ['New', '#14b8a6'],
            'TRANSFERRED' => ['Transferred', '#f97316'],
            'NOT_INTERESTED' => ['Not interested', '#ef4444'],
            'CLOSED' => ['Closed', '#94a3b8'],
        ];
        $statusCounts = Lead::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $statuses = [];
        foreach ($statusOrder as $key => [$label, $color]) {
            $statuses[] = ['key' => $key, 'label' => $label, 'color' => $color, 'total' => (int) ($statusCounts[$key] ?? 0)];
        }

        $campaigns = Campaign::query()->orderByDesc('createdAt')->limit(4)->get();
        $jobs = DialJob::query()->whereIn('campaignId', $campaigns->pluck('id'))->get(['campaignId', 'status']);
        $campaignRows = $campaigns->map(function (Campaign $campaign) use ($jobs) {
            $mine = $jobs->where('campaignId', $campaign->id);
            $done = $mine->where('status', 'DONE')->count();
            $total = $mine->count();

            return [
                'id' => $campaign->id,
                'name' => $campaign->name,
                'status' => $campaign->status,
                'started' => $campaign->createdAt ? Carbon::parse($campaign->createdAt)->timezone('Asia/Kolkata')->format('d M Y') : '—',
                'done' => $done,
                'total' => $total,
                'pct' => $total === 0 ? 0 : (int) round(($done / $total) * 100),
            ];
        })->values();

        $pct = fn (int $part, int $whole) => $whole > 0 ? (int) round(($part / $whole) * 100) : 0;
        $leadsToday = Lead::query()->whereBetween('createdAt', [$dayStart, $dayEnd])->count();
        $admittedToday = Lead::query()->where('status', 'ENROLLED')->whereBetween('updatedAt', [$dayStart, $dayEnd])->count();
        $connectedToday = Call::query()->where('status', 'COMPLETED')->whereBetween('startedAt', [$dayStart, $dayEnd])->count();
        $visitsBookedToday = CampusVisit::query()->where('status', 'BOOKED')->whereBetween('createdAt', [$dayStart, $dayEnd])->count();
        $visitsCompletedToday = CampusVisit::query()->whereNotIn('status', ['REQUESTED', 'BOOKED'])->whereBetween('scheduledAt', [$dayStart, $dayEnd])->count();
        $adSpend = (float) Setting::value('adSpend', '0');
        $cost = function (float $spend, int $count) {
            if ($count <= 0) {
                return null;
            }

            return (int) round($spend / $count);
        };
        $hotByOwner = Lead::query()->where('score', 'HOT')->selectRaw('ownerId, count(*) as total')->groupBy('ownerId')->pluck('total', 'ownerId');
        $admittedByOwner = Lead::query()->where('status', 'ENROLLED')->selectRaw('ownerId, count(*) as total')->groupBy('ownerId')->pluck('total', 'ownerId');
        $counsellorRows = $counsellors->map(function (Counsellor $counsellor) use ($hotByOwner, $admittedByOwner) {
            return [
                'name' => $counsellor->name,
                'hot' => (int) ($hotByOwner[$counsellor->id] ?? 0),
                'admitted' => (int) ($admittedByOwner[$counsellor->id] ?? 0),
            ];
        })->values();
        if ((int) ($hotByOwner[null] ?? $hotByOwner[''] ?? 0) || (int) ($admittedByOwner[null] ?? $admittedByOwner[''] ?? 0)) {
            $counsellorRows->push([
                'name' => 'Unassigned',
                'hot' => (int) ($hotByOwner[null] ?? $hotByOwner[''] ?? 0),
                'admitted' => (int) ($admittedByOwner[null] ?? $admittedByOwner[''] ?? 0),
            ]);
        }

        return view('admin.home', [
            'title' => 'Admin Panel',
            'board' => [
                'year' => $year,
                'yearLabel' => Desk::yearLabel(),
                'totalLeads' => $totalLeads,
                'leadsWeek' => $leadsThisWeek,
                'leadsPrev' => $leadsLastWeek,
                'leadsDelta' => Desk::delta($leadsThisWeek, $leadsLastWeek),
                'enrolled' => $enrolled,
                'target' => $target,
                'seatPct' => $pct($enrolled, $target),
                'callsToday' => $callsToday,
                'callsDelta' => Desk::delta($callsToday, $callsYesterday),
                'overdue' => $overdue,
                'overdueNew' => $overdueNew,
                'counsellorCount' => $counsellors->count(),
                'available' => $available,
                'runningCount' => $running->count(),
                'runningName' => $running->first()?->name ?? 'None running',
                'sources' => $sources,
                'sourceMax' => $sourceMax,
                'months' => array_map(fn ($m) => Carbon::create($year, $m, 1)->format('M'), range(1, $through)),
                'monthly' => $cumulative,
                'statuses' => $statuses,
                'collegeName' => Setting::value('collegeName', 'Xavier Hotel Management'),
                'calling' => Setting::value('callingStart', '9').':00–'.Setting::value('callingEnd', '20').':00',
                'clockDate' => $ist->format('l, d M Y'),
                'clockTime' => $ist->format('g:i A'),
                'openLeads' => $openLeads,
                'openDelta' => Desk::delta($openWeek, $openLastWeek),
                'openWeek' => $openWeek,
                'hotLeads' => $hotLeads,
                'hotDelta' => Desk::delta($hotWeek, $hotLastWeek),
                'hotWeek' => $hotWeek,
                'visitsWeek' => $visitsWeek,
                'visitsDelta' => Desk::delta($visitsWeek, $visitsLastWeek),
                'seatsLeft' => max(0, $target - $enrolled),
                'funnel' => $funnel,
                'funnelMax' => $funnelMax,
                'activeCalls' => $activeCalls,
                'completedToday' => $completedToday,
                'completedDelta' => Desk::delta($completedToday, $completedYesterday),
                'failedToday' => $failedToday,
                'failedDelta' => Desk::delta($failedToday, $failedYesterday),
                'botOn' => $botOn,
                'leadsToday' => $leadsToday,
                'admittedToday' => $admittedToday,
                'connectedToday' => $connectedToday,
                'visitsBookedToday' => $visitsBookedToday,
                'visitsCompletedToday' => $visitsCompletedToday,
                'costPerLead' => $cost($adSpend, $leadsToday),
                'costPerAdmission' => $cost($adSpend, $admittedToday),
                'counsellorRows' => $counsellorRows,
                'recentLeads' => $recentLeads,
                'attention' => [
                    ['label' => 'Overdue Follow-ups', 'hint' => $overdueNew.' students need a callback', 'count' => $overdue, 'href' => '/employee/follow-ups', 'tone' => 'rose', 'icon' => 'clock'],
                    ['label' => 'Unassigned Hot Leads', 'hint' => 'New hot leads to assign', 'count' => $unassignedHot, 'href' => '/admin/allocation', 'tone' => 'orange', 'icon' => 'flame'],
                    ['label' => 'Failed Calls', 'hint' => 'Calls failed today', 'count' => $failedToday, 'href' => '/employee/calls', 'tone' => 'red', 'icon' => 'phone'],
                    ['label' => 'Pending Campus Visit Confirmation', 'hint' => 'Visits not confirmed yet', 'count' => $visitsPending, 'href' => '/employee/visits', 'tone' => 'violet', 'icon' => 'pin'],
                ],
            ],
            'people' => User::query()->with('counsellor')->orderBy('name')->limit(6)->get(),
            'allocLeads' => Lead::query()->with('owner')->whereNotIn('status', ['ENROLLED', 'CLOSED'])->orderByDesc('updatedAt')->limit(8)->get(),
            'allocCounsellors' => $counsellors,
            'campaignRows' => $campaignRows,
        ]);
    }

    public function employees()
    {
        $counsellors = Counsellor::query()->orderBy('name')->get();
        $lastActive = $counsellors->isEmpty()
            ? collect()
            : Call::query()
                ->whereIn('counsellorId', $counsellors->pluck('id'))
                ->selectRaw('counsellorId, MAX(startedAt) as lastAt')
                ->groupBy('counsellorId')
                ->pluck('lastAt', 'counsellorId');

        return view('admin.employees', [
            'pending' => User::query()->with('counsellor')->where('approved', false)->orderByDesc('createdAt')->get(),
            'users' => User::query()->with('counsellor')->where('approved', true)->orderBy('name')->get(),
            'counsellors' => $counsellors,
            'lastActive' => $lastActive,
        ]);
    }

    public function storeEmployee(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'email' => ['required', 'email', 'max:120'],
            'password' => ['required', 'string', 'min:12'],
            'role' => ['required', 'in:ADMIN,COUNSELLOR'],
            'phone' => ['nullable', 'string', 'max:20'],
        ]);
        $email = strtolower($data['email']);
        if (User::query()->where('email', $email)->exists()) {
            return back()->withErrors(['email' => 'That email already has a login.'])->withInput();
        }
        $counsellorId = null;
        if ($data['role'] === 'COUNSELLOR') {
            if (! $data['phone']) {
                return back()->withErrors(['phone' => 'A counsellor needs a phone number.'])->withInput();
            }
            $counsellorId = Desk::id();
            Counsellor::query()->create([
                'id' => $counsellorId,
                'name' => $data['name'],
                'phone' => $data['phone'],
                'available' => true,
                'createdAt' => Carbon::now(),
            ]);
        }
        User::query()->create([
            'id' => Desk::id(),
            'name' => $data['name'],
            'email' => $email,
            'passwordHash' => password_hash($data['password'], PASSWORD_BCRYPT),
            'role' => $data['role'],
            'counsellorId' => $counsellorId,
            'approved' => true,
            'createdAt' => Carbon::now(),
        ]);

        return back()->with('status', 'Employee login created.');
    }

    public function approveEmployee(Request $request, string $id)
    {
        $user = User::query()->where('approved', false)->findOrFail($id);
        $user->update(['approved' => true]);
        if ($user->counsellorId) {
            Counsellor::query()->where('id', $user->counsellorId)->update(['available' => true]);
        }
        $message = $user->name.' can now sign in.';

        if ($request->expectsJson()) {
            return response()->json(['message' => $message, 'user' => $this->accessUserPayload($user->refresh())]);
        }

        return back()->with('status', $message);
    }

    public function declineEmployee(Request $request, string $id)
    {
        $user = User::query()->with('counsellor')->where('approved', false)->findOrFail($id);
        $counsellor = $user->counsellor;
        if ($counsellor && $counsellor->leads()->exists()) {
            $message = $user->name.' already has leads, so the request cannot be deleted.';

            if ($request->expectsJson()) {
                return response()->json(['message' => $message], 422);
            }

            return back()->withErrors(['pending' => $message]);
        }
        $counsellorId = $user->counsellorId;
        $user->delete();
        if ($counsellorId) {
            Counsellor::query()->where('id', $counsellorId)->delete();
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => 'Staff request declined.', 'id' => $id]);
        }

        return back()->with('status', 'Staff request declined.');
    }

    private function accessUserPayload(User $user): array
    {
        $keys = $user->permissionKeys();
        $extras = $user->extraPermissionKeys();
        $summary = $user->isAdmin()
            ? 'All '.count($keys).' permissions'
            : ($user->usesCustomAccess()
                ? count($keys).' selected'.(count($extras) ? ' · '.count($extras).' extra' : '')
                : 'Counsellor default ('.count(Access::defaults('COUNSELLOR')).')');

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
            'roleLabel' => $user->isAdmin() ? 'Admin' : 'Counsellor',
            'approved' => (bool) $user->approved,
            'hasCounsellor' => (bool) $user->counsellorId,
            'keys' => $keys,
            'count' => count($keys),
            'extraCount' => count($extras),
            'summary' => $summary,
            'initials' => collect(explode(' ', (string) $user->name))->map(fn ($w) => mb_substr($w, 0, 1))->take(2)->implode(''),
        ];
    }

    public function saveCounsellor(Request $request, string $id)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'phone' => ['required', 'string', 'max:20'],
        ]);
        Counsellor::query()->findOrFail($id)->update([
            'name' => $data['name'],
            'phone' => $data['phone'],
            'available' => $request->boolean('available'),
        ]);

        return back()->with('status', 'Counsellor saved.');
    }

    public function allocation(Request $request)
    {
        $owner = $request->query('owner');
        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'owner' => in_array($owner, ['unassigned', 'assigned'], true) ? $owner : '',
        ];
        $open = Lead::query()->whereNotIn('status', ['ENROLLED', 'CLOSED', 'NOT_INTERESTED']);
        $counts = [
            'open' => (clone $open)->count(),
            'unassigned' => (clone $open)->whereNull('ownerId')->count(),
            'assigned' => (clone $open)->whereNotNull('ownerId')->count(),
        ];
        $query = (clone $open)->with('owner')->orderBy('name');
        if ($filters['q'] !== '') {
            $search = str_replace(['%', '_'], ['\\%', '\\_'], $filters['q']);
            $query->where(function ($inner) use ($search) {
                $inner->where('name', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->orWhere('city', 'like', "%{$search}%");
            });
        }
        if ($filters['owner'] === 'unassigned') {
            $query->whereNull('ownerId');
        } elseif ($filters['owner'] === 'assigned') {
            $query->whereNotNull('ownerId');
        }
        $load = (clone $open)->whereNotNull('ownerId')
            ->selectRaw('ownerId, count(*) as c')
            ->groupBy('ownerId')
            ->pluck('c', 'ownerId');

        return view('admin.allocation', [
            'leads' => $query->limit(300)->get(),
            'counsellors' => Counsellor::query()->orderBy('name')->get(),
            'filters' => $filters,
            'counts' => $counts,
            'load' => $load,
        ]);
    }

    public function assign(Request $request)
    {
        $data = $request->validate([
            'counsellorId' => ['required', 'string'],
            'leadIds' => ['required', 'array', 'min:1'],
            'leadIds.*' => ['string'],
        ]);
        Counsellor::query()->findOrFail($data['counsellorId']);
        Lead::query()->whereIn('id', $data['leadIds'])->update(['ownerId' => $data['counsellorId']]);

        return back()->with('status', count($data['leadIds']).' lead(s) allocated.');
    }

    public function permissions()
    {
        $users = User::query()->with('counsellor')->orderBy('name')->get();
        $monthStart = Carbon::now('Asia/Kolkata')->startOfMonth()->utc();

        return view('admin.permissions', [
            'catalog' => Access::GROUPS,
            'counsellorDefaults' => Access::COUNSELLOR,
            'locked' => Access::locked(),
            'pagesByKey' => Access::pagesByKey(),
            'users' => $users,
            'pending' => $users->where('approved', false)->values(),
            'admins' => $users->where('role', 'ADMIN')->where('approved', true)->values(),
            'counsellors' => $users->where('role', 'COUNSELLOR')->where('approved', true)->values(),
            'activeCount' => $users->where('approved', true)->count(),
            'newThisMonth' => $users->filter(fn ($user) => $user->createdAt && Carbon::parse($user->createdAt)->gte($monthStart))->count(),
            'editId' => request('edit'),
            'tab' => in_array(request('tab'), ['catalog', 'users', 'pending', 'log'], true) ? request('tab') : 'catalog',
        ]);
    }

    public function storeAccessUser(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'email' => ['required', 'email', 'max:120'],
            'password' => ['required', 'string', 'min:12'],
            'role' => ['required', 'in:ADMIN,COUNSELLOR'],
            'phone' => ['nullable', 'string', 'max:20'],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string'],
        ]);
        $email = strtolower($data['email']);
        if (User::query()->where('email', $email)->exists()) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'That email already has a login.', 'errors' => ['email' => ['That email already has a login.']]], 422);
            }

            return back()->withErrors(['email' => 'That email already has a login.'])->withInput();
        }
        $counsellorId = null;
        if ($data['role'] === 'COUNSELLOR') {
            if (! trim((string) ($data['phone'] ?? ''))) {
                if ($request->expectsJson()) {
                    return response()->json(['message' => 'A counsellor needs a phone number.', 'errors' => ['phone' => ['A counsellor needs a phone number.']]], 422);
                }

                return back()->withErrors(['phone' => 'A counsellor needs a phone number.'])->withInput();
            }
            $counsellorId = Desk::id();
            Counsellor::query()->create([
                'id' => $counsellorId,
                'name' => $data['name'],
                'phone' => $data['phone'],
                'available' => true,
                'createdAt' => Carbon::now(),
            ]);
        }
        $permissions = null;
        if ($data['role'] === 'COUNSELLOR') {
            $keys = array_values(array_diff(array_intersect(Access::allKeys(), $data['permissions'] ?? []), Access::locked()));
            sort($keys);
            $defaults = Access::defaults('COUNSELLOR');
            sort($defaults);
            $permissions = $keys === $defaults ? null : $keys;
        }
        $user = User::query()->create([
            'id' => Desk::id(),
            'name' => $data['name'],
            'email' => $email,
            'passwordHash' => password_hash($data['password'], PASSWORD_BCRYPT),
            'role' => $data['role'],
            'counsellorId' => $counsellorId,
            'permissions' => $permissions,
            'approved' => true,
            'createdAt' => Carbon::now(),
        ]);

        $message = $user->name.' can sign in as '.($user->role === 'ADMIN' ? 'Admin' : 'Counsellor').'.';

        if ($request->expectsJson()) {
            return response()->json(['message' => $message, 'user' => $this->accessUserPayload($user)], 201);
        }

        return redirect('/admin/permissions?tab=users&edit='.$user->id.'#edit-'.$user->id)
            ->with('status', $message);
    }

    public function saveAccess(Request $request, string $id)
    {
        $data = $request->validate([
            'role' => ['required', 'in:ADMIN,COUNSELLOR'],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string'],
        ]);
        $user = User::query()->findOrFail($id);
        $jsonError = function (string $message) use ($request) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $message, 'errors' => ['role' => [$message]]], 422);
            }

            return back()->withErrors(['role' => $message]);
        };
        if (! $user->approved) {
            return $jsonError($user->name.' is still waiting for Team Approve.');
        }
        if ($user->role === 'ADMIN' && $data['role'] !== 'ADMIN') {
            $admins = User::query()->where('role', 'ADMIN')->count();
            if ($admins <= 1) {
                return $jsonError('Keep at least one admin.');
            }
        }
        if ($data['role'] === 'COUNSELLOR' && ! $user->counsellorId) {
            return $jsonError($user->name.' has no counsellor profile, so that login stays an admin.');
        }
        $payload = ['role' => $data['role']];
        if ($data['role'] === 'ADMIN') {
            $payload['permissions'] = null;
        } else {
            $keys = array_values(array_diff(array_intersect(Access::allKeys(), $data['permissions'] ?? []), Access::locked()));
            sort($keys);
            $defaults = Access::defaults('COUNSELLOR');
            sort($defaults);
            $payload['permissions'] = $keys === $defaults ? null : $keys;
        }
        $user->update($payload);
        $message = 'Access saved for '.$user->name.'.';

        if ($request->expectsJson()) {
            return response()->json(['message' => $message, 'user' => $this->accessUserPayload($user->refresh())]);
        }

        return redirect('/admin/permissions?tab=users&edit='.$user->id.'#edit-'.$user->id)->with('status', $message);
    }

    public function campaigns()
    {
        return view('admin.campaigns', [
            'campaigns' => Campaign::query()->orderByDesc('createdAt')->get(),
            'jobs' => DialJob::query()
                ->with(['lead', 'campaign'])
                ->whereIn('status', ['PENDING', 'DIALING', 'FAILED'])
                ->orderBy('nextAttemptAt')
                ->limit(30)
                ->get(),
        ]);
    }

    public function setCampaign(Request $request, string $id)
    {
        $data = $request->validate(['status' => ['required', 'in:RUNNING,PAUSED']]);
        $campaign = Campaign::query()->findOrFail($id);
        if ($data['status'] === 'RUNNING') {
            $statuses = $campaign->audience === 'NEW' ? ['NEW'] : ($campaign->audience === 'INTERESTED' ? ['INTERESTED'] : ['NEW', 'INTERESTED']);
            $leads = Lead::query()->where('consent', true)->where('isTest', false)->whereIn('status', $statuses)->get();
            foreach ($leads as $lead) {
                $busy = DialJob::query()->where('leadId', $lead->id)->whereIn('status', ['PENDING', 'DIALING'])->exists();
                if ($busy) {
                    continue;
                }
                DialJob::query()->create([
                    'id' => Desk::id(),
                    'leadId' => $lead->id,
                    'campaignId' => $campaign->id,
                    'kind' => 'CAMPAIGN',
                    'status' => 'PENDING',
                    'nextAttemptAt' => Carbon::now(),
                ]);
            }
            $campaign->update(['status' => 'RUNNING']);
        } else {
            $campaign->update(['status' => 'PAUSED']);
            DialJob::query()->where('campaignId', $id)->where('kind', 'CAMPAIGN')->where('status', 'PENDING')->update([
                'status' => 'CANCELLED',
                'lastError' => 'Campaign paused',
            ]);
        }

        return back()->with('status', 'Campaign updated. Calls go out only from the voice service, inside 9:00–20:00 IST, and only when Exotel is configured.');
    }

    public function settings()
    {
        $map = Setting::query()->pluck('value', 'key');

        return view('admin.settings', ['map' => $map]);
    }

    public function saveSettings(Request $request)
    {
        $data = $request->validate([
            'collegeName' => ['required', 'string', 'max:120'],
            'collegeCity' => ['required', 'string', 'max:80'],
            'collegePhone' => ['nullable', 'string', 'max:20'],
            'collegeEmail' => ['nullable', 'email', 'max:120'],
            'collegeWebsite' => ['nullable', 'string', 'max:300'],
            'collegeAddress' => ['nullable', 'string', 'max:240'],
            'academicYear' => ['required', 'string', 'max:16'],
            'callingStart' => ['required', 'integer', 'min:9', 'max:20'],
            'callingEnd' => ['required', 'integer', 'min:10', 'max:20'],
            'exoPhone' => ['nullable', 'string', 'max:20'],
            'defaultLanguage' => ['required', 'in:or,hi,en'],
            'callVoice' => ['required', 'in:priya,anushka,vidya,neha,manisha,ritu,shubh,aditya,rahul,kabir,advait,arya'],
            'agentField' => ['required', 'string', 'max:80'],
            'admissionTarget' => ['required', 'integer', 'min:1', 'max:5000'],
            'adSpend' => ['nullable', 'numeric', 'min:0'],
            'brochureUrl' => ['nullable', 'string', 'max:300'],
            'catalogUrl' => ['nullable', 'string', 'max:300'],
            'eventsNote' => ['nullable', 'string', 'max:500'],
            'placementVideoUrl' => ['nullable', 'string', 'max:300'],
            'videoUrl' => ['nullable', 'string', 'max:300'],
            'feeSummary' => ['nullable', 'string', 'max:500'],
            'hostelSummary' => ['nullable', 'string', 'max:500'],
            'alumniStory' => ['nullable', 'string', 'max:500'],
            'scholarshipNote' => ['nullable', 'string', 'max:500'],
            'welcomeBody' => ['nullable', 'string', 'max:500'],
            'documentList' => ['nullable', 'string', 'max:500'],
        ]);
        if ($data['callingEnd'] <= $data['callingStart']) {
            return back()->withErrors(['callingEnd' => 'The calling window has to end after it starts.'])->withInput();
        }
        $data['voiceOpenChat'] = $request->boolean('voiceOpenChat') ? 'true' : 'false';
        foreach ($data as $key => $value) {
            DB::table('Setting')->updateOrInsert(['key' => $key], ['value' => (string) ($value ?? '')]);
        }

        return back()->with('status', 'Settings saved.');
    }

    public function import()
    {
        $counts = Lead::query()
            ->whereIn('source', ['shiksha', 'collegedunia', 'collegedekho'])
            ->selectRaw('source, count(*) as c')
            ->groupBy('source')
            ->pluck('c', 'source');

        return view('admin.import', [
            'counts' => $counts,
        ]);
    }

    public function scanImport(Request $request)
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:2048'],
            'source' => ['required', 'in:shiksha,collegedunia,collegedekho'],
        ]);
        $handle = fopen($request->file('file')->getRealPath(), 'r');
        $header = array_map(fn ($cell) => strtolower(trim((string) $cell)), fgetcsv($handle) ?: []);
        $rows = [];
        while (($row = fgetcsv($handle)) !== false) {
            $cells = [];
            foreach ($header as $index => $name) {
                if ($name === '') {
                    continue;
                }
                $cells[$name] = trim((string) ($row[$index] ?? ''));
            }
            if (implode('', $cells) !== '') {
                $rows[] = $cells;
            }
        }
        fclose($handle);

        $needed = ['name', 'phone', 'city', 'course', 'stream', 'percentage', 'consent'];
        $missing = array_values(array_filter($needed, fn ($name) => ! in_array($name, $header, true)));
        $seen = [];
        $phones = [];
        $classified = [];
        foreach ($rows as $cells) {
            $phone = \App\Services\Intake::phone($cells['phone'] ?? '');
            $consent = in_array(strtolower(trim((string) ($cells['consent'] ?? ''))), ['1', 'yes', 'true', 'y'], true);
            if (! $phone) {
                $status = 'bad';
            } elseif (isset($seen[$phone])) {
                $status = 'duplicate';
            } else {
                $seen[$phone] = true;
                $phones[] = $phone;
                $status = $consent ? 'ready' : 'quiet';
            }
            $classified[] = ['cells' => $cells, 'phone' => $phone, 'status' => $status];
        }
        $existing = $phones === []
            ? collect()
            : Lead::query()->whereIn('phone', $phones)->pluck('phone');
        $onDesk = array_fill_keys($existing->all(), true);
        $counts = ['ready' => 0, 'quiet' => 0, 'bad' => 0, 'duplicate' => 0, 'already' => 0];
        $preview = [];
        foreach ($classified as $item) {
            $status = $item['status'];
            if ($status === 'ready' && isset($onDesk[$item['phone']])) {
                $status = 'already';
            }
            $counts[$status]++;
            if (count($preview) < 8) {
                $cells = $item['cells'];
                $preview[] = [
                    'name' => $cells['name'] ?? '',
                    'phone' => $cells['phone'] ?? '',
                    'city' => $cells['city'] ?? '',
                    'course' => $cells['course'] ?? '',
                    'consent' => $cells['consent'] ?? '',
                    'status' => $status,
                ];
            }
        }

        return response()->json([
            'headers' => array_values(array_filter($header)),
            'missing' => $missing,
            'total' => count($rows),
            'counts' => $counts,
            'preview' => $preview,
            'canImport' => in_array('name', $header, true) && in_array('phone', $header, true),
        ]);
    }

    public function storeImport(Request $request)
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:2048'],
            'source' => ['required', 'in:shiksha,collegedunia,collegedekho'],
        ]);
        $handle = fopen($request->file('file')->getRealPath(), 'r');
        $header = fgetcsv($handle) ?: [];
        $header = array_map(fn ($cell) => strtolower(trim((string) $cell)), $header);
        $saved = 0;
        $skipped = 0;
        while (($row = fgetcsv($handle)) !== false) {
            $cells = [];
            foreach ($header as $index => $name) {
                $cells[$name] = $row[$index] ?? '';
            }
            $consent = in_array(strtolower(trim((string) ($cells['consent'] ?? ''))), ['1', 'yes', 'true', 'y'], true);
            $result = Intake::receive([
                'name' => $cells['name'] ?? 'New student',
                'phone' => $cells['phone'] ?? '',
                'city' => $cells['city'] ?? null,
                'course' => $cells['course'] ?? null,
                'stream' => $cells['stream'] ?? null,
                'percentage' => $cells['percentage'] ?? null,
                'consent' => $consent,
                'source' => $request->input('source'),
                'intake' => '2026-27',
            ]);
            if ($result['ok'] && $result['created']) {
                $saved++;
            } else {
                $skipped++;
            }
        }
        fclose($handle);

        return back()->with('status', "Imported {$saved} leads. Skipped {$skipped}.");
    }
}
