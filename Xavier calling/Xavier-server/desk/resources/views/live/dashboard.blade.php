@extends('layouts.app')
@section('title-ico')
<span class="page-head-ico floor-head-ico">@include('partials.icon', ['name' => 'pulse'])</span>
@endsection
@section('top')
<span class="x-chip x-live"><i></i> Live</span>
@endsection
@section('content')
@php
    $d = $dash;
    $istNow = now('Asia/Kolkata');
    $selDate = (string) ($d['date'] ?? $istNow->toDateString());
    $todayStr = $istNow->toDateString();
    $yestStr = $istNow->copy()->subDay()->toDateString();
    $isToday = $selDate === $todayStr;
    $callLine = $d['liveCount'] > 0
        ? $d['liveCount'].' call'.($d['liveCount'] === 1 ? '' : 's').' happening now'
        : 'No one is on a call right now';
    $leadLine = $d['todayLeads'] === 0 ? 'No new students today' : $d['todayLeads'].' new student'.($d['todayLeads'] === 1 ? '' : 's').' today';
    $leadDiff = (int) $d['todayLeads'] - (int) $d['yesterdayLeads'];
    $leadDir = $leadDiff > 0 ? 'up' : ($leadDiff < 0 ? 'down' : 'flat');
    $leadDeltaText = $leadDiff > 0 ? '+'.$leadDiff.' vs yesterday' : ($leadDiff < 0 ? $leadDiff.' vs yesterday' : 'Same as yesterday');
    $seatPct = (int) $d['seatPct'];
    $seatsLeft = max(0, (int) $d['target'] - (int) $d['enrolled']);
    $seatLine = $d['enrolled'].' of '.$d['target'].' seats filled';
    $waitLine = $d['overdueCount'] === 0 ? 'Nobody is waiting' : $d['overdueCount'].' student'.($d['overdueCount'] === 1 ? '' : 's').' still waiting';
    $liveNames = collect($d['activity'] ?? [])
        ->filter(fn ($r) => in_array($r['status'] ?? '', ['IN_PROGRESS', 'RINGING'], true))
        ->take(2)
        ->map(fn ($r) => ($r['name'] ?? '').' is '.strtolower((string) ($r['statusLabel'] ?? '')))
        ->implode(' · ');
    $pillClass = fn ($key) => 'p-'.preg_replace('/[^a-z_]/', '', strtolower((string) $key));
    $initials2 = function ($name) {
        $parts = array_values(array_filter(preg_split('/\s+/', trim((string) $name)) ?: [], fn ($p) => $p !== ''));

        if ($parts === []) {
            return '?';
        }

        return count($parts) > 1
            ? mb_strtoupper(mb_substr($parts[0], 0, 1).mb_substr($parts[1], 0, 1))
            : mb_strtoupper(mb_substr($parts[0], 0, 2));
    };
    $dueParts = function ($due) {
        $parts = preg_split('/[·•]/u', (string) ($due ?? ''));
        $label = trim($parts[0] ?? (string) $due);
        $rest = trim(implode(' · ', array_slice($parts, 1)));

        return [$label, $rest];
    };
    $cs = $d['callStats'] ?? [];
    $dd = $cs['durationDelta'] ?? null;
    $ddText = $dd === null ? '' : ($dd > 0 ? '▲ '.$dd.'% vs yesterday' : ($dd < 0 ? '▼ '.abs($dd).'% vs yesterday' : 'Same as yesterday'));
    $activityRows = collect($d['activity'] ?? []);
    $tabCounts = [
        'all' => $activityRows->count(),
        'connected' => $activityRows->filter(fn ($r) => ($r['statusKey'] ?? '') === 'connected')->count(),
        'failed' => $activityRows->filter(fn ($r) => ($r['statusKey'] ?? '') === 'failed')->count(),
        'speaking' => $activityRows->filter(fn ($r) => in_array($r['statusKey'] ?? '', ['speaking', 'ringing', 'queued'], true))->count(),
    ];
    $tlIcons = ['lead' => 'user', 'call' => 'phone', 'visit' => 'pin', 'admit' => 'cap', 'hot' => 'flame', 'follow' => 'clock'];
