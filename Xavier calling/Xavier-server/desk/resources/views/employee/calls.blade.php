@extends('layouts.app')
@php
    $dirLabel = ['INBOUND' => 'Inbound', 'OUTBOUND' => 'Outbound', 'BROWSER' => 'Browser'];
    $statusLabel = ['QUEUED' => 'Queued', 'RINGING' => 'Ringing', 'IN_PROGRESS' => 'In Progress', 'COMPLETED' => 'Completed', 'NO_ANSWER' => 'No Answer', 'BUSY' => 'Busy', 'FAILED' => 'Failed'];
    $outcomeLabel = ['INTERESTED' => 'Interested', 'NOT_INTERESTED' => 'Not Interested', 'CALLBACK' => 'Callback', 'TRANSFERRED' => 'Transferred', 'NO_ANSWER' => 'No Answer', 'WRONG_NUMBER' => 'Wrong Number', 'INCOMPLETE' => 'Incomplete', 'ENROLLED' => 'Enrolled'];
    $tones = ['#dbeafe|#1d4ed8', '#dcfce7|#15803d', '#ede9fe|#6d28d9', '#fce7f3|#be185d', '#ffedd5|#c2410c', '#e0f2fe|#0369a1'];
    $pretty = function (?string $phone) {
        $digits = preg_replace('/\D+/', '', (string) $phone) ?? '';
        if (str_starts_with($digits, '91') && strlen($digits) > 10) {
            $rest = substr($digits, 2);

            return '+91 '.substr($rest, 0, 5).' '.substr($rest, 5);
        }

        return $phone ?: '—';
    };
    $initials = function (?string $name) {
        $parts = preg_split('/\s+/', trim((string) $name)) ?: [];

        return strtoupper(mb_substr((string) ($parts[0] ?? '?'), 0, 1).mb_substr((string) ($parts[1] ?? ''), 0, 1));
    };
    $toneOf = function (?string $name) use ($tones) {
        $pair = $tones[abs(crc32((string) $name)) % count($tones)];
        [$bg, $fg] = explode('|', $pair);

        return [$bg, $fg];
    };
    $agentOf = function ($call) {
        return $call->counsellor->name ?? 'Priya Mohanty';
    };
    $openUrl = function (string $id) {
        $query = request()->except('page');
        $query['open'] = $id;

        return '/employee/calls?'.http_build_query($query);
    };
    $closeUrl = '/employee/calls'.(($built = http_build_query(request()->except(['page', 'open']))) !== '' ? '?'.$built : '');
    $showExtra = $filters['agent'] !== '';
@endphp
@section('top')
    <a class="lead-tool" href="/employee/calls/export?{{ http_build_query(request()->except(['page', 'open'])) }}">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 4v12"/><path d="M7 11l5 5 5-5"/><path d="M4 20h16"/></svg>
        Export
    </a>
