@extends('layouts.app')
@php
    $link = function (array $extra = []) {
        $query = request()->except(['page']);
        foreach ($extra as $key => $value) {
            if ($value === null || $value === '') {
                unset($query[$key]);
            } else {
                $query[$key] = $value;
            }
        }
        $built = http_build_query($query);

        return '/employee/reminders'.($built !== '' ? '?'.$built : '');
    };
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
    $whenWord = function ($due, string $bucket) {
        if ($bucket === 'completed') {
            return 'Done';
        }
        if ($bucket === 'overdue') {
            return 'Overdue';
        }
        if (! $due) {
            return '';
        }
        $day = $due->copy()->timezone('Asia/Kolkata')->startOfDay();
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

        return 'Overdue';
    };
    $chipLabels = ['' => 'All', 'today' => 'Today', 'upcoming' => 'Upcoming', 'completed' => 'Completed', 'overdue' => 'Overdue'];
@endphp
@section('title-ico')
    <span class="page-head-ico rem-head-ico">@include('partials.icon', ['name' => 'calendar'])</span>
@endsection
@section('top')
    <button class="rem-add" type="button" id="rem-add-open">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 5v14M5 12h14"/></svg>
        Add reminder
    </button>
@endsection
@section('content')
<div class="rem-board">
    <section class="rem-stats">
        <a href="{{ $link(['bucket' => 'today']) }}" class="rem-stat amber {{ $filters['bucket'] === 'today' ? 'on' : '' }}">
            <span>@include('partials.icon', ['name' => 'calendar'])</span>
            <div>
                <small>Due today</small>
                <b>{{ $counts['today'] }}</b>
                <em>Needs attention</em>
            </div>
        </a>
        <a href="{{ $link(['bucket' => 'upcoming']) }}" class="rem-stat blue {{ $filters['bucket'] === 'upcoming' ? 'on' : '' }}">
            <span>@include('partials.icon', ['name' => 'clock'])</span>
            <div>
                <small>Upcoming</small>
                <b>{{ $counts['upcoming'] }}</b>
                <em>Next 7 days</em>
            </div>
        </a>
        <a href="{{ $link(['bucket' => 'completed']) }}" class="rem-stat green {{ $filters['bucket'] === 'completed' ? 'on' : '' }}">
            <span>@include('partials.icon', ['name' => 'check'])</span>
            <div>
                <small>Completed</small>
                <b>{{ $counts['completed'] }}</b>
                <em>This week</em>
            </div>
        </a>
        <a href="{{ $link(['bucket' => 'overdue']) }}" class="rem-stat rose {{ $filters['bucket'] === 'overdue' ? 'on' : '' }}">
            <span>@include('partials.icon', ['name' => 'hourglass'])</span>
            <div>
                <small>Overdue</small>
                <b>{{ $counts['overdue'] }}</b>
                <em>Past due</em>
            </div>
        </a>
    </section>

    <form id="rem-filters" class="rem-panel" method="get" action="/employee/reminders">
        <div class="rem-tabs">
            @foreach ($chipLabels as $key => $label)
                <a href="{{ $link(['bucket' => $key]) }}" class="{{ $filters['bucket'] === $key ? 'on' : '' }}">
                    {{ $label }}
                    <b>{{ $key === '' ? $chips['all'] : ($chips[$key] ?? 0) }}</b>
                </a>
            @endforeach
        </div>
        <div class="rem-tools">
            <label class="rem-search">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3-3"/></svg>
                <input name="q" value="{{ $filters['q'] }}" placeholder="Search student, phone or note">
            </label>
            <select name="owner" aria-label="Assigned to" onchange="this.form.submit()">
                <option value="">All assignees</option>
                <option value="none" @selected($filters['owner'] === 'none')>Unassigned</option>
                @foreach ($counsellors as $counsellor)
                    <option value="{{ $counsellor->id }}" @selected($filters['owner'] === $counsellor->id)>{{ $counsellor->name }}</option>
                @endforeach
            </select>
            <label class="rem-range">
                <span>From</span>
                <input type="date" name="from" value="{{ $filters['from'] }}" aria-label="From date" onchange="this.form.submit()">
                <span>To</span>
                <input type="date" name="to" value="{{ $filters['to'] }}" aria-label="To date" onchange="this.form.submit()">
            </label>
            @if ($filters['bucket'] !== '')<input type="hidden" name="bucket" value="{{ $filters['bucket'] }}">@endif
        </div>
    </form>

    <div class="rem-sheet">
        @if ($rows->count())
            <div class="rem-head" aria-hidden="true">
                <span>When</span>
                <span>Reminder</span>
                <span>Student</span>
                <span>Assigned</span>
                <span>Actions</span>
            </div>
        @endif
    <div class="rem-list">
        @forelse ($rows as $row)
            @php
                $when = $row->due?->copy()->timezone('Asia/Kolkata');
                $ownerName = $row->owner ?: 'Unassigned';
            @endphp
            <article class="rem-card {{ $row->bucket }}">
                <div class="rem-date {{ $row->bucket }}">
                    <b>{{ $when?->format('d') ?? '—' }}</b>
                    <span>{{ $when?->format('M') ?? '' }}</span>
                    <small>{{ $when?->format('h:i A') ?? '' }}</small>
                </div>
                <div class="rem-body">
                    <em class="rem-flag {{ $row->bucket }}">{{ $whenWord($row->due, $row->bucket) }}</em>
                    <a class="rem-title" href="/employee/leads/{{ $row->leadId }}">{{ $row->title }}</a>
                    <p>{{ $row->detail }}</p>
                    @if (!empty($row->note))<p class="fu-note-box"><strong>Note:</strong> {{ $row->note }}</p>@endif
                    <small>{{ $row->dispatchSummary }}</small>
                </div>
                <a class="rem-person" href="/employee/leads/{{ $row->leadId }}">
                    <i>{{ $initials($row->name) }}</i>
                    <div>
                        <strong>{{ $row->name }}</strong>
                        <small>{{ $pretty($row->phone) }}@if ($row->city !== '') · {{ $row->city }}@endif</small>
                    </div>
                </a>
                <div class="rem-owner">
                    <i>{{ $initials($ownerName) }}</i>
                    <div>
                        <strong>{{ $ownerName }}</strong>
                        <small>{{ $row->role }}</small>
                    </div>
                </div>
                <div class="rem-acts">
                    @if ($row->pending)
                        <form method="post" action="/employee/follow-ups/{{ $row->id }}/done">
                            @csrf
                            <button class="rem-done" type="submit">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 6L9 17l-5-5"/></svg>
                                Mark done
                            </button>
                        </form>
                        <button class="rem-shift" type="button">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="4" y="5" width="16" height="15" rx="2"/><path d="M8 3v4M16 3v4M4 10h16"/></svg>
                            Reschedule
                        </button>
                        <form class="rem-reschedule" hidden method="post" action="/employee/follow-ups/{{ $row->id }}/reschedule">
                            @csrf
                            <input type="datetime-local" name="dueAt" value="{{ $when?->format('Y-m-d\TH:i') }}" required>
                            <input name="resolutionNote" placeholder="Why rescheduled?">
                            <button class="rem-done" type="submit">Save</button>
                        </form>
                        <form method="post" action="/employee/follow-ups/{{ $row->id }}/cancel" onsubmit="return confirm('Cancel this reminder?')">
                            @csrf
                            <button class="lf-del" type="submit">Cancel</button>
                        </form>
                    @endif
                    <a class="rem-more" href="/employee/leads/{{ $row->leadId }}">Open file</a>
                </div>
            </article>
        @empty
            <div class="rem-empty">
                <span>@include('partials.icon', ['name' => 'bell'])</span>
                <strong>No reminders here</strong>
                <p>Nothing is due in this window. Add one, or switch the filter.</p>
            </div>
        @endforelse
    </div>
    </div>

    <footer class="lead-pager">
        <span>Showing {{ $rows->firstItem() ?? 0 }} to {{ $rows->lastItem() ?? 0 }} of {{ $rows->total() }} reminders</span>
        <div>
            @if ($rows->currentPage() > 1)<a href="{{ $rows->previousPageUrl() }}" aria-label="Previous page">‹</a>@endif
            @php $ellipsis = false; @endphp
            @for ($page = 1; $page <= $rows->lastPage(); $page++)
                @if ($rows->lastPage() <= 8 || $page === 1 || $page === $rows->lastPage() || abs($page - $rows->currentPage()) <= 2)
                    <a href="{{ $rows->url($page) }}" class="{{ $page === $rows->currentPage() ? 'on' : '' }}">{{ $page }}</a>
                    @php $ellipsis = false; @endphp
                @elseif (! $ellipsis)
                    <span>…</span>
                    @php $ellipsis = true; @endphp
                @endif
            @endfor
            @if ($rows->hasMorePages())<a href="{{ $rows->nextPageUrl() }}" aria-label="Next page">›</a>@endif
        </div>
        <label>Rows per page
            <select name="per" form="rem-filters" aria-label="Rows per page" onchange="this.form.submit()">
                @foreach ([10, 20, 50] as $size)
                    <option value="{{ $size }}" @selected($filters['per'] === $size)>{{ $size }}</option>
                @endforeach
            </select>
        </label>
    </footer>
