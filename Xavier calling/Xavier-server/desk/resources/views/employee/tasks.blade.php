@extends('layouts.app')
@section('top')
    <a class="task-add" href="/employee/leads#add-lead">+ Add New Lead</a>
@endsection
@section('content')
@php
    $pretty = function (?string $phone): string {
        $digits = preg_replace('/\D+/', '', (string) $phone) ?? '';
        if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
            $digits = substr($digits, 2);
        }
        if (strlen($digits) === 10) {
            return '+91 '.substr($digits, 0, 5).' '.substr($digits, 5);
        }
        return $phone ?: '';
    };
    $initialsOf = function (?string $name): string {
        $parts = array_values(array_filter(preg_split('/\s+/', trim((string) $name)) ?: []));
        if ($parts === []) {
            return '?';
        }
        if (count($parts) > 1) {
            return mb_strtoupper(mb_substr($parts[0], 0, 1).mb_substr($parts[1], 0, 1));
        }

        return mb_strtoupper(mb_substr($parts[0], 0, 2));
    };
    $avaTones = [['#dbeafe', '#1d4ed8'], ['#dcfce7', '#15803d'], ['#ede9fe', '#6d28d9'], ['#fce7f3', '#be185d'], ['#ffedd5', '#c2410c'], ['#e0e7ff', '#0369a1']];
    $avaTone = function (?string $name) use ($avaTones): array {
        return $avaTones[abs(crc32((string) ($name ?: '?'))) % count($avaTones)];
    };
    $kindOf = function (string $reason): string {
        $text = strtolower($reason);
        if (str_contains($text, 'campus') || str_contains($text, 'visit')) return 'Campus Visit';
        if (str_contains($text, 'fee')) return 'Fee Query';
        if (str_contains($text, 'first')) return 'First Call';
        if (str_contains($text, 'no answer') || str_contains($text, 'no response')) return 'No Response';
        if (str_contains($text, 'nurture')) return 'Nurture';
        return 'Call Back';
    };
    $pct = function (int $done, int $total): int {
        return $total > 0 ? (int) round(($done / $total) * 100) : 0;
    };
