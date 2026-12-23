@extends('layouts.app')
@php
    $link = function (array $extra = []) {
        $query = request()->except(['bucket']);
        foreach ($extra as $key => $value) {
            if ($value === null || $value === '') {
                unset($query[$key]);
            } else {
                $query[$key] = $value;
            }
        }
        $built = http_build_query($query);

        return '/employee/visits'.($built !== '' ? '?'.$built : '');
    };
    $initials = function (?string $name) {
        $parts = preg_split('/\s+/', trim((string) $name)) ?: [];

        return strtoupper(mb_substr((string) ($parts[0] ?? '?'), 0, 1).mb_substr((string) ($parts[1] ?? ''), 0, 1));
    };
    $tones = ['#dbeafe|#1d4ed8', '#ffedd5|#c2410c', '#fce7f3|#be185d', '#dcfce7|#15803d', '#ede9fe|#6d28d9', '#e0f2fe|#0369a1'];
    $whenWord = function ($when, string $bucket) {
        if ($bucket === 'past') {
            return 'Past';
        }
        if (! $when) {
            return 'No time yet';
        }
        $day = $when->copy()->timezone('Asia/Kolkata')->startOfDay();
        $today = \Illuminate\Support\Carbon::now('Asia/Kolkata')->startOfDay();
        if ($day->equalTo($today)) {
            return 'Today';
        }
        if ($day->equalTo($today->copy()->addDay())) {
            return 'Tomorrow';
        }
        if ($day->greaterThan($today)) {
            return 'In '.(int) $today->diffInDays($day).' days';
        }

        return 'Past';
    };
    $pretty = function (?string $phone) {
        $digits = preg_replace('/\D+/', '', (string) $phone) ?? '';
        if (str_starts_with($digits, '91') && strlen($digits) > 10) {
            $rest = substr($digits, 2);

            return '+91 '.substr($rest, 0, 5).' '.substr($rest, 5);
        }

        return $phone ?: '—';
    };
    $chipLabels = ['' => 'All', 'booked' => 'Booked', 'requested' => 'Requested', 'past' => 'Past'];
@endphp
@section('title-ico')
    <span class="page-head-ico vis-head-ico">@include('partials.icon', ['name' => 'pin'])</span>
@endsection
@section('top')
    <button class="vis-add" type="button" id="vis-add-open">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 5v14M5 12h14"/></svg>
        Schedule visit
    </button>