@endphp
<section class="floor-strip" aria-label="View status">
    <div class="floor-strip-left">
        <div class="floor-chips" role="group" aria-label="Choose day">
            <a class="floor-chip {{ $isToday ? 'on' : '' }}" href="/live">Today</a>
            <a class="floor-chip {{ $selDate === $yestStr ? 'on' : '' }}" href="/live?date={{ $yestStr }}">Yesterday</a>
        </div>
        <span class="floor-date-label" id="floor-date-label">{{ $d['dateLong'] ?? '' }}</span>
    </div>
    <div class="floor-strip-right">
        <span class="floor-clock"><span id="floor-clock">{{ $d['clockTime'] ?? '' }}</span><small>IST</small></span>
        <span class="floor-updated" id="floor-updated" role="status">Updated just now</span>
        <button type="button" class="floor-refresh" id="floor-refresh">Refresh</button>
    </div>
</section>

<section class="floor-now" aria-label="Right now">
    <a class="floor-card calls" href="/employee/calls" data-orb-state="idle">
        <em class="floor-ico">@include('partials.icon', ['name' => 'phone'])</em>
        <p>Calls right now</p>
        <strong id="kpi-live">{{ $d['liveCount'] }}</strong>
        <span id="kpi-live-sub">{{ $callLine }}</span>
        <span class="floor-live-split" id="kpi-live-split" @if ($d['liveCount'] === 0) hidden @endif>
            <em><i class="dot out"></i><b id="kpi-out">{{ $d['liveOutbound'] ?? 0 }}</b>&nbsp;outbound</em>
            <em><i class="dot in"></i><b id="kpi-in">{{ $d['liveInbound'] ?? 0 }}</b>&nbsp;inbound</em>
        </span>
        <span class="floor-live-names" id="kpi-live-names" @if ($liveNames === '') hidden @endif>{{ $liveNames !== '' ? 'Now: '.$liveNames : '' }}</span>
        <div class="siri-orb-stage" aria-hidden="true">
            <canvas id="siri-voice-orb"></canvas>
        </div>
    </a>
    <a class="floor-card leads" href="/employee/leads?status=NEW">
        <em class="floor-ico">@include('partials.icon', ['name' => 'user'])</em>
        <p>New today</p>
        <strong id="kpi-leads">{{ $d['todayLeads'] }}</strong>
        <span id="kpi-leads-sub">{{ $leadLine }}</span>
        <em class="floor-delta" id="kpi-leads-delta" data-dir="{{ $leadDir }}">{{ $leadDeltaText }}</em>
    </a>
    <a class="floor-card seats" href="/employee/leads?status=ENROLLED">
        <em class="floor-ico">@include('partials.icon', ['name' => 'cap'])</em>
        <p>Seats filled</p>
        <strong id="kpi-admitted">{{ $d['enrolled'] }}/{{ $d['target'] }}</strong>
        <span id="kpi-admitted-sub">{{ $seatLine }}</span>
        <span class="floor-seatbar"><i id="kpi-seatbar" style="width: {{ $seatPct }}%"></i></span>
        <span class="floor-seatmeta"><span id="kpi-seatpct">{{ $seatPct }}% filled</span><span id="kpi-seatleft">{{ $seatsLeft }} seats left</span></span>
    </a>
    <a class="floor-card wait" href="/employee/follow-ups">
        <em class="floor-ico">@include('partials.icon', ['name' => 'bell'])</em>
        <p>Waiting for a callback</p>
        <strong id="kpi-overdue">{{ $d['overdueCount'] }}</strong>
        <span id="kpi-overdue-sub">{{ $waitLine }}</span>
        <span class="floor-waitmeta">
            <span id="kpi-overdue-new" @if ((int) $d['overdueNew'] === 0) hidden @endif>{{ $d['overdueNew'] }} in last 24h</span>
            <span class="floor-hotchip" id="kpi-hot" @if ((int) $d['hot'] === 0) hidden @endif>{{ $d['hot'] }} hot leads</span>
        </span>
    </a>
</section>