@endphp
<div class="task-board">
    <section class="task-stats">
        <article class="task-stat rose">
            <span>@include('partials.icon', ['name' => 'clock'])</span>
            <div><b>{{ $overdueCount }}</b><small>Overdue Follow-ups</small><em>Past their due time</em></div>
        </article>
        <article class="task-stat blue">
            <span>@include('partials.icon', ['name' => 'phone'])</span>
            <div><b>{{ $dueTodayCount }}</b><small>Calls to Make</small><em>Due today</em></div>
        </article>
        <article class="task-stat amber">
            <span>@include('partials.icon', ['name' => 'pin'])</span>
            <div><b>{{ $visitCount }}</b><small>Campus Visits</small><em>Scheduled today</em></div>
        </article>
        <article class="task-stat green">
            <span>@include('partials.icon', ['name' => 'checklist'])</span>
            <div><b>{{ $doneToday }}</b><small>Completed Tasks</small><em>Marked done today</em></div>
        </article>
    </section>

    <div class="task-grid">
        <section class="task-panel" id="task-list">
            <header class="task-list-head">
                <h2>@include('partials.icon', ['name' => 'bell']) Today's Follow-ups (<span id="task-count">{{ $tasks->count() }}</span>)</h2>
                <div class="task-filters">
                    <button type="button" class="on" data-filter="all">All {{ $tasks->count() }}</button>
                    <button type="button" data-filter="overdue">Overdue {{ $overdueCount }}</button>
                    <button type="button" data-filter="today">Due Today {{ $tasks->filter(fn ($item) => $item->dueAt && $item->dueAt->gte(now()) && $item->dueAt->copy()->timezone('Asia/Kolkata')->isSameDay($nowIst))->count() }}</button>
                    <button type="button" data-filter="upcoming">Upcoming {{ $tasks->filter(fn ($item) => $item->dueAt && $item->dueAt->copy()->timezone('Asia/Kolkata')->gt($nowIst->copy()->endOfDay()))->count() }}</button>
                </div>
            </header>
            <div class="task-table">
                @forelse ($tasks as $item)
                    @php
                        $due = $item->dueAt?->copy()->timezone('Asia/Kolkata');
                        $bucket = ! $due ? 'upcoming' : ($item->dueAt->lt(now()) ? 'overdue' : ($due->isSameDay($nowIst) ? 'today' : 'upcoming'));
                        $status = $bucket === 'overdue' ? 'Overdue' : ($bucket === 'today' ? 'Due Today' : 'Upcoming');
                        $kind = $kindOf((string) $item->reason);
                        $tone = $avaTone($item->lead->name ?? '');
                    @endphp
                    <article class="task-row" data-bucket="{{ $bucket }}">
                        <form class="task-check" method="post" action="/employee/follow-ups/{{ $item->id }}/done">
                            @csrf
                            <input type="checkbox" aria-label="Mark done" onchange="this.form.submit()">
                        </form>
                        <div class="task-body">
                            <div class="task-person">
                                <i style="background:{{ $tone[0] }};color:{{ $tone[1] }}">{{ $initialsOf($item->lead->name ?? '') }}</i>
                                <div>
                                    <a href="/employee/leads/{{ $item->leadId }}"><strong>{{ $item->lead->name ?? 'Student' }}</strong></a>
                                    <small>{{ $pretty($item->lead->phone ?? '') }}</small>
                                </div>
                            </div>
                            <p>{{ $item->reason }}</p>
                            <div class="task-meta">
                                <em class="task-kind {{ \Illuminate\Support\Str::slug($kind) }}">{{ $kind }}</em>
                                <time>{{ $due ? $due->format('d M Y') : '—' }}@if ($due)<small>{{ $due->format('h:i A') }}</small>@endif</time>
                                <b class="task-state {{ $bucket }}">{{ $status }}</b>
                            </div>
                        </div>
                        @if ($item->lead)
                            <form class="task-dial" method="post" action="/employee/leads/{{ $item->leadId }}/dial">
                                @csrf
                                <button class="task-call" type="submit">Call</button>
                            </form>
                        @endif
                    </article>
                @empty
                    <p class="task-empty">No follow-ups are waiting.</p>
                @endforelse
            </div>
        </section>

        <aside class="task-side">
            <section class="task-panel">
                <header>
                    <h2>Today's Calendar</h2>
                    <a href="/employee/follow-ups">View All</a>
                </header>
                @forelse ($calendar as $slot)
                    <div class="task-slot {{ $slot['kind'] }}">
                        <time>{{ $slot['at'] ? $slot['at']->copy()->timezone('Asia/Kolkata')->format('h:i A') : '—' }}</time>
                        <div>
                            <strong>{{ $slot['title'] }}</strong>
                            <small>{{ $slot['who'] }}</small>
                        </div>
                    </div>
                @empty
                    <div class="task-empty-state"><span>@include('partials.icon', ['name' => 'clock'])</span><p>Nothing is scheduled for today.</p></div>
                @endforelse
            </section>

            <section class="task-panel">
                <h2>Quick Actions</h2>
                <div class="task-actions">
                    <a class="go" href="#task-list">@include('partials.icon', ['name' => 'phone']) Start Calling</a>
                    <a class="add" href="/employee/leads#add-lead">@include('partials.icon', ['name' => 'user']) Add New Lead</a>
                    <a class="remind" href="/employee/reminders">@include('partials.icon', ['name' => 'bell']) View Reminders</a>
                    <a class="visit" href="/employee/visits">@include('partials.icon', ['name' => 'pin']) Book Campus Visit</a>
                </div>
            </section>

            <section class="task-panel">
                <h2>Today's Progress</h2>
                <div class="task-meter{{ $callsTotal === 0 ? ' is-empty' : '' }}"><span>Calls Done</span><b>{{ $callsDone }} / {{ $callsTotal }}</b><i><em style="width:{{ $pct($callsDone, $callsTotal) }}%"></em></i></div>
                <div class="task-meter{{ $followTotal === 0 ? ' is-empty' : '' }}"><span>Follow-ups Completed</span><b>{{ $doneToday }} / {{ $followTotal }}</b><i><em style="width:{{ $pct($doneToday, $followTotal) }}%"></em></i></div>
                <div class="task-meter{{ $visitsScheduled === 0 ? ' is-empty' : '' }}"><span>Visits Done</span><b>{{ $visitsDone }} / {{ $visitsScheduled }}</b><i><em style="width:{{ $pct($visitsDone, $visitsScheduled) }}%"></em></i></div>
            </section>
        </aside>
    </div>
</div>
@endsection
@section('scripts')
<script>
document.querySelectorAll('[data-filter]').forEach(function (button) {
    button.addEventListener('click', function () {
        var filter = button.getAttribute('data-filter');
        document.querySelectorAll('[data-filter]').forEach(function (item) {
            item.classList.toggle('on', item === button);
        });
        var shown = 0;
        document.querySelectorAll('[data-bucket]').forEach(function (row) {
            var hide = filter !== 'all' && row.getAttribute('data-bucket') !== filter;
            row.hidden = hide;
            if (!hide) shown += 1;
        });
        var count = document.getElementById('task-count');
        if (count) count.textContent = String(shown);
    });
});
</script>
@endsection
