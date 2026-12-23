<?php

namespace App\Http\Controllers;

use App\Models\Call;
use App\Models\Counsellor;
use App\Models\Course;
use App\Models\FollowUp;
use App\Models\WhatsAppMessage;
use App\Support\Desk;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

class PanelController extends Controller
{
    public function index(Request $request)
    {
        $staff = auth()->user();
        $filters = $this->filters($request);
        $scope = $staff->scopeLeads();
        $leads = $this->apply($scope, $filters);
        $target = Desk::target();
        $enrolled = (clone $leads)->where('status', 'ENROLLED')->count();
        $courseSeats = $this->courseSeatBreakdown($scope);
        $target = $courseSeats->isNotEmpty() ? (int) $courseSeats->sum('seats') : Desk::target();
        $hour = (int) Carbon::now('Asia/Kolkata')->format('G');
        $hello = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
        $parts = collect(preg_split('/\s+/', trim((string) $staff->name)) ?: [])->filter();
        $first = $parts->first() ?: $staff->name;
        if (in_array(mb_strtolower((string) $first), ['admission', 'desk', 'staff', 'college', 'xavier'], true)) {
            $first = $parts->last() ?: $first;
        }
        $leadIds = (clone $leads)->pluck('id');
        $statusOrder = ['NEW', 'CONTACTED', 'INTERESTED', 'FOLLOW_UP', 'TRANSFERRED', 'ENROLLED', 'NOT_INTERESTED', 'CLOSED'];
        $statusColors = ['NEW' => '#2563eb', 'CONTACTED' => '#0891b2', 'INTERESTED' => '#16a34a', 'FOLLOW_UP' => '#d97706', 'TRANSFERRED' => '#7c3aed', 'ENROLLED' => '#db2777', 'NOT_INTERESTED' => '#e11d48', 'CLOSED' => '#64748b'];
        $scoreColors = ['HOT' => '#e11d48', 'WARM' => '#f59e0b', 'COLD' => '#0284c7', 'UNQUALIFIED' => '#94a3b8'];
        $statusCounts = (clone $leads)->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status');
        $scoreCounts = (clone $leads)->selectRaw('score, COUNT(*) as n')->groupBy('score')->pluck('n', 'score');
        $sourceCounts = (clone $leads)->selectRaw('source, COUNT(*) as n')->groupBy('source')->orderByDesc('n')->limit(6)->pluck('n', 'source');
        $statusMax = max(1, (int) $statusCounts->max());
        $sourceMax = max(1, (int) $sourceCounts->max());
        $week = [];
        $cursor = Carbon::now('Asia/Kolkata')->startOfDay()->subDays(6);
        for ($i = 0; $i < 7; $i++) {
            $day = $cursor->copy()->addDays($i);
            $week[] = [
                'label' => $day->format('D'),
                'count' => (clone $scope)->whereBetween('createdAt', [$day->copy()->utc(), $day->copy()->endOfDay()->utc()])->count(),
            ];
        }
        $weekMax = max(1, max(array_column($week, 'count')));
        $callsToday = $leadIds->isEmpty() ? 0 : Call::query()->whereIn('leadId', $leadIds)->where('startedAt', '>=', Carbon::now('Asia/Kolkata')->startOfDay()->utc())->count();

        return view('panels.home', [
            'filters' => $filters,
            'options' => [
                'courses' => (clone $scope)->whereNotNull('courseInterest')->where('courseInterest', '!=', '')->distinct()->orderBy('courseInterest')->pluck('courseInterest'),
                'sources' => (clone $scope)->whereNotNull('source')->where('source', '!=', '')->distinct()->orderBy('source')->pluck('source'),
                'cities' => (clone $scope)->whereNotNull('city')->where('city', '!=', '')->distinct()->orderBy('city')->pluck('city'),
                'streams' => (clone $scope)->whereNotNull('stream')->where('stream', '!=', '')->distinct()->orderBy('stream')->pluck('stream'),
                'owners' => Counsellor::query()->orderBy('name')->get(['id', 'name']),
            ],
            'rows' => (clone $leads)->with('owner')->orderByDesc('updatedAt')->limit(8)->get(),
            'total' => (clone $leads)->count(),
            'snap' => [
                'hello' => $hello,
                'firstName' => $first,
                'city' => Desk::collegeCity(),
                'year' => Desk::yearLabel(),
                'calling' => Desk::callingWindow(),
                'college' => Desk::collegeName(),
                'target' => $target,
                'enrolled' => $enrolled,
                'seatsLeft' => max(0, $target - $enrolled),
                'seatPct' => (int) round(($enrolled / max(1, $target)) * 100),
                'newLeads' => (clone $leads)->where('status', 'NEW')->count(),
                'hot' => (clone $leads)->where('score', 'HOT')->whereNotIn('status', ['NOT_INTERESTED', 'CLOSED'])->count(),
                'warm' => (clone $leads)->where('score', 'WARM')->count(),
                'cold' => (clone $leads)->where('score', 'COLD')->count(),
                'interested' => (clone $leads)->where('status', 'INTERESTED')->count(),
                'overdue' => FollowUp::query()->whereIn('leadId', $leadIds)->overdue()->count(),
                'queued' => WhatsAppMessage::query()->whereIn('leadId', $leadIds)->where('status', 'QUEUED')->count(),
                'callsToday' => $callsToday,
                'isAdmin' => $staff->canAccess('admin.panel'),
            ],
            'charts' => [
                'status' => collect($statusOrder)->map(fn ($status) => [
                    'key' => $status,
                    'label' => str_replace('_', ' ', $status),
                    'count' => (int) ($statusCounts[$status] ?? 0),
                    'pct' => (int) round((((int) ($statusCounts[$status] ?? 0)) / $statusMax) * 100),
                    'color' => $statusColors[$status],
                ])->all(),
                'scores' => collect(['HOT', 'WARM', 'COLD', 'UNQUALIFIED'])->map(fn ($score) => [
                    'label' => $score,
                    'count' => (int) ($scoreCounts[$score] ?? 0),
                    'color' => $scoreColors[$score],
                ])->all(),
                'sources' => (function () use ($sourceCounts, $sourceMax) {
                    $allSources = [
                        'whatsapp' => 'WhatsApp',
                        'phone_calls' => 'Phone Calls',
                        'social_media_ads' => 'Social Media Ads',
                        'facebook' => 'Facebook',
                        'instagram' => 'Instagram',
                        'google' => 'Google',
                        'website' => 'Website',
                        'referral' => 'Referral',
                        'walk-in' => 'Walk-in',
                        'qr' => 'QR',
                        'shiksha' => 'Shiksha',
                        'collegedunia' => 'CollegeDunia',
                        'collegedekho' => 'CollegeDekho',
                        'manual' => 'Manual',
                    ];
                    $normalizedCounts = [];
                    foreach ($sourceCounts as $rawSource => $count) {
                        $key = strtolower(trim((string) $rawSource));
                        if ($key === '') {
                            $key = 'other';
                        }
                        if (! array_key_exists($key, $allSources)) {
                            $allSources[$key] = Desk::sourceLabel($key);
                        }
                        $normalizedCounts[$key] = ($normalizedCounts[$key] ?? 0) + (int) $count;
                    }

                    return collect($allSources)->map(function ($label, $key) use ($normalizedCounts, $sourceMax) {
                        $count = (int) ($normalizedCounts[$key] ?? 0);

                        return [
                            'key' => $key,
                            'label' => $label,
                            'count' => $count,
                            'pct' => (int) round(($count / $sourceMax) * 100),
                        ];
                    })->sortByDesc('count')->values()->all();
                })(),
                'week' => $week,
                'weekMax' => $weekMax,
            ],
            'due' => $leadIds->isEmpty()
                ? collect()
                : FollowUp::query()->with('lead')->whereIn('leadId', $leadIds)->whereIn('status', FollowUp::ACTIVE_STATUSES)->orderBy('dueAt')->limit(50)->get()->unique('leadId')->take(5)->values(),
            'courseSeats' => $courseSeats,
        ]);
    }