</div>
<div class="lead-shade" id="rem-shade" hidden></div>
<aside id="add-reminder" class="lead-drawer {{ $errors->any() ? 'open' : '' }}">
    <header>
        <h2>Add reminder</h2>
        <button type="button" id="rem-add-close" aria-label="Close">×</button>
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
        <label>What to remember<textarea name="reason" rows="3" required placeholder="Call back about fees, visit, or a parent note">{{ old('reason') }}</textarea></label>
        @include('partials.follow-up-slot')
        <button class="task-add" type="submit">Save reminder</button>
    </form>
</aside>
@endsection
@section('scripts')
<script>
const drawer = document.getElementById('add-reminder');
const shade = document.getElementById('rem-shade');
const openDrawer = () => { drawer.classList.add('open'); shade.hidden = false; };
const closeDrawer = () => { drawer.classList.remove('open'); shade.hidden = true; };
document.getElementById('rem-add-open')?.addEventListener('click', openDrawer);
document.getElementById('rem-add-close')?.addEventListener('click', closeDrawer);
shade?.addEventListener('click', closeDrawer);
if (drawer.classList.contains('open')) openDrawer();
document.querySelectorAll('.rem-shift').forEach((button) => {
    button.addEventListener('click', () => {
        const form = button.nextElementSibling;
        if (form) form.hidden = !form.hidden;
    });
});
</script>
@endsection

