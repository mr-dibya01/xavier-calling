@extends('layouts.app')
@php
    $link = function (array $extra = [], array $drop = []) {
        $query = request()->except($drop);
        foreach ($extra as $key => $value) {
            if ($value === null || $value === '') {
                unset($query[$key]);
            } else {
                $query[$key] = $value;
            }
        }
        $built = http_build_query($query);

        return '/employee/follow-ups'.($built !== '' ? '?'.$built : '');
    };
    $pretty = function (?string $phone) {
        $digits = preg_replace('/\D+/', '', (string) $phone) ?? '';
        if (str_starts_with($digits, '91') && strlen($digits) > 10) {
            $rest = substr($digits, 2);

            return '+91 '.substr($rest, 0, 5).' '.substr($rest, 5);
        }

        return $phone ?: '';
    };
    $initials = function (?string $name) {
        $parts = preg_split('/\s+/', trim((string) $name)) ?: [];

        return strtoupper(mb_substr((string) ($parts[0] ?? '?'), 0, 1).mb_substr((string) ($parts[1] ?? ''), 0, 1));
    };
    $tones = ['#dbeafe|#1d4ed8', '#ffedd5|#c2410c', '#fce7f3|#be185d', '#dcfce7|#15803d', '#ede9fe|#6d28d9', '#e0f2fe|#0369a1'];
    $chipLabels = [
        '' => 'All',
        'overdue' => 'Overdue',
        'today' => 'Due Today',
        'upcoming' => 'Upcoming',
        'completed' => 'Completed',
        'rescheduled' => 'Rescheduled',
        'cancelled' => 'Cancelled',
    ];
    $sectionOrder = [
        'overdue' => ['Overdue', 'Past scheduled date/time — action needed', 'rose'],
        'today' => ['Due Today', 'Scheduled for later today (IST)', 'amber'],
        'upcoming' => ['Upcoming', 'Scheduled for upcoming days', 'blue'],
        'completed' => ['Completed', 'Finished follow-ups with outcome notes', 'green'],
    ];
@endphp
@section('top')
    <a class="lead-tool {{ $filters['when'] === 'today' ? 'on' : '' }}" href="{{ $link(['when' => $filters['when'] === 'today' ? '' : 'today']) }}">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="4" y="5" width="16" height="15" rx="2"/><path d="M8 3v4M16 3v4M4 10h16"/></svg>
        Today
    </a>
    <a class="lead-tool {{ $filters['when'] === 'week' ? 'on' : '' }}" href="{{ $link(['when' => $filters['when'] === 'week' ? '' : 'week']) }}">This Week</a>
    <a class="lead-tool" href="/employee/follow-ups/export?{{ http_build_query(request()->query()) }}">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 4v12"/><path d="M7 11l5 5 5-5"/><path d="M4 20h16"/></svg>
        Export
    </a>
    <button class="task-add" type="button" id="fu-add-open">+ Add Follow-up</button>
