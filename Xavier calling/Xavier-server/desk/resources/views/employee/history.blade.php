@extends('layouts.app')
@php
    $statusLabel = ['NOT_INTERESTED' => 'Not interested', 'CLOSED' => 'Closed'];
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
    $chip = function (string $status) {
        $query = request()->except(['page', 'status']);
        if ($status !== '') {
            $query['status'] = $status;
        }
        $built = http_build_query($query);

        return '/employee/history'.($built !== '' ? '?'.$built : '');
    };
    $tones = ['#dbeafe|#1d4ed8', '#ffedd5|#c2410c', '#dcfce7|#15803d', '#ede9fe|#6d28d9', '#e0f2fe|#0369a1', '#fce7f3|#be185d'];
@endphp
@section('title-ico')
    <span class="page-head-ico hist-head-ico">@include('partials.icon', ['name' => 'archive'])</span>
@endsection
@section('top')
    <a class="hist-export" href="/employee/history/export?{{ http_build_query(request()->except('page')) }}">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 4v12"/><path d="M7 11l5 5 5-5"/><path d="M4 20h16"/></svg>
        Export
    </a>
@endsection
@section('content')
<div class="hist-board file-desk">
    <section class="file-counts">
        @foreach ($cards as $card)
            <a href="{{ $chip($card['status']) }}" class="file-count {{ $card['tone'] }} {{ $filters['status'] === $card['status'] ? 'on' : '' }}">
                <span>@include('partials.icon', ['name' => $card['icon']])</span>
                <div>
                    <b>{{ $card['value'] }}</b>
                    <small>{{ $card['label'] === 'Closed files' ? 'All files' : $card['label'] }}</small>
                    <em>{{ $card['hint'] }}</em>
                </div>
            </a>
        @endforeach
    </section>

    <form id="history-filters" class="file-bar" method="get" action="/employee/history">
        <div class="file-picks">
            @foreach ($cards as $card)
                <a href="{{ $chip($card['status']) }}" class="{{ $filters['status'] === $card['status'] ? 'on' : '' }}">
                    {{ $card['label'] === 'Closed files' ? 'All' : $card['label'] }}
                    <b>{{ $card['value'] }}</b>
                </a>
            @endforeach
        </div>
        <label class="rem-search">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3-3"/></svg>
            <input name="q" value="{{ $filters['q'] }}" placeholder="Search name, phone or city">
        </label>
        <button class="file-go" type="submit">Search</button>
        <a class="vis-reset" href="/employee/history">Reset</a>
        @if ($filters['status'] !== '')<input type="hidden" name="status" value="{{ $filters['status'] }}">@endif
    </form>

    <div class="file-sheet">
        @if ($leads->count())
            <div class="file-head" aria-hidden="true">
                <span>Filed</span>
                <span>Student</span>
                <span>Status</span>
                <span>Course</span>
                <span>Calls</span>
                <span>Counsellor</span>
                <span></span>
            </div>
        @endif
        <div class="file-list">
        @forelse ($leads as $lead)
            @php
                $status = strtolower((string) $lead->status);
                $tone = $tones[abs(crc32((string) $lead->name)) % count($tones)];
                [$bg, $fg] = explode('|', $tone);
                $ownerName = $lead->owner->name ?? 'Unassigned';
                $filed = $lead->updatedAt?->copy()->timezone('Asia/Kolkata');
                $source = trim((string) ($lead->source ?? ''));
                $source = $source === '' || $source === 'manual' ? 'Desk' : ucfirst($source);
                $calls = (int) ($lead->calls_count ?? 0);
            @endphp
            <article class="file-row {{ $status }}">
                <div class="rem-date {{ $status }}">
                    <b>{{ $filed?->format('d') ?? '—' }}</b>
                    <span>{{ $filed?->format('M') ?? '' }}</span>
                    <small>{{ $filed?->format('h:i A') ?? '' }}</small>
                </div>
                <a class="file-who" href="/employee/leads/{{ $lead->id }}">
                    <i style="background:{{ $bg }};color:{{ $fg }}">{{ $initials($lead->name) }}</i>
                    <div>
                        <strong>{{ $lead->name }}</strong>
                        <small>{{ $pretty($lead->phone) }}@if ($lead->city) · {{ $lead->city }}@endif</small>
                    </div>
                </a>
                <div class="file-marks">
                    <em class="rem-flag {{ $status }}">{{ $statusLabel[$lead->status] ?? $lead->status }}</em>
                    <span class="hist-score {{ strtolower((string) $lead->score) }}">{{ ucfirst(strtolower((string) $lead->score)) }}</span>
                </div>
                <p class="file-course">{{ $lead->courseInterest ?: 'Course not saved' }}@if ($lead->stream) · {{ $lead->stream }}@endif<small>{{ $source }}@if ($lead->parentDecision) · Parent {{ $lead->parentDecision }}@endif</small></p>
                <b class="file-calls">{{ $calls }}</b>
                <div class="rem-owner">
                    <i>{{ $initials($ownerName) }}</i>
                    <div>
                        <strong>{{ strtok($ownerName, ' ') }}</strong>
                        <small>Counsellor</small>
                    </div>
                </div>
                <a class="file-open" href="/employee/leads/{{ $lead->id }}">Open file</a>
            </article>
        @empty
            <div class="rem-empty">
                <span>@include('partials.icon', ['name' => 'archive'])</span>
                <strong>No closed files here</strong>
                <p>Not interested and closed students will appear in this list.</p>
            </div>
        @endforelse
        </div>
    </div>

    <footer class="lead-pager">
        <span>Showing {{ $leads->firstItem() ?? 0 }}–{{ $leads->lastItem() ?? 0 }} of {{ $leads->total() }} files</span>
        <div>
            @if ($leads->currentPage() > 1)<a href="{{ $leads->previousPageUrl() }}" aria-label="Previous page">‹</a>@endif
            @php $ellipsis = false; @endphp
            @for ($page = 1; $page <= $leads->lastPage(); $page++)
                @if ($page === 1 || $page === $leads->lastPage() || abs($page - $leads->currentPage()) <= 1)
                    <a href="{{ $leads->url($page) }}" class="{{ $page === $leads->currentPage() ? 'on' : '' }}">{{ $page }}</a>
                    @php $ellipsis = false; @endphp
                @elseif (! $ellipsis)
                    <span>…</span>
                    @php $ellipsis = true; @endphp
                @endif
            @endfor
            @if ($leads->hasMorePages())<a href="{{ $leads->nextPageUrl() }}" aria-label="Next page">›</a>@endif
        </div>
        <label>Rows per page
            <select name="per" form="history-filters" aria-label="Rows per page" onchange="this.form.submit()">
                @foreach ([10, 20, 50] as $size)
                    <option value="{{ $size }}" @selected($filters['per'] === $size)>{{ $size }}</option>
                @endforeach
            </select>
        </label>
    </footer>
</div>
@endsection
