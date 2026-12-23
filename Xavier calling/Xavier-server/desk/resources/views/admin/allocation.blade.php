@extends('layouts.app')
@php
    $initials = function (?string $name) {
        $parts = preg_split('/\s+/', trim((string) $name)) ?: [];

        return strtoupper(mb_substr((string) ($parts[0] ?? '?'), 0, 1).mb_substr((string) ($parts[1] ?? ''), 0, 1));
    };
    $pretty = function (?string $phone) {
        $digits = preg_replace('/\D+/', '', (string) $phone) ?? '';
        if (str_starts_with($digits, '91') && strlen($digits) > 10) {
            $rest = substr($digits, 2);

            return '+91 '.substr($rest, 0, 5).' '.substr($rest, 5);
        }

        return $phone ?: '—';
    };
    $chip = function (array $extra = []) {
        $query = request()->except(['page']);
        foreach ($extra as $key => $value) {
            if ($value === null || $value === '') {
                unset($query[$key]);
            } else {
                $query[$key] = $value;
            }
        }
        $built = http_build_query($query);

        return '/admin/allocation'.($built !== '' ? '?'.$built : '');
    };
    $tones = ['#dbeafe|#1d4ed8', '#ffedd5|#c2410c', '#dcfce7|#15803d', '#ede9fe|#6d28d9', '#e0f2fe|#0369a1', '#fce7f3|#be185d'];
    $statusLabel = [
        'NEW' => 'New',
        'CONTACTED' => 'Contacted',
        'INTERESTED' => 'Interested',
        'FOLLOW_UP' => 'Follow up',
        'TRANSFERRED' => 'Transferred',
    ];
    $openPct = $counts['open'] > 0 ? (int) round(($counts['assigned'] / $counts['open']) * 100) : 0;
@endphp
@section('title-ico')
    <span class="page-head-ico asg-head-ico">@include('partials.icon', ['name' => 'split'])</span>
