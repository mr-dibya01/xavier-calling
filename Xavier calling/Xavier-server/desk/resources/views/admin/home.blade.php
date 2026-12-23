@extends('layouts.app')
@section('top')
<div class="x-date">
    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M8 3v4M16 3v4M3 10h18"/></svg>
    Academic Year {{ $board['yearLabel'] ?? '' }}
</div>
@endsection
@section('content')
@php
    $b = $board;
    $statusClass = [
        'NEW' => 'st-NEW',
        'CONTACTED' => 'st-CONTACTED',
        'INTERESTED' => 'st-INTERESTED',
        'FOLLOW_UP' => 'st-FOLLOW',
        'TRANSFERRED' => 'st-TRANSFERRED',
        'NOT_INTERESTED' => 'st-NO',
        'ENROLLED' => 'st-ENROLLED',
        'CLOSED' => 'st-CLOSED',
    ];
    $delta = function (?int $value, string $empty) {
        if ($value === null) {
            return $empty;
        }

        return '<span class="'.($value >= 0 ? 'up' : 'down').'">'.($value >= 0 ? '+' : '').$value.'% this week</span>';
    };
    $initials = function (?string $name) {
        $parts = preg_split('/\s+/', trim((string) $name)) ?: [];

        return strtoupper(mb_substr((string) ($parts[0] ?? '?'), 0, 1).mb_substr((string) ($parts[1] ?? ''), 0, 1));
    };
@endphp
<header class="ov-head">
    <div>
        <p>Admissions operations · {{ $b['yearLabel'] }}</p>
        <h2>{{ $b['collegeName'] ?? 'Xavier' }}</h2>
    </div>
    <div class="ov-head-right">
        <div class="ov-clock">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M8 3v4M16 3v4M3 10h18"/></svg>
            <div>
                <strong>{{ $b['clockDate'] }}</strong>
                <small>{{ $b['clockTime'] }} IST</small>
            </div>
        </div>
        <div class="ov-seats">
            @include('partials.admin-icon', ['name' => 'cap'])
            <div>
                <strong>{{ $b['seatsLeft'] }} seats remaining</strong>
                <small>{{ $b['enrolled'] }} / {{ $b['target'] }} filled</small>
            </div>
            <em>{{ $b['seatPct'] }}%</em>
        </div>
    </div>
</header>

<section class="ov-kpis">
    <a class="ov-kpi blue" href="/employee/leads">
        <i>@include('partials.admin-icon', ['name' => 'users'])</i>
        <small>Total Enquiries</small>
        <b>{{ number_format($b['totalLeads']) }}</b>
        {!! $delta($b['leadsDelta'], ($b['leadsWeek'] ?? 0).' this week') !!}
    </a>
    <a class="ov-kpi green" href="/employee/leads">
        <i>@include('partials.admin-icon', ['name' => 'file'])</i>
        <small>Open Leads</small>
        <b>{{ number_format($b['openLeads']) }}</b>
        {!! $delta($b['openDelta'], ($b['openWeek'] ?? 0).' this week') !!}
    </a>
    <a class="ov-kpi rose" href="/employee/leads?score=HOT">
        <i>@include('partials.admin-icon', ['name' => 'flame'])</i>
        <small>Hot Leads</small>
        <b>{{ number_format($b['hotLeads']) }}</b>
        {!! $delta($b['hotDelta'], ($b['hotWeek'] ?? 0).' this week') !!}
    </a>
    <a class="ov-kpi amber" href="/employee/follow-ups">
        <i>@include('partials.admin-icon', ['name' => 'clock'])</i>
        <small>Follow-ups Overdue</small>
        <b>{{ number_format($b['overdue']) }}</b>
        <span class="warn">Needs attention</span>
    </a>
    <a class="ov-kpi violet" href="/employee/visits">
        <i>@include('partials.admin-icon', ['name' => 'pin'])</i>
        <small>Campus Visits</small>
        <b>{{ number_format($b['visitsWeek']) }}</b>
        {!! $delta($b['visitsDelta'], 'this week') !!}
    </a>
    <a class="ov-kpi indigo" href="/employee/leads?status=ENROLLED">
        <i>@include('partials.admin-icon', ['name' => 'cap'])</i>
        <small>Seats Filled</small>
        <b>{{ $b['enrolled'] }} / {{ $b['target'] }}</b>
        <span class="ov-mini"><i style="width:{{ min(100, $b['seatPct']) }}%"></i></span>
    </a>
</section>