@endsection
@section('content')
<div class="vis-board">
    <section class="vis-stats">
        <a href="{{ $link(['bucket' => '']) }}" class="rem-stat slate {{ $filters['bucket'] === '' ? 'on' : '' }}">
            <span>@include('partials.icon', ['name' => 'pin'])</span>
            <div><small>Total</small><b>{{ $counts['total'] }}</b><em>On the desk</em></div>
        </a>
        <a href="{{ $link(['bucket' => 'booked']) }}" class="rem-stat green {{ $filters['bucket'] === 'booked' ? 'on' : '' }}">
            <span>@include('partials.icon', ['name' => 'calendar'])</span>
            <div><small>Booked</small><b>{{ $counts['booked'] }}</b><em>Time is set</em></div>
        </a>
        <a href="{{ $link(['bucket' => 'requested']) }}" class="rem-stat amber {{ $filters['bucket'] === 'requested' ? 'on' : '' }}">
            <span>@include('partials.icon', ['name' => 'clock'])</span>
            <div><small>Requested</small><b>{{ $counts['requested'] }}</b><em>Waiting for a time</em></div>
        </a>
        <a href="{{ $link(['bucket' => 'past']) }}" class="rem-stat blue {{ $filters['bucket'] === 'past' ? 'on' : '' }}">
            <span>@include('partials.icon', ['name' => 'check'])</span>
            <div><small>Past</small><b>{{ $counts['past'] }}</b><em>Visit time has passed</em></div>
        </a>
    </section>
    <form id="vis-filters" class="rem-panel" method="get" action="/employee/visits">
        <div class="rem-tabs">
            @foreach ($chipLabels as $key => $label)
                <a href="{{ $link(['bucket' => $key]) }}" class="{{ $filters['bucket'] === $key ? 'on' : '' }}">
                    {{ $label }}
                    <b>{{ $key === '' ? $chips['all'] : ($chips[$key] ?? 0) }}</b>
                </a>
            @endforeach
        </div>
        <div class="vis-tools">
            <label class="rem-search">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3-3"/></svg>
                <input name="q" value="{{ $filters['q'] }}" placeholder="Search student, phone or course">
            </label>
            <select name="course" aria-label="Course" onchange="this.form.submit()">
                <option value="">All courses</option>
                @foreach ($courses as $course)
                    <option value="{{ $course }}" @selected($filters['course'] === $course)>{{ $course }}</option>
                @endforeach
            </select>
            <select name="owner" aria-label="Assigned to" onchange="this.form.submit()">
                <option value="">All assignees</option>
                <option value="none" @selected($filters['owner'] === 'none')>Unassigned</option>
                @foreach ($counsellors as $counsellor)
                    <option value="{{ $counsellor->id }}" @selected($filters['owner'] === $counsellor->id)>{{ $counsellor->name }}</option>
                @endforeach
            </select>
            <label class="rem-range">
                <span>From</span>
                <input type="date" name="from" value="{{ $filters['from'] }}" aria-label="From" onchange="this.form.submit()">
                <span>To</span>
                <input type="date" name="to" value="{{ $filters['to'] }}" aria-label="To" onchange="this.form.submit()">
            </label>
            <a class="vis-reset" href="/employee/visits">Reset</a>
        </div>
        @if ($filters['bucket'] !== '')<input type="hidden" name="bucket" value="{{ $filters['bucket'] }}">@endif
    </form>
    <div class="vis-sheet">
        @if (count($rows))
            <div class="vis-head" aria-hidden="true">
                <span>When</span>
                <span>Student</span>
                <span>Counsellor</span>
                <span></span>
            </div>
        @endif
    <div class="vis-list">
        @forelse ($rows as $row)
            @php
                $when = $row->when?->copy()->timezone('Asia/Kolkata');
                $tone = $tones[abs(crc32($row->name)) % count($tones)];
                [$bg, $fg] = explode('|', $tone);
                $ownerName = $row->owner ?: 'Unassigned';
            @endphp
            <article class="vis-card {{ $row->bucket }}">
                <div class="rem-date {{ $row->bucket }}">
                    <b>{{ $when?->format('d') ?? '—' }}</b>
                    <span>{{ $when?->format('M') ?? 'TBD' }}</span>
                    <small>{{ $when?->format('h:i A') ?? 'No time' }}</small>
                </div>
                <a class="vis-who" href="/employee/leads/{{ $row->leadId }}">
                    <i style="background:{{ $bg }};color:{{ $fg }}">{{ $initials($row->name) }}</i>
                    <div>
                        <em class="rem-flag {{ $row->bucket }}">{{ $chipLabels[$row->bucket] ?? $row->bucket }} · {{ $whenWord($row->when, $row->bucket) }}</em>
                        <strong class="vis-title">{{ $row->name }}</strong>
                        <p>{{ $row->course !== '' ? $row->course : 'Course not saved yet' }} · {{ $pretty($row->phone) }}@if ($row->city !== '') · {{ $row->city }}@endif</p>
                    </div>
                </a>
                <div class="rem-owner">
                    <i>{{ $initials($ownerName) }}</i>
                    <div>
                        <strong>{{ $ownerName }}</strong>
                        <small>Counsellor</small>
                    </div>
                </div>
                <div class="vis-acts">
                    <a class="vis-open" href="/employee/leads/{{ $row->leadId }}">Open file</a>
                    <button class="vis-open" type="button">Edit</button>
                    <form class="vis-edit" hidden method="post" action="/employee/visits/{{ $row->id }}">
                        @csrf
                        <input type="datetime-local" name="scheduledAt" value="{{ $when?->format('Y-m-d\TH:i') }}" required>
                        <button class="vis-add" type="submit">Save visit</button>
                    </form>
                    <form method="post" action="/employee/visits/{{ $row->id }}/delete" onsubmit="return confirm('Delete this visit?')">
                        @csrf
                        <button class="lf-del" type="submit">Delete</button>
                    </form>
                </div>
            </article>
        @empty
            <div class="rem-empty">
                <span>@include('partials.icon', ['name' => 'pin'])</span>
                <strong>{{ $counts['total'] === 0 ? 'No campus visits yet' : 'No visits match' }}</strong>
                <p>{{ $counts['total'] === 0 ? 'Schedule a visit for a student. It stays with the counsellor and does not place a call.' : 'Try another filter, or reset the search.' }}</p>
            </div>
        @endforelse
    </div>
    </div>
</div>
<div class="lead-shade" id="vis-shade" hidden></div>
<aside id="add-visit" class="lead-drawer {{ $errors->any() ? 'open' : '' }}">
    <header>
        <h2>Schedule visit</h2>
        <button type="button" id="vis-add-close" aria-label="Close">×</button>
    </header>
    <form method="post" action="/employee/visits">
        @csrf
        <label>Student
            <select name="leadId" required>
                <option value="">Select student</option>
                @foreach ($leads as $lead)
                    <option value="{{ $lead->id }}" @selected(old('leadId') === $lead->id)>{{ $lead->name }}</option>
                @endforeach
            </select>
        </label>
        <label>Visit time<input type="datetime-local" name="scheduledAt" value="{{ old('scheduledAt') }}" required></label>
        <p class="rem-note">A booked visit stays with the counsellor. It does not place a call.</p>
        <button class="vis-add" type="submit">Save visit</button>
    </form>
</aside>
@endsection
@section('scripts')
<script>
const drawer = document.getElementById('add-visit');
const shade = document.getElementById('vis-shade');
const openDrawer = () => { drawer.classList.add('open'); shade.hidden = false; };
const closeDrawer = () => { drawer.classList.remove('open'); shade.hidden = true; };
document.getElementById('vis-add-open')?.addEventListener('click', openDrawer);
document.getElementById('vis-add-close')?.addEventListener('click', closeDrawer);
shade?.addEventListener('click', closeDrawer);
if (drawer.classList.contains('open')) openDrawer();
document.querySelectorAll('.vis-acts .vis-open[type="button"]').forEach((button) => {
    button.addEventListener('click', () => {
        const form = button.parentElement?.querySelector('.vis-edit');
        if (form) form.hidden = !form.hidden;
    });
});
</script>
@endsection