@endsection
@section('content')
<div class="asg-board">
    @if (session('status'))
        <p class="asg-flash">{{ session('status') }}</p>
    @endif

    <section class="asg-hero">
        <div>
            <small>Team desk</small>
            <h2>Give open files to the right counsellor</h2>
            <p>Unassigned students wait here. Tick a row, pick a counsellor, then assign — they leave this queue and show on that desk.</p>
        </div>
        <div class="asg-hero-side">
            <b>{{ $counts['open'] }}</b>
            <span>open files</span>
            <div class="asg-meter" aria-hidden="true">
                <i style="width:{{ $openPct }}%"></i>
            </div>
            <em>{{ $counts['assigned'] }} assigned · {{ $counts['unassigned'] }} waiting</em>
            <div class="asg-load">
                @forelse ($counsellors as $counsellor)
                    <span>{{ $counsellor->name }} <b>{{ (int) ($load[$counsellor->id] ?? 0) }}</b></span>
                @empty
                    <span>No counsellor yet</span>
                @endforelse
            </div>
        </div>
    </section>

    <section class="asg-stats">
        <a href="{{ $chip(['owner' => '']) }}" class="rem-stat blue {{ $filters['owner'] === '' ? 'on' : '' }}">
            <span>@include('partials.icon', ['name' => 'users'])</span>
            <div><small>Open files</small><b>{{ $counts['open'] }}</b><em>Not closed or enrolled</em></div>
        </a>
        <a href="{{ $chip(['owner' => 'unassigned']) }}" class="rem-stat amber {{ $filters['owner'] === 'unassigned' ? 'on' : '' }}">
            <span>@include('partials.icon', ['name' => 'user'])</span>
            <div><small>Unassigned</small><b>{{ $counts['unassigned'] }}</b><em>No counsellor yet</em></div>
        </a>
        <a href="{{ $chip(['owner' => 'assigned']) }}" class="rem-stat green {{ $filters['owner'] === 'assigned' ? 'on' : '' }}">
            <span>@include('partials.icon', ['name' => 'check'])</span>
            <div><small>Counsellors</small><b>{{ $counsellors->count() }}</b><em>{{ $counts['assigned'] }} files on desks</em></div>
        </a>
    </section>

    <form id="asg-filters" class="rem-panel" method="get" action="/admin/allocation">
        <div class="rem-tabs">
            <a href="{{ $chip(['owner' => '']) }}" class="{{ $filters['owner'] === '' ? 'on' : '' }}">All <b>{{ $counts['open'] }}</b></a>
            <a href="{{ $chip(['owner' => 'unassigned']) }}" class="{{ $filters['owner'] === 'unassigned' ? 'on' : '' }}">Unassigned <b>{{ $counts['unassigned'] }}</b></a>
            <a href="{{ $chip(['owner' => 'assigned']) }}" class="{{ $filters['owner'] === 'assigned' ? 'on' : '' }}">Assigned <b>{{ $counts['assigned'] }}</b></a>
        </div>
        <div class="asg-tools">
            <label class="rem-search">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3-3"/></svg>
                <input name="q" value="{{ $filters['q'] }}" placeholder="Search name, phone or city">
            </label>
            <button class="wa-apply" type="submit">Search</button>
            <a class="vis-reset" href="/admin/allocation">Reset</a>
            @if ($filters['owner'] !== '')<input type="hidden" name="owner" value="{{ $filters['owner'] }}">@endif
        </div>
    </form>

    <form id="asg-form" method="post" action="/admin/allocation">
        @csrf
        <div class="asg-bar">
            <label class="asg-all">
                <input type="checkbox" id="asg-all">
                <span>Select all</span>
                <em><b id="asg-n">0</b> selected</em>
            </label>
            <label class="asg-who-pick">Allocate to
                <select name="counsellorId" required>
                    <option value="" disabled selected>Choose counsellor</option>
                    @foreach ($counsellors as $counsellor)
                        <option value="{{ $counsellor->id }}">{{ $counsellor->name }} · {{ (int) ($load[$counsellor->id] ?? 0) }} files</option>
                    @endforeach
                </select>
            </label>
            <button class="asg-go" type="submit">Assign selected</button>
        </div>

        <div class="asg-list">
            @forelse ($leads as $lead)
                @php
                    $tone = $tones[abs(crc32((string) $lead->name)) % count($tones)];
                    [$bg, $fg] = explode('|', $tone);
                    $ownerName = $lead->owner->name ?? 'Unassigned';
                    $owned = $lead->ownerId ? 'assigned' : 'unassigned';
                    $score = strtolower((string) $lead->score);
                    $status = strtolower((string) $lead->status);
                @endphp
                <article class="asg-card {{ $owned }} {{ $score }}">
                    <input class="asg-pick" type="checkbox" name="leadIds[]" value="{{ $lead->id }}" aria-label="Select {{ $lead->name }}">
                    <div class="asg-who">
                        <i style="background:{{ $bg }};color:{{ $fg }}">{{ $initials($lead->name) }}</i>
                        <div>
                            <div class="asg-flags">
                                <em class="lead-state {{ $status }}">{{ $statusLabel[$lead->status] ?? str_replace('_', ' ', ucfirst($status)) }}</em>
                                <span class="lead-score {{ $score }}">{{ ucfirst($score) }}</span>
                            </div>
                            <a class="asg-title" href="/employee/leads/{{ $lead->id }}">{{ $lead->name }}</a>
                            <p>{{ $lead->courseInterest ?: 'Course not saved' }}</p>
                            <div class="rem-meta">
                                <span>
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M22 16.9v2a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h2a2 2 0 0 1 2 1.7c.1.9.3 1.8.6 2.6a2 2 0 0 1-.4 2.1L7.1 9.6a16 16 0 0 0 6 6l1.2-1.1a2 2 0 0 1 2.1-.4c.8.3 1.7.5 2.6.6a2 2 0 0 1 1.7 2.1z"/></svg>
                                    {{ $pretty($lead->phone) }}
                                </span>
                                @if ($lead->city)
                                    <span>
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 21s7-6.2 7-11a7 7 0 1 0-14 0c0 4.8 7 11 7 11z"/><circle cx="12" cy="10" r="2.2"/></svg>
                                        {{ $lead->city }}
                                    </span>
                                @endif
                            </div>
                        </div>
                    </div>
                    <div class="rem-owner">
                        <i>{{ $initials($ownerName) }}</i>
                        <div>
                            <strong>{{ $ownerName }}</strong>
                            <small>{{ $lead->ownerId ? 'Counsellor' : 'Waiting' }}</small>
                        </div>
                    </div>
                    <a class="vis-open" href="/employee/leads/{{ $lead->id }}">Open file</a>
                </article>
            @empty
                <div class="rem-empty">
                    <span>@include('partials.icon', ['name' => 'split'])</span>
                    <strong>No open files to assign</strong>
                    <p>Closed and enrolled students stay off this list.</p>
                </div>
            @endforelse
        </div>
    </form>
</div>
<script>
(function () {
    const form = document.getElementById('asg-form');
    if (!form) return;
    const all = document.getElementById('asg-all');
    const n = document.getElementById('asg-n');
    const go = form.querySelector('.asg-go');
    const picks = function () { return Array.from(form.querySelectorAll('.asg-pick')); };
    const sync = function () {
        const boxes = picks();
        const checked = boxes.filter(function (box) { return box.checked; }).length;
        n.textContent = String(checked);
        all.checked = boxes.length > 0 && checked === boxes.length;
        all.indeterminate = checked > 0 && checked < boxes.length;
        go.disabled = checked === 0;
        boxes.forEach(function (box) {
            box.closest('.asg-card').classList.toggle('on', box.checked);
        });
    };
    all.addEventListener('change', function () {
        picks().forEach(function (box) { box.checked = all.checked; });
        sync();
    });
    form.addEventListener('change', function (event) {
        if (event.target.classList.contains('asg-pick')) sync();
    });
    form.addEventListener('submit', function (event) {
        if (picks().filter(function (box) { return box.checked; }).length === 0) {
            event.preventDefault();
        }
    });
    sync();
})();
</script>
@endsection