<section class="ov-strip">
    <article>
        <small>Team</small>
        <b>{{ $b['counsellorCount'] }}</b>
        <em>{{ $b['available'] }} available now</em>
    </article>
    <article>
        <small>Campaign</small>
        <b>{{ $b['runningCount'] }}</b>
        <em>{{ $b['runningName'] ?: 'None running' }}</em>
    </article>
    <article>
        <small>Leads today</small>
        <b>{{ number_format($b['leadsToday'] ?? 0) }}</b>
        <em>{{ number_format($b['admittedToday'] ?? 0) }} admitted</em>
    </article>
    <article>
        <small>Calls today</small>
        <b>{{ number_format($b['callsToday']) }}</b>
        @if ($b['callsDelta'] !== null)
            <em class="{{ $b['callsDelta'] >= 0 ? 'up' : 'down' }}">{{ $b['callsDelta'] >= 0 ? '+' : '' }}{{ $b['callsDelta'] }}% vs last week</em>
        @else
            <em>{{ number_format($b['connectedToday'] ?? 0) }} connected</em>
        @endif
    </article>
    <article>
        <small>Visits today</small>
        <b>{{ number_format($b['visitsBookedToday'] ?? 0) }}</b>
        <em>{{ number_format($b['visitsCompletedToday'] ?? 0) }} completed</em>
    </article>
    <article>
        <small>Cost</small>
        <b>{{ $b['costPerLead'] === null ? '—' : number_format($b['costPerLead']) }}</b>
        <em>{{ $b['costPerAdmission'] === null ? 'Not tracked yet' : number_format($b['costPerAdmission']).' per admission' }}</em>
    </article>
</section>

<section class="card ov-counsellors">
    <div class="card-h">
        <h2>Counsellor conversion</h2>
        <span class="muted">Hot leads and admissions this year</span>
    </div>
    <div class="ov-people">
        @forelse ($b['counsellorRows'] ?? [] as $row)
            <div class="ov-person">
                <i>{{ $initials($row['name']) }}</i>
                <div>
                    <strong>{{ $row['name'] }}</strong>
                    <div class="ov-pills">
                        <span class="hot">{{ $row['hot'] }} hot</span>
                        <span class="in">{{ $row['admitted'] }} admitted</span>
                    </div>
                </div>
            </div>
        @empty
            <p class="muted">No counsellors yet.</p>
        @endforelse
    </div>
</section>

<section class="ov-charts">
    <article class="card">
        <div class="card-h">
            <h2>Admission Funnel</h2>
            <span class="muted">This year</span>
        </div>
        <div class="ov-funnel">
            @foreach ($b['funnel'] as $row)
                <div>
                    <span>{{ $row['label'] }}</span>
                    <i><em style="width:{{ max(6, (int) round(($row['total'] / $b['funnelMax']) * 100)) }}%;background:{{ $row['color'] }}"></em></i>
                    <strong>{{ number_format($row['total']) }}</strong>
                </div>
            @endforeach
        </div>
    </article>
    <article class="card">
        <div class="card-h">
            <h2>Lead Sources</h2>
            <span class="muted">This month</span>
        </div>
        <div class="donut-wrap">
            <div class="donut">
                <svg id="source-donut" viewBox="0 0 140 140"></svg>
                <div class="donut-center">
                    <div>
                        <b>{{ number_format($b['totalLeads']) }}</b>
                        <span>Total</span>
                    </div>
                </div>
            </div>
            <div class="legend">
                @foreach ($b['sources'] as $row)
                    <div><span><i style="background:{{ $row['color'] }}"></i>{{ $row['label'] }}</span><strong>{{ $row['pct'] }}% · {{ $row['total'] }}</strong></div>
                @endforeach
            </div>
        </div>
    </article>
    <article class="card">
        <div class="card-h">
            <h2>Live Calling Status</h2>
            <span class="ov-live"><i></i> Live</span>
        </div>
        <ul class="ov-call">
            <li>
                <i class="ico-cyan">@include('partials.admin-icon', ['name' => 'phone'])</i>
                <div><strong>Active calls</strong></div>
                <b>{{ $b['activeCalls'] }}</b>
                <a href="/live">View Live</a>
            </li>
            <li>
                <i class="ico-green">@include('partials.admin-icon', ['name' => 'check'])</i>
                <div><strong>Completed today</strong></div>
                <b>{{ $b['completedToday'] }}</b>
                @if ($b['completedDelta'] !== null)
                    <em class="{{ $b['completedDelta'] >= 0 ? 'up' : 'down' }}">{{ $b['completedDelta'] >= 0 ? '+' : '' }}{{ $b['completedDelta'] }}%</em>
                @endif
            </li>
            <li>
                <i class="ico-red">@include('partials.admin-icon', ['name' => 'phone'])</i>
                <div><strong>Failed calls</strong></div>
                <b class="warn">{{ $b['failedToday'] }}</b>
                @if ($b['failedDelta'] !== null)
                    <em class="{{ $b['failedDelta'] >= 0 ? 'up' : 'down' }}">{{ $b['failedDelta'] >= 0 ? '+' : '' }}{{ $b['failedDelta'] }}%</em>
                @endif
            </li>
            <li>
                <i class="ico-purple">@include('partials.admin-icon', ['name' => 'bot'])</i>
                <div><strong>AI bot status</strong></div>
                <b class="{{ $b['botOn'] ? 'up' : 'muted' }}">{{ $b['botOn'] ? 'Connected' : 'Off' }}</b>
                <a href="/admin/campaigns">Manage</a>
            </li>
        </ul>
    </article>