<section class="floor-insights" aria-label="Today insights">
    <article class="floor-panel">
        <header>
            <h2>@include('partials.icon', ['name' => 'chart']) Today&rsquo;s calls</h2>
            <span class="floor-panel-sub"><b id="calls-total">{{ $cs['total'] ?? 0 }}</b> calls</span>
        </header>
        <div class="floor-callbar" id="callbar" aria-hidden="true">
            <em class="c-connected" id="cs-connected" style="width: {{ $cs['connectedPct'] ?? 0 }}%"></em>
            <em class="c-no_answer" id="cs-no_answer" style="width: {{ $cs['noAnswerPct'] ?? 0 }}%"></em>
            <em class="c-busy" id="cs-busy" style="width: {{ $cs['busyPct'] ?? 0 }}%"></em>
            <em class="c-failed" id="cs-failed" style="width: {{ $cs['failedPct'] ?? 0 }}%"></em>
            <em class="c-other" id="cs-other" style="width: {{ $cs['otherPct'] ?? 0 }}%"></em>
        </div>
        <ul class="floor-legend">
            <li><i class="dot" style="background:#16a34a"></i>Connected <b id="cs-connected-n">{{ $cs['connected'] ?? 0 }}</b></li>
            <li><i class="dot" style="background:#94a3b8"></i>No answer <b id="cs-no_answer-n">{{ $cs['noAnswer'] ?? 0 }}</b></li>
            <li><i class="dot" style="background:#f59e0b"></i>Busy <b id="cs-busy-n">{{ $cs['busy'] ?? 0 }}</b></li>
            <li><i class="dot" style="background:#dc2626"></i>Failed <b id="cs-failed-n">{{ $cs['failed'] ?? 0 }}</b></li>
            <li><i class="dot" style="background:#cbd5e1"></i>Ongoing <b id="cs-other-n">{{ $cs['other'] ?? 0 }}</b></li>
        </ul>
        <p class="floor-avg">Avg talk time <strong id="avg-duration">{{ $cs['avgDuration'] ?? '0:00' }}</strong>
            <span class="floor-avgdelta" id="avg-delta" @if ($dd === null) hidden @endif>{{ $ddText }}</span>
        </p>
        <p class="floor-note" id="calls-empty" @if (($cs['total'] ?? 0) > 0) hidden @endif>No calls in this view yet. Activity will appear here as calls happen.</p>
    </article>

    <article class="floor-panel">
        <header>
            <h2>@include('partials.icon', ['name' => 'users']) Leads by source</h2>
            <a href="/employee/leads">All leads</a>
        </header>
        <ul class="floor-srcrows" id="source-rows">
            @foreach ($d['sources'] ?? [] as $s)
                @php $pct = ! empty($d['sourceMax']) ? (int) round(((int) $s['total']) * 100 / max(1, (int) $d['sourceMax'])) : 0; @endphp
                <li><a href="{{ $s['url'] }}"><span>{{ $s['label'] }}</span><span class="floor-srcbar"><i style="width: {{ $pct }}%"></i></span><b>{{ $s['total'] }}</b></a></li>
            @endforeach
        </ul>
        <p class="floor-note" id="sources-empty" @if (collect($d['sources'] ?? [])->sum('total') > 0) hidden @endif>No leads in this view yet.</p>
    </article>

    <article class="floor-panel">
        <header>
            <h2>@include('partials.icon', ['name' => 'cap']) Admissions {{ $d['yearLabel'] ?? '' }}</h2>
            <span class="floor-panel-sub" id="adm-now">{{ $d['enrolled'] }} admitted</span>
        </header>
        <svg id="adm-chart" viewBox="0 0 320 124" role="img" aria-label="Admissions progress chart for this year">
            <text x="10" y="62" fill="#94a3b8" font-size="11">Admissions progress</text>
        </svg>
        <div class="floor-chartmeta">
            <span>Intake target <b id="adm-target">{{ $d['target'] }}</b></span>
            <span id="adm-month-val"></span>
        </div>
    </article>
</section>