@endsection
@section('content')
<div class="call-board {{ $open ? 'has-detail' : '' }}">
    <div class="call-main">
        <div class="call-stats">
            @foreach ($cards as $card)
                @php $pct = (int) preg_replace('/\D+/', '', (string) ($card['hint']['text'] ?? '0')); @endphp
                <article class="lead-stat {{ $card['tone'] }} {{ ($card['tone'] ?? '') === 'mint' ? 'has-ring' : '' }}">
                    <span>@include('partials.icon', ['name' => $card['icon'] ?? 'phone'])</span>
                    <div>
                        <small>{{ $card['label'] }}</small>
                        <b>{{ $card['value'] }}</b>
                        <em class="{{ $card['hint']['tone'] }}">{{ $card['hint']['text'] }}</em>
                    </div>
                    @if (($card['tone'] ?? '') === 'mint')
                        <div class="call-ring" style="--p: {{ $pct }}"><b>{{ $pct }}%</b></div>
                    @endif
                </article>
            @endforeach
        </div>
        <form id="call-filters" class="call-filters" method="get" action="/employee/calls">
            @if ($filters['open'] !== '')<input type="hidden" name="open" value="{{ $filters['open'] }}">@endif
            <label class="lead-search">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3-3"/></svg>
                <input name="q" value="{{ $filters['q'] }}" placeholder="Search by student name or phone number...">
            </label>
            <label class="call-field">
                <span>Direction</span>
                <select name="direction" aria-label="Direction">
                    <option value="">All</option>
                    @foreach ($dirLabel as $key => $label)
                        <option value="{{ $key }}" @selected($filters['direction'] === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label class="call-field">
                <span>Status</span>
                <select name="status" aria-label="Status">
                    <option value="">All</option>
                    @foreach ($statusLabel as $key => $label)
                        <option value="{{ $key }}" @selected($filters['status'] === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label class="call-field">
                <span>Outcome</span>
                <select name="outcome" aria-label="Outcome">
                    <option value="">All</option>
                    @foreach ($outcomeLabel as $key => $label)
                        <option value="{{ $key }}" @selected($filters['outcome'] === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <div class="call-dates">
                <input type="date" name="from" value="{{ $filters['from'] }}" aria-label="From" placeholder="dd-mm-yyyy">
                <em>to</em>
                <input type="date" name="to" value="{{ $filters['to'] }}" aria-label="To" placeholder="dd-mm-yyyy">
            </div>
            <button class="task-add" type="submit">Apply</button>
            <a class="lead-reset" href="/employee/calls">Reset</a>
            <button class="lead-tool call-more" type="button" id="call-more" aria-expanded="{{ $showExtra ? 'true' : 'false' }}">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 6h16"/><path d="M7 12h10"/><path d="M10 18h4"/></svg>
                More Filters
            </button>
            <div class="call-extra {{ $showExtra ? 'is-open' : '' }}" id="call-extra">
                <label class="call-field">
                    <span>Agent</span>
                    <select name="agent" aria-label="Agent">
                        <option value="">All</option>
                        <option value="ai" @selected($filters['agent'] === 'ai')>Priya Mohanty (AI)</option>
                        <option value="staff" @selected($filters['agent'] === 'staff')>Staff</option>
                    </select>
                </label>
            </div>
        </form>
        <div class="lead-table-wrap">
            <table class="lead-table call-table">
                <thead>
                    <tr>
                        <th><input id="call-all" type="checkbox" aria-label="Select all"></th>
                        <th>#</th>
                        <th>Student</th>
                        <th>Phone</th>
                        <th>Direction</th>
                        <th>Status</th>
                        <th>Outcome</th>
                        <th>Duration</th>
                        <th>Date &amp; Time <span class="call-sort">↕</span></th>
                        <th>Agent</th>
                        <th>Recording</th>
                    </tr>
                </thead>
                <tbody>
                @forelse ($calls as $call)
                    @php
                        $when = $call->startedAt?->copy()->timezone('Asia/Kolkata');
                        $name = $call->lead->name ?? 'Unknown';
                        [$bg, $fg] = $toneOf($name);
                        $agent = $agentOf($call);
                        [$abg, $afg] = $toneOf($agent);
                        $dirKey = strtolower((string) $call->direction);
                        $recording = (string) $call->recordingUrl;
                        $canPlay = str_starts_with($recording, 'https://') || str_starts_with($recording, 'http://') || str_starts_with($recording, '/');

                    @endphp
                    <tr class="call-row {{ $dirKey }} {{ $open && $open->id === $call->id ? 'is-open' : '' }}">
                        <td><input class="call-check" type="checkbox" aria-label="Select {{ $name }}"></td>
                        <td>{{ $calls->firstItem() + $loop->index }}</td>
                        <td>
                            <a class="lead-person" href="{{ $openUrl($call->id) }}">
                                <i style="background:{{ $bg }};color:{{ $fg }}">{{ $initials($name) }}</i>
                                <span><strong>{{ $name }}</strong>@if ($call->lead?->city)<small>{{ $call->lead->city }}</small>@endif</span>
                            </a>
                        </td>
                        <td>{{ $pretty($call->lead->phone ?? '') }}</td>
                        <td>
                            <em class="call-dir {{ $dirKey }}">
                                @if ($dirKey === 'outbound')
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M7 17L17 7"/><path d="M9 7h8v8"/></svg>
                                @else
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M17 7L7 17"/><path d="M7 9v8h8"/></svg>
                                @endif
                                {{ $dirLabel[$call->direction] ?? $call->direction }}
                            </em>
                        </td>
                        <td><b class="lead-state {{ strtolower((string) $call->status) }}">{{ $statusLabel[$call->status] ?? $call->status }}</b></td>
                        <td>@if ($call->outcome)<b class="lead-score {{ strtolower((string) $call->outcome) }}">{{ $outcomeLabel[$call->outcome] ?? $call->outcome }}</b>@else — @endif</td>
                        <td><span class="call-dur">{{ \App\Support\Desk::duration($call->durationSec) }}</span></td>
                        <td class="lead-when">{{ $when?->format('d M Y') ?? '—' }}<small>{{ $when?->format('h:i A') }}</small></td>
                        <td>
                            <span class="call-agent">
                                <i style="background:{{ $abg }};color:{{ $afg }}">{{ $initials($agent) }}</i>
                                {{ $agent }}
                            </span>
                        </td>
                        <td>
                            <span class="call-rec">
                                @if ($canPlay)
                                <button class="call-play" type="button" data-recording="{{ $recording }}" aria-label="Play {{ $name }}">
                                    <svg viewBox="0 0 24 24"><path d="M9 7.5v9l8-4.5z" fill="currentColor"/></svg>
                                </button>
                                @else
                                    <span class="muted">—</span>
                                @endif
                                <form method="post" action="/employee/calls/{{ $call->id }}/delete" onsubmit="return confirm('Remove this call from history?')">
                                    @csrf
                                    <button class="lead-act del" type="submit" aria-label="Delete {{ $name }}">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 7h16"/><path d="M9 7V5h6v2"/><path d="M8 7l1 12h6l1-12"/></svg>
                                    </button>
                                </form>
                                @if ($canPlay)
                                    <a class="call-dl" href="{{ $recording }}" target="_blank" rel="noopener" aria-label="Download recording">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 4v12"/><path d="M7 11l5 5 5-5"/><path d="M4 20h16"/></svg>
                                    </a>
                                @endif
                            </span>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="11" class="task-empty">No calls yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <footer class="lead-pager">
            <span>Showing {{ $calls->firstItem() ?? 0 }} to {{ $calls->lastItem() ?? 0 }} of {{ $calls->total() }} calls</span>
            <div>
                @if ($calls->currentPage() > 1)<a href="{{ $calls->previousPageUrl() }}" aria-label="Previous page">‹</a>@endif
                @php $ellipsis = false; @endphp
                @for ($page = 1; $page <= $calls->lastPage(); $page++)
                    @if ($calls->lastPage() <= 8 || $page === 1 || $page === $calls->lastPage() || abs($page - $calls->currentPage()) <= 2)
                        <a href="{{ $calls->url($page) }}" class="{{ $page === $calls->currentPage() ? 'on' : '' }}">{{ $page }}</a>
                        @php $ellipsis = false; @endphp
                    @elseif (! $ellipsis)
                        <span>…</span>
                        @php $ellipsis = true; @endphp
                    @endif
                @endfor
                @if ($calls->hasMorePages())<a href="{{ $calls->nextPageUrl() }}" aria-label="Next page">›</a>@endif
            </div>
            <label>Rows per page
                <select name="per" form="call-filters" aria-label="Rows per page" onchange="this.form.submit()">
                    @foreach ([10, 20, 50] as $size)
                        <option value="{{ $size }}" @selected($filters['per'] === $size)>{{ $size }}</option>
                    @endforeach
                </select>
            </label>
        </footer>
    </div>
    @if ($open)
        @php
            $when = $open->startedAt?->copy()->timezone('Asia/Kolkata');
            $name = $open->lead->name ?? 'Unknown';
            [$bg, $fg] = $toneOf($name);
            $recording = (string) $open->recordingUrl;
            $canPlay = str_starts_with($recording, 'https://') || str_starts_with($recording, 'http://') || str_starts_with($recording, '/');

            $agent = $open->counsellor->name ?? 'Priya Mohanty';
        @endphp
        <aside class="call-detail">
            <header>
                <h2>Call details</h2>
                <a href="{{ $closeUrl }}" aria-label="Close">×</a>
            </header>
            <div class="call-who">
                <i style="background:{{ $bg }};color:{{ $fg }}">{{ $initials($name) }}</i>
                <div>
                    <strong>{{ $name }}</strong>
                    <small>{{ $pretty($open->lead->phone ?? '') }}</small>
                    @if ($open->lead?->city)<small>{{ $open->lead->city }}</small>@endif
                </div>
            </div>
            @if ($canPlay)
                <audio controls preload="none" src="{{ $recording }}"></audio>

            @else
                <p class="muted">Original recording unavailable.</p>
            @endif
            <dl>
                <div><dt>Date and time</dt><dd>{{ $when?->format('d M Y, h:i A') ?? '—' }}</dd></div>
                <div><dt>Direction</dt><dd>{{ $dirLabel[$open->direction] ?? $open->direction }}</dd></div>
                <div><dt>Status</dt><dd>{{ $statusLabel[$open->status] ?? $open->status }}</dd></div>
                <div><dt>Outcome</dt><dd>{{ $open->outcome ? ($outcomeLabel[$open->outcome] ?? $open->outcome) : '—' }}</dd></div>
                <div><dt>Duration</dt><dd>{{ \App\Support\Desk::duration($open->durationSec) }}</dd></div>
                <div><dt>Handled by</dt><dd>{{ $agent }}{{ $open->counsellor ? '' : ' (AI)' }}</dd></div>
                <div><dt>Call type</dt><dd>{{ $open->counsellor ? 'Staff call' : 'AI voice call' }}</dd></div>
            </dl>
            <h3>Notes</h3>
            <p>{{ $open->summary ?: 'No notes saved for this call.' }}</p>
            <a href="/employee/calls/{{ $open->id }}">Full transcript</a>
            @if ($open->leadId)
                <form method="post" action="/employee/follow-ups">
                    @csrf
                    <input type="hidden" name="leadId" value="{{ $open->leadId }}">
                    <label>Follow-up<textarea name="reason" rows="2" required placeholder="What should happen next?"></textarea></label>
                    @include('partials.follow-up-slot')
                    <button class="task-add" type="submit">Add Follow-up</button>
                </form>
            @endif
        </aside>
    @endif
</div>
<div class="call-hear" id="call-hear" hidden>
    <strong id="call-hear-label">Playing this call</strong>
    <button type="button" id="call-hear-stop">Stop</button>
</div>
@endsection
@section('scripts')
<script>
document.getElementById('call-all')?.addEventListener('change', (event) => {
    document.querySelectorAll('.call-check').forEach((box) => { box.checked = event.target.checked; });
});
document.getElementById('call-more')?.addEventListener('click', () => {
    const extra = document.getElementById('call-extra');
    const open = extra.classList.toggle('is-open');
    document.getElementById('call-more').setAttribute('aria-expanded', open ? 'true' : 'false');
});

const hear = document.getElementById('call-hear');
const detailAudio = document.querySelector('.call-detail audio');
let sound;
function quiet() {
    sound?.pause();
    sound = null;
    document.querySelector('.call-play.is-playing')?.classList.remove('is-playing');
    hear.hidden = true;
}
document.querySelectorAll('.call-play').forEach(button => {
    button.addEventListener('click', () => {
        const wasPlaying = button.classList.contains('is-playing');
        quiet();
        if (wasPlaying) return;
        detailAudio?.pause();
        const audio = sound = new Audio(button.dataset.recording);
        button.classList.add('is-playing');
        hear.hidden = false;
        const label = document.getElementById('call-hear-label');
        label.textContent = 'Playing original recording';
        audio.addEventListener('ended', () => { if (sound === audio) quiet(); });
        audio.play().catch(() => {
            if (sound === audio) label.textContent = 'Original recording unavailable.';
        });
    });
});
detailAudio?.addEventListener('play', quiet);
document.getElementById('call-hear-stop').addEventListener('click', quiet);
window.addEventListener('pagehide', quiet);
</script>
@endsection