@endsection
@section('content')
<div class="fu-board">
    @if (session('status'))
        <div class="fu-alert-ok" role="status">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="fu-alert-err" role="alert">{{ $errors->first() }}</div>
    @endif

    <div class="fu-stats">
        <a href="{{ $link(['bucket' => 'overdue']) }}" class="fu-stat rose">
            <span>@include('partials.icon', ['name' => 'clock'])</span>
            <div><small>Overdue</small><b>{{ $counts['overdue'] }}</b><em>Needs attention</em></div>
        </a>
        <a href="{{ $link(['bucket' => 'today']) }}" class="fu-stat amber">
            <span>@include('partials.icon', ['name' => 'calendar'])</span>
            <div><small>Due Today</small><b>{{ $counts['today'] }}</b><em>Call / message</em></div>
        </a>
        <a href="{{ $link(['bucket' => 'upcoming']) }}" class="fu-stat blue">
            <span>@include('partials.icon', ['name' => 'calendar'])</span>
            <div><small>Upcoming</small><b>{{ $counts['upcoming'] }}</b><em>Scheduled next</em></div>
        </a>
        <a href="{{ $link(['bucket' => 'completed']) }}" class="fu-stat green">
            <span>@include('partials.icon', ['name' => 'check'])</span>
            <div><small>Completed</small><b>{{ $counts['completed'] }}</b><em>Finished callbacks</em></div>
        </a>
    </div>

    <form id="fu-filters" class="lead-filters" method="get" action="/employee/follow-ups">
        @if ($filters['when'] !== '')<input type="hidden" name="when" value="{{ $filters['when'] }}">@endif
        <label class="lead-search">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3-3"/></svg>
            <input name="q" value="{{ $filters['q'] }}" placeholder="Search student, phone, reason or note">
        </label>
        <select name="bucket" aria-label="Status" onchange="this.form.submit()">
            <option value="">All statuses</option>
            @foreach (['overdue' => 'Overdue', 'today' => 'Due Today', 'pending' => 'Pending (Future)', 'upcoming' => 'Upcoming', 'completed' => 'Completed', 'rescheduled' => 'Rescheduled', 'cancelled' => 'Cancelled'] as $key => $label)
                <option value="{{ $key }}" @selected($filters['bucket'] === $key)>{{ $label }}</option>
            @endforeach
        </select>
        @if (auth()->user()->isAdmin())
            <select name="owner" aria-label="Counsellor" onchange="this.form.submit()">
                <option value="">All Counsellors</option>
                <option value="none" @selected($filters['owner'] === 'none')>Unassigned</option>
                @foreach ($counsellors as $counsellor)
                    <option value="{{ $counsellor->id }}" @selected($filters['owner'] === $counsellor->id)>{{ $counsellor->name }}</option>
                @endforeach
            </select>
        @endif
        <select name="mode" aria-label="Channel mode" onchange="this.form.submit()">
            <option value="">All channels</option>
            <option value="ai" @selected($filters['mode'] === 'ai')>AI + WhatsApp</option>
            <option value="manual" @selected($filters['mode'] === 'manual')>Staff task</option>
        </select>
        <select name="type" aria-label="Follow-up type" onchange="this.form.submit()">
            <option value="">All types</option>
            @foreach ($types as $type)
                <option value="{{ \Illuminate\Support\Str::slug($type) }}" @selected($filters['type'] === \Illuminate\Support\Str::slug($type))>{{ $type }}</option>
            @endforeach
        </select>
        <label class="fu-dates">Date
            <input type="date" name="from" value="{{ $filters['from'] }}" aria-label="From" onchange="this.form.submit()">
            <input type="date" name="to" value="{{ $filters['to'] }}" aria-label="To" onchange="this.form.submit()">
        </label>
        <a class="lead-reset" href="/employee/follow-ups">Reset</a>
    </form>

    <div class="lead-tabs">
        @foreach ($chipLabels as $key => $label)
            <a href="{{ $link(['bucket' => $key]) }}" class="{{ $filters['bucket'] === $key ? 'on' : '' }}">
                {{ $label }} ({{ $key === '' ? $chips['all'] : ($chips[$key] ?? 0) }})
            </a>
        @endforeach
    </div>

    <div class="fu-sheet">
        @if ($filters['bucket'] === '')
            @php $anyShown = false; @endphp
            @foreach ($sectionOrder as $secKey => [$secTitle, $secHint, $secTone])
                @php $items = $sections[$secKey] ?? collect(); @endphp
                @if ($items->isNotEmpty())
                    @php $anyShown = true; @endphp
                    <section class="fu-section" data-section="{{ $secKey }}">
                        <header class="fu-section-head is-{{ $secTone }}">
                            <div>
                                <h3>{{ $secTitle }} <span>({{ $items->count() }})</span></h3>
                                <small>{{ $secHint }}</small>
                            </div>
                        </header>
                        <div class="fu-list">
                            @foreach ($items as $row)
                                @include('partials.follow-up-card', ['row' => $row])
                            @endforeach
                        </div>
                    </section>
                @endif
            @endforeach

            @if (($sections['rescheduled'] ?? collect())->isNotEmpty() || ($sections['cancelled'] ?? collect())->isNotEmpty())
                @php $anyShown = true; @endphp
                <details class="fu-history-group">
                    <summary>Rescheduled ({{ ($sections['rescheduled'] ?? collect())->count() }}) &amp; Cancelled ({{ ($sections['cancelled'] ?? collect())->count() }}) History</summary>
                    <div class="fu-list" style="margin-top:12px;">
                        @foreach (($sections['rescheduled'] ?? collect())->concat($sections['cancelled'] ?? collect()) as $row)
                            @include('partials.follow-up-card', ['row' => $row])
                        @endforeach
                    </div>
                </details>
            @endif

            @if (! $anyShown)
                <div class="task-empty">No follow-ups match.</div>
            @endif
        @else
            <div class="fu-list">
                @forelse ($rows as $row)
                    @include('partials.follow-up-card', ['row' => $row])
                @empty
                    <div class="task-empty">No follow-ups match.</div>
                @endforelse
            </div>
        @endif
    </div>