</section>

<article class="card">
    <div class="card-h">
        <h2>Admission Progress ({{ $b['yearLabel'] }})</h2>
        <span class="muted">This year</span>
    </div>
    <div class="progress-head">
        <b>{{ $b['enrolled'] }} / {{ $b['target'] }}</b>
        <span class="muted">Seats filled</span>
        <strong>{{ $b['seatPct'] }}%</strong>
    </div>
    <div class="bar"><span style="width:{{ min(100, $b['seatPct']) }}%"></span></div>
    <div class="line-wrap"><svg id="month-chart" viewBox="0 0 320 92" preserveAspectRatio="none"></svg></div>
    <div class="months">
        @foreach ($b['months'] as $month)<span>{{ $month }}</span>@endforeach
    </div>
</article>

<section class="ov-actions">
    <div>
        <h2>Quick Actions</h2>
        <p>Common tasks for admission operations</p>
    </div>
    <div class="ov-action-row">
        <a class="ov-act navy" href="/employee/leads">Add lead</a>
        <a class="ov-act navy" href="#alloc">Assign leads</a>
        <a class="ov-act gold" href="/admin/campaigns">Start campaign</a>
        <a class="ov-act navy" href="/live">View live calls</a>
    </div>
</section>

<section class="ov-split">
    <article class="card">
        <div class="card-h">
            <h2>Recent Lead Activity</h2>
            <a class="more" href="/employee/leads">View All</a>
        </div>
        <table class="x-table">
            <thead><tr><th>#</th><th>Student</th><th>Phone</th><th>Source</th><th>Assigned</th><th>Score</th><th>Last activity</th><th>Status</th></tr></thead>
            <tbody>
            @forelse ($b['recentLeads'] as $i => $row)
                <tr class="row-link" onclick="location.href='/employee/leads/{{ $row['id'] }}'">
                    <td>{{ $i + 1 }}</td>
                    <td><strong>{{ $row['name'] }}</strong></td>
                    <td class="muted">{{ $row['phone'] }}</td>
                    <td>{{ $row['source'] }}</td>
                    <td>{{ $row['owner'] }}</td>
                    <td><span class="lead-score {{ strtolower($row['score']) }}">{{ ucfirst(strtolower($row['score'])) }}</span></td>
                    <td class="muted">{{ $row['when'] }}</td>
                    <td><span class="tag {{ $statusClass[$row['status']] ?? '' }}">{{ str_replace('_', ' ', $row['status']) }}</span></td>
                </tr>
            @empty
                <tr><td colspan="8" class="empty">No lead activity yet.</td></tr>
            @endforelse
            </tbody>
        </table>
    </article>
    <article class="card">
        <div class="card-h">
            <h2>Attention Required</h2>
            <a class="more" href="/employee/follow-ups">View All</a>
        </div>
        <div class="ov-attn">
            @foreach ($b['attention'] as $item)
                <a href="{{ $item['href'] }}" class="{{ $item['tone'] }}">
                    <i>@include('partials.admin-icon', ['name' => $item['icon']])</i>
                    <span><strong>{{ $item['label'] }}</strong><small>{{ $item['hint'] }}</small></span>
                    <b>{{ $item['count'] }}</b>
                </a>
            @endforeach
        </div>
    </article>
</section>