    private function courseSeatBreakdown(Builder $scope)
    {
        $rows = Schema::hasTable('Course')
            ? Course::query()->orderBy('name')->get(['name', 'seats', 'duration'])
            : collect();

        if ($rows->isEmpty()) {
            $rows = collect([
                (object) ['name' => 'Bachelor of Hotel Management', 'seats' => '60', 'duration' => '3 years'],
                (object) ['name' => 'Master of Hotel Management', 'seats' => '30', 'duration' => '2 years'],
                (object) ['name' => 'Diploma in Hotel Management', 'seats' => '60', 'duration' => '1 year'],
                (object) ['name' => 'PG in Hotel Management', 'seats' => '60', 'duration' => '1.5 years'],
            ]);
        }

        $enrolledByCourse = (clone $scope)
            ->where('status', 'ENROLLED')
            ->get(['courseInterest'])
            ->map(fn ($lead) => $this->courseBucket((string) $lead->courseInterest))
            ->filter()
            ->countBy();

        $rank = ['bhm' => 1, 'mhm' => 2, 'diploma' => 3, 'pg' => 4];
        $short = [
            'bhm' => 'BHM',
            'mhm' => 'MHM',
            'diploma' => 'Diploma',
            'pg' => 'PG in HM',
        ];

        return $rows->map(function ($course) use ($enrolledByCourse, $rank, $short) {
            $name = (string) $course->name;
            $bucket = $this->courseBucket($name);
            $seats = max(0, (int) preg_replace('/\D+/', '', (string) ($course->seats ?? '0')));
            $filled = $bucket ? (int) ($enrolledByCourse[$bucket] ?? 0) : 0;
            $left = max(0, $seats - $filled);

            return [
                'name' => $name,
                'label' => $short[$bucket] ?? $name,
                'duration' => (string) ($course->duration ?? ''),
                'seats' => $seats,
                'filled' => $filled,
                'left' => $left,
                'pct' => $seats > 0 ? (int) round(($filled / $seats) * 100) : 0,
                'order' => $rank[$bucket] ?? 9,
            ];
        })->sortBy('order')->values();
    }