</div>

<div class="lead-shade" id="fu-shade" hidden></div>
<aside id="add-follow" class="lead-drawer {{ $errors->has('leadId') || $errors->has('reason') ? 'open' : '' }}">
    <header>
        <h2>Add Follow-up</h2>
        <button type="button" id="fu-add-close" aria-label="Close">×</button>
    </header>
    <form method="post" action="/employee/follow-ups">
        @csrf
        <label>Student
            <select name="leadId" required>
                <option value="">Select student</option>
                @foreach ($leads as $lead)
                    <option value="{{ $lead->id }}" @selected(old('leadId') === $lead->id)>{{ $lead->name }}</option>
                @endforeach
            </select>
        </label>
        <label>Reason<textarea name="reason" rows="2" required placeholder="Why are we calling back?">{{ old('reason') }}</textarea></label>
        <label>Counsellor note<textarea name="note" rows="2" placeholder="Optional note for this callback">{{ old('note') }}</textarea></label>
        <label>Previous context<textarea name="previousContext" rows="2" placeholder="Auto-filled from student calls/notes if left blank">{{ old('previousContext') }}</textarea></label>
        @if (auth()->user()->isAdmin() && $counsellors->isNotEmpty())
            <label>Assign counsellor
                <select name="counsellorId">
                    <option value="">Use lead's assigned counsellor</option>
                    @foreach ($counsellors as $c)
                        <option value="{{ $c->id }}" @selected(old('counsellorId') === $c->id)>{{ $c->name }}</option>
                    @endforeach
                </select>
            </label>
        @endif
        @include('partials.follow-up-slot')
        <button class="task-add" type="submit">Save Follow-up</button>
    </form>
</aside>
@endsection
@section('scripts')
<script>
const drawer = document.getElementById('add-follow');
const shade = document.getElementById('fu-shade');
const openDrawer = () => { drawer?.classList.add('open'); if (shade) shade.hidden = false; };
const closeDrawer = () => { drawer?.classList.remove('open'); if (shade) shade.hidden = true; };
document.getElementById('fu-add-open')?.addEventListener('click', openDrawer);
document.getElementById('fu-add-close')?.addEventListener('click', closeDrawer);
shade?.addEventListener('click', closeDrawer);
if (drawer?.classList.contains('open')) openDrawer();

document.querySelectorAll('.fu-panel-toggle').forEach((button) => {
    button.addEventListener('click', () => {
        const targetId = button.getAttribute('data-target');
        const panel = targetId ? document.getElementById(targetId) : null;
        if (!panel) return;
        const container = button.closest('.fu-actions');
        container?.querySelectorAll('.fu-inline-panel').forEach((el) => {
            if (el !== panel) el.hidden = true;
        });
        panel.hidden = !panel.hidden;
    });
});

document.querySelectorAll('.fu-next-check').forEach((checkbox) => {
    checkbox.addEventListener('change', () => {
        const form = checkbox.closest('form');
        const box = form?.querySelector('.fu-next-fields');
        if (!box) return;
        box.hidden = !checkbox.checked;
        box.querySelectorAll('input[name="nextDueAt"], input[name="nextReason"]').forEach((inp) => {
            inp.required = checkbox.checked;
        });
    });
});
</script>
@endsection