<section class="adm-grid">
    <article class="card">
        <div class="card-h">
            <h2>Employee Management</h2>
            <div class="card-actions">
                <a class="more" href="/admin/employees">View All</a>
                <a class="gold-btn" href="/admin/employees">+ Add New Employee</a>
            </div>
        </div>
        <table class="x-table">
            <thead><tr><th>#</th><th>Name</th><th>Email</th><th>Phone</th><th>Role</th><th>Status</th></tr></thead>
            <tbody>
            @forelse ($people as $i => $person)
                <tr>
                    <td>{{ $i + 1 }}</td>
                    <td><strong>{{ $person->name }}</strong></td>
                    <td class="muted">{{ $person->email }}</td>
                    <td class="muted">{{ $person->counsellor->phone ?? '—' }}</td>
                    <td>{{ $person->role === 'ADMIN' ? 'Admin' : 'Employee' }}</td>
                    <td>
                        @if ($person->counsellor)
                            <span class="avail {{ $person->counsellor->available ? 'on' : 'off' }}">{{ $person->counsellor->available ? 'Available' : 'Unavailable' }}</span>
                        @else
                            <span class="avail">Desk</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="empty">No logins yet.</td></tr>
            @endforelse
            </tbody>
        </table>
    </article>
    <article class="card" id="alloc">
        <div class="card-h">
            <h2>Lead Allocation</h2>
            <a class="more" href="/admin/allocation">View All</a>
        </div>
        <form method="post" action="/admin/allocation">
            @csrf
            <div class="alloc-bar">
                <label>Select Counsellor
                    <select name="counsellorId" required>
                        <option value="">Choose</option>
                        @foreach ($allocCounsellors as $counsellor)
                            <option value="{{ $counsellor->id }}">{{ $counsellor->name }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Select Status
                    <select id="alloc-status">
                        <option value="">Any</option>
                        @foreach (['NEW','CONTACTED','INTERESTED','FOLLOW_UP','TRANSFERRED','NOT_INTERESTED'] as $status)
                            <option value="{{ $status }}">{{ str_replace('_', ' ', $status) }}</option>
                        @endforeach
                    </select>
                </label>
                <button class="gold-btn" type="submit">Assign Selected</button>
            </div>
            <table class="x-table">
                <thead><tr><th></th><th>Student Name</th><th>Phone</th><th>Course</th><th>Status</th><th>Assigned To</th></tr></thead>
                <tbody id="alloc-rows">
                @forelse ($allocLeads as $lead)
                    <tr data-status="{{ $lead->status }}">
                        <td><input type="checkbox" name="leadIds[]" value="{{ $lead->id }}"></td>
                        <td><a href="/employee/leads/{{ $lead->id }}"><strong>{{ $lead->name }}</strong></a></td>
                        <td class="muted">{{ $lead->phone }}</td>
                        <td>{{ $lead->courseInterest ?: '—' }}</td>
                        <td><span class="tag {{ $statusClass[$lead->status] ?? '' }}">{{ str_replace('_', ' ', $lead->status) }}</span></td>
                        <td>{{ $lead->owner->name ?? 'Unassigned' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="empty">No open leads to allocate.</td></tr>
                @endforelse
                </tbody>
            </table>
        </form>
    </article>
</section>

<section class="adm-bottom">
    <article class="card">
        <div class="card-h">
            <h2>Campaign Management</h2>
            <a class="more" href="/admin/campaigns">View All</a>
        </div>
        <table class="x-table">
            <thead><tr><th>#</th><th>Campaign</th><th>Status</th><th>Started</th><th>Calls done</th><th></th></tr></thead>
            <tbody>
            @forelse ($campaignRows as $i => $row)
                <tr>
                    <td>{{ $i + 1 }}</td>
                    <td><strong>{{ $row['name'] }}</strong></td>
                    <td><span class="tag {{ $row['status'] === 'RUNNING' ? 'st-ENROLLED' : ($row['status'] === 'PAUSED' ? 'st-FOLLOW' : 'st-NEW') }}">{{ $row['status'] }}</span></td>
                    <td class="muted">{{ $row['started'] }}</td>
                    <td>
                        <div class="conv"><div class="mini"><span style="width:{{ $row['pct'] }}%"></span></div>{{ $row['done'] }}/{{ $row['total'] }}</div>
                    </td>
                    <td>
                        @if (in_array($row['status'], ['RUNNING', 'PAUSED', 'DRAFT'], true))
                            <form method="post" action="/admin/campaigns/{{ $row['id'] }}">
                                @csrf
                                <input type="hidden" name="status" value="{{ $row['status'] === 'RUNNING' ? 'PAUSED' : 'RUNNING' }}">
                                <button class="mini-btn" type="submit">{{ $row['status'] === 'RUNNING' ? 'Pause' : 'Start' }}</button>
                            </form>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="empty">No campaign yet.</td></tr>
            @endforelse
            </tbody>
        </table>
    </article>
    <article class="card">
        <div class="card-h"><h2>System Settings</h2><a class="more" href="/admin/settings">Open</a></div>
        <a class="set-row" href="/admin/settings"><i class="ico-cyan">@include('partials.admin-icon', ['name' => 'sliders'])</i><span><strong>College information</strong><small>{{ $b['collegeName'] }}</small></span></a>
        <a class="set-row" href="/admin/settings"><i class="ico-green">@include('partials.admin-icon', ['name' => 'megaphone'])</i><span><strong>Calling settings</strong><small>{{ $b['calling'] }} IST</small></span></a>
        <a class="set-row" href="/employee/messages"><i class="ico-purple">@include('partials.admin-icon', ['name' => 'chat'])</i><span><strong>Messages</strong><small>WhatsApp queue for your leads</small></span></a>
        <a class="set-row" href="/admin/settings"><i class="ico-orange">@include('partials.admin-icon', ['name' => 'file'])</i><span><strong>Admission target</strong><small>{{ $b['target'] }} seats</small></span></a>
        <a class="set-row" href="/admin/permissions"><i class="ico-pink">@include('partials.admin-icon', ['name' => 'key'])</i><span><strong>Roles & permissions</strong><small>Desk, campaigns and settings for each login</small></span></a>
    </article>
    <article class="card">
        <div class="card-h"><h2>Portal Import</h2><a class="more" href="/admin/import">View All</a></div>
        <form method="post" action="/admin/import" enctype="multipart/form-data" class="import-box">
            @csrf
            <div class="portal-tabs">
                <label><input type="radio" name="source" value="shiksha" checked><span>Shiksha</span></label>
                <label><input type="radio" name="source" value="collegedunia"><span>CollegeDunia</span></label>
                <label><input type="radio" name="source" value="collegedekho"><span>CollegeDekho</span></label>
            </div>
            <p class="muted">CSV columns: name, phone, city, course, stream, percentage, consent. A row is called only when consent is yes.</p>
            <label class="file-btn">Choose file<input type="file" name="file" accept=".csv,text/csv" required></label>
            <button class="gold-btn" type="submit">Upload CSV</button>
        </form>
    </article>
</section>
@endsection

@section('scripts')
<script>
const monthly = @json($b['monthly']);
const sources = @json($b['sources']);
function linePath(values, w, h) {
    if (!values.length) return '';
    const max = Math.max(1, ...values);
    return values.map((v, i) => {
        const x = values.length === 1 ? w / 2 : (i / (values.length - 1)) * w;
        const y = h - (v / max) * (h - 16) - 8;
        return `${i ? 'L' : 'M'}${x.toFixed(1)},${y.toFixed(1)}`;
    }).join(' ');
}
const path = linePath(monthly, 320, 92);
const chart = document.getElementById('month-chart');
if (path) {
    const last = monthly[monthly.length - 1] ?? 0;
    const max = Math.max(1, ...monthly);
    const x = monthly.length <= 1 ? 160 : 320;
    const y = 92 - (last / max) * 76 - 8;
    chart.innerHTML = `<defs><linearGradient id="seat-fill" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#22c55e" stop-opacity=".28"/><stop offset="1" stop-color="#22c55e" stop-opacity="0"/></linearGradient></defs><path d="${path} L320,92 L0,92 Z" fill="url(#seat-fill)"/><path d="${path}" fill="none" stroke="#22c55e" stroke-width="2.6" stroke-linecap="round"/><circle cx="${x}" cy="${y}" r="4.5" fill="#22c55e"/><text x="${Math.min(300, x - 8)}" y="${Math.max(14, y - 8)}" fill="#16a34a" font-size="12" font-weight="700" text-anchor="end">${last}</text>`;
}
(function () {
    const r = 48, c = 2 * Math.PI * r;
    const parts = sources.filter((row) => row.total > 0);
    const total = Math.max(1, parts.reduce((sum, row) => sum + row.total, 0));
    let offset = 0;
    const rings = parts.map((row) => {
        const len = (row.total / total) * c;
        const html = `<circle cx="70" cy="70" r="${r}" fill="none" stroke="${row.color}" stroke-width="14" stroke-dasharray="${len} ${c - len}" stroke-dashoffset="${-offset}"/>`;
        offset += len;
        return html;
    }).join('');
    const el = document.getElementById('source-donut');
    if (el) el.innerHTML = `<circle cx="70" cy="70" r="${r}" fill="none" stroke="#e8eef6" stroke-width="14"/>` + rings;
})();
document.getElementById('alloc-status')?.addEventListener('change', (event) => {
    const want = event.target.value;
    document.querySelectorAll('#alloc-rows tr').forEach((row) => {
        row.hidden = want !== '' && row.dataset.status !== want;
    });
});
</script>
@endsection