<section class="floor-panel" id="counsellors-section" aria-label="Counsellors today" @if (empty($d['counsellors'])) hidden @endif>
    <header>
        <h2>@include('partials.icon', ['name' => 'people']) <span id="counsellors-title">{{ auth()->user()->isAdmin() ? 'Team today' : 'Your day today' }}</span></h2>
        @if (auth()->user()->isAdmin())<a href="/admin/allocation">Allocation</a>@endif
    </header>
    <div class="floor-couns-row" id="counsellor-row">
        @foreach ($d['counsellors'] ?? [] as $c)
            <a class="floor-couns-card" href="{{ $c['url'] }}">
                <i class="floor-ava" style="background:{{ $c['toneBg'] ?? '#eef2ff' }};color:{{ $c['toneFg'] ?? '#3730a3' }}">{{ $initials2($c['name'] ?? '') }}<i class="floor-pres {{ ! empty($c['available']) ? 'on' : '' }}"></i></i>
                <span class="floor-couns-info">
                    <strong>{{ $c['name'] }}</strong>
                    <small>{{ $c['leads'] ?? 0 }} leads · {{ $c['calls'] ?? 0 }} calls today</small>
                </span>
                <span class="floor-couns-nums">
                    <em><b>{{ $c['hot'] ?? 0 }}</b> hot</em>
                    <em><b>{{ $c['admitted'] ?? 0 }}</b> admitted</em>
                    <em class="conv"><b>{{ $c['conversion'] ?? 0 }}%</b> conv.</em>
                </span>
            </a>
        @endforeach
    </div>
</section>

<section class="floor-simple">
    <article>
        <header>
            <h2>@include('partials.icon', ['name' => 'phone']) Latest calls</h2>
            <a href="/employee/calls">Open calls</a>
        </header>
        <div class="floor-tabs" id="call-tabs" role="tablist" aria-label="Filter calls">
            <button type="button" class="floor-tab on" data-tab="all" aria-selected="true">All <b id="tab-count-all">{{ $tabCounts['all'] }}</b></button>
            <button type="button" class="floor-tab" data-tab="connected" aria-selected="false">Connected <b id="tab-count-connected">{{ $tabCounts['connected'] }}</b></button>
            <button type="button" class="floor-tab" data-tab="failed" aria-selected="false">Failed <b id="tab-count-failed">{{ $tabCounts['failed'] }}</b></button>
            <button type="button" class="floor-tab" data-tab="speaking" aria-selected="false">Speaking <b id="tab-count-speaking">{{ $tabCounts['speaking'] }}</b></button>
        </div>
        <ul id="call-rows">
            @forelse ($activityRows as $i => $row)
                <li class="floor-row" @if ($i >= 5) hidden @endif>
                    <a class="floor-row-main" href="{{ $row['leadUrl'] ?: $row['url'] }}">
                        <i class="floor-ava" style="background:{{ $row['toneBg'] ?? '#eef2ff' }};color:{{ $row['toneFg'] ?? '#3730a3' }}">{{ $initials2($row['name'] ?? '') }}</i>
                        <span class="floor-row-info">
                            <strong>{{ $row['name'] }}</strong>
                            <small>{{ $row['direction'] }} · {{ $row['time'] }}@if (! empty($row['duration']) && ! in_array($row['duration'], ['—', '0:00'], true) && ! in_array($row['status'] ?? '', ['IN_PROGRESS', 'RINGING', 'QUEUED'], true)) · {{ $row['duration'] }}@endif</small>
                        </span>
                        @if (! empty($row['whatsapp']))<em class="floor-wa" aria-label="WhatsApp conversation exists">WA</em>@endif
                        <em class="floor-pill {{ $pillClass($row['statusKey'] ?? '') }}">@if (in_array($row['statusKey'] ?? '', ['speaking', 'ringing'], true))<i class="floor-pill-dot"></i>@endif{{ $row['statusLabel'] }}</em>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M9 6l6 6-6 6"/></svg>
                    </a>
                    <span class="floor-row-acts">
                        <a href="{{ $row['leadUrl'] ?: $row['url'] }}" aria-label="Open student file for {{ $row['name'] }}">@include('partials.icon', ['name' => 'user'])</a>
                        <a href="{{ $row['url'] }}" aria-label="Call detail for {{ $row['name'] }}">@include('partials.icon', ['name' => 'phone'])</a>
                    </span>
                </li>
            @empty
                <li class="floor-empty-state">
                    <span class="floor-empty-ico">@include('partials.icon', ['name' => 'phone'])</span>
                    <span><strong>No calls yet</strong><small>Calls will appear here as they happen.</small></span>
                </li>
            @endforelse
        </ul>
        <button type="button" class="floor-more" id="call-more" hidden>Show all calls</button>
    </article>
    <article>
        <header>
            <h2>@include('partials.icon', ['name' => 'clock']) Who needs a call</h2>
            <a href="/employee/follow-ups">Open list</a>
        </header>
        <p class="floor-panel-sub" id="overdue-sub" style="margin:2px 0 4px">{{ $d['overdueCount'] }} waiting · {{ $d['overdueNew'] }} in the last 24h</p>
        <ul id="overdue-rows">
            @forelse (collect($d['overdue'] ?? []) as $i => $row)
                @php
                    [$dueLabel, $dueRest] = $dueParts($row['due'] ?? '');
                    $dueClass = str_starts_with($dueLabel, 'Overdue') ? 'p-overdue' : (str_starts_with($dueLabel, 'Today') ? 'p-ringing' : 'p-queued');
                @endphp
                <li class="floor-row" @if ($i >= 5) hidden @endif>
                    <a class="floor-row-main" href="{{ $row['url'] }}">
                        <i class="floor-ava" style="background:{{ $row['toneBg'] ?? '#eef2ff' }};color:{{ $row['toneFg'] ?? '#3730a3' }}">{{ $initials2($row['name'] ?? '') }}</i>
                        <span class="floor-row-info">
                            <strong>{{ $row['name'] }}</strong>
                            <small class="floor-clamp">{{ $row['reason'] ?: 'Follow-up' }}</small>
                            <small class="floor-assigned">Assigned to {{ $row['assigned'] ?? 'Unassigned' }}</small>
                        </span>
                        @if (! empty($row['whatsapp']))<em class="floor-wa" aria-label="WhatsApp conversation exists">WA</em>@endif
                        <span class="floor-duewrap">
                            <em class="floor-pill {{ $dueClass }}">{{ $dueLabel }}</em>
                            @if ($dueRest !== '')<small>{{ $dueRest }}</small>@endif
                        </span>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M9 6l6 6-6 6"/></svg>
                    </a>
                    <span class="floor-row-acts">
                        <a href="{{ $row['url'] }}" aria-label="Open file to call {{ $row['name'] }}">@include('partials.icon', ['name' => 'phone'])</a>
                        <a href="{{ $row['url'] }}" aria-label="Open file for WhatsApp with {{ $row['name'] }}">@include('partials.icon', ['name' => 'chat'])</a>
                    </span>
                </li>
            @empty
                <li class="floor-empty-state">
                    <span class="floor-empty-ico">@include('partials.icon', ['name' => 'check'])</span>
                    <span><strong>Everyone is up to date</strong><small>No student is waiting for a callback.</small></span>
                </li>
            @endforelse
        </ul>
        <button type="button" class="floor-more" id="overdue-more" hidden>Show all waiting</button>
    </article>