    private function courseBucket(string $value): ?string
    {
        $s = strtolower(trim($value));
        if ($s === '') {
            return null;
        }
        if (preg_match('/\bp\.?\s*g\.?\b|post[\s-]*graduate/', $s)) {
            return 'pg';
        }
        if (preg_match('/master|\bm\.?\s*h\.?\s*m\b/', $s)) {
            return 'mhm';
        }
        if (preg_match('/bachelor|\bb\.?\s*h\.?\s*m\b/', $s)) {
            return 'bhm';
        }
        if (str_contains($s, 'diploma')) {
            return 'diploma';
        }

        return null;
    }

    public function search(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        if (mb_strlen($q) < 2) {
            return response()->json(['leads' => []]);
        }
        $search = str_replace(['%', '_'], ['\\%', '\\_'], $q);
        $leads = $request->user()->scopeLeads()
            ->where(function ($inner) use ($search) {
                $inner->where('name', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->orWhere('city', 'like', "%{$search}%")
                    ->orWhere('courseInterest', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            })
            ->orderByDesc('updatedAt')
            ->limit(8)
            ->get(['id', 'name', 'phone', 'city', 'status', 'courseInterest']);

        return response()->json([
            'leads' => $leads->map(fn ($lead) => [
                'id' => $lead->id,
                'name' => $lead->name,
                'phone' => $lead->phone,
                'city' => $lead->city,
                'status' => str_replace('_', ' ', (string) $lead->status),
                'course' => $lead->courseInterest,
                'href' => '/employee/leads/'.$lead->id,
            ])->values(),
        ]);
    }

    private function filters(Request $request): array
    {
        $statuses = ['NEW', 'CONTACTED', 'INTERESTED', 'FOLLOW_UP', 'TRANSFERRED', 'NOT_INTERESTED', 'ENROLLED', 'CLOSED'];
        $scores = ['UNQUALIFIED', 'HOT', 'WARM', 'COLD'];
        $langs = ['OR', 'HI', 'EN', 'AUTO'];
        $status = (string) $request->query('status', '');
        $score = (string) $request->query('score', '');
        $language = (string) $request->query('language', '');

        return [
            'q' => trim((string) $request->query('q', '')),
            'status' => in_array($status, $statuses, true) ? $status : '',
            'score' => in_array($score, $scores, true) ? $score : '',
            'language' => in_array($language, $langs, true) ? $language : '',
            'course' => trim((string) $request->query('course', '')),
            'source' => trim((string) $request->query('source', '')),
            'city' => trim((string) $request->query('city', '')),
            'stream' => trim((string) $request->query('stream', '')),
            'owner' => trim((string) $request->query('owner', '')),
            'from' => $this->day($request->query('from')),
            'to' => $this->day($request->query('to')),
        ];
    }

    private function day(mixed $value): string
    {
        $value = trim((string) $value);
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return '';
        }

        return $value;
    }

    private function apply(Builder $scope, array $filters): Builder
    {
        $query = clone $scope;
        if ($filters['q'] !== '') {
            $search = str_replace(['%', '_'], ['\\%', '\\_'], $filters['q']);
            $query->where(function ($inner) use ($search) {
                $inner->where('name', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->orWhere('city', 'like', "%{$search}%")
                    ->orWhere('courseInterest', 'like', "%{$search}%");
            });
        }
        foreach (['status' => 'status', 'score' => 'score', 'language' => 'language', 'course' => 'courseInterest', 'source' => 'source', 'city' => 'city', 'stream' => 'stream'] as $key => $column) {
            if ($filters[$key] !== '') {
                $query->where($column, $filters[$key]);
            }
        }
        if ($filters['owner'] === 'none') {
            $query->whereNull('ownerId');
        } elseif ($filters['owner'] !== '') {
            $query->where('ownerId', $filters['owner']);
        }
        if ($filters['from'] !== '') {
            $query->where('createdAt', '>=', Carbon::parse($filters['from'], 'Asia/Kolkata')->startOfDay()->utc());
        }
        if ($filters['to'] !== '') {
            $query->where('createdAt', '<=', Carbon::parse($filters['to'], 'Asia/Kolkata')->endOfDay()->utc());
        }

        return $query;
    }
}