</section>

<section class="floor-panel" aria-label="Today activity">
    <header>
        <h2>@include('partials.icon', ['name' => 'pulse']) Aaj kya hua</h2>
        <span class="floor-panel-sub" id="activity-count">{{ count($d['activities'] ?? []) }} updates</span>
    </header>
    <ul class="floor-timeline" id="activity-rows">
        @forelse ($d['activities'] ?? [] as $i => $a)
            <li class="{{ $i >= 4 ? 'is-extra' : '' }}">
                <a href="{{ $a['url'] }}">
                    <span class="floor-tl-ico k-{{ $a['kind'] }}">@include('partials.icon', ['name' => $tlIcons[$a['kind']] ?? 'pulse'])</span>
                    <span class="floor-tl-info">
                        <strong>{{ $a['event'] }} · {{ $a['student'] }}</strong>
                        <small>{{ $a['details'] }}</small>
                    </span>
                    <span class="floor-tl-meta"><b>{{ $a['ago'] }}</b><small>by {{ $a['by'] }}</small></span>
                </a>
            </li>
        @empty
            <li class="floor-note" style="padding:12px 4px">No activity in this view yet.</li>
        @endforelse
    </ul>
    <button type="button" class="floor-more" id="activity-more" hidden>Show all activity</button>
</section>
@endsection
@section('scripts')
<script src="/siri-orb.js?v=4"></script>
<script>
window.__floorInitial = @json($d);
window.__floorMeta = @json(['isToday' => $isToday, 'date' => $selDate, 'isAdmin' => auth()->user()->isAdmin()]);
</script>
<script src="/live-floor.js?v=2"></script>
@endsection
