@extends('layouts.app')
@php
    $statusLabel = ['QUEUED' => 'Queued', 'SENT' => 'Sent', 'FAILED' => 'Failed', 'SKIPPED' => 'Skipped'];
    $templateLabel = [
        'nurture-1' => 'Day 1 note',
        'nurture-2' => 'Alumni note',
        'nurture-3' => 'Day 3 call note',
        'nurture-5' => 'Scholarship note',
        'nurture-7' => 'Parent note',
        'nurture-10' => 'Day 10 reminder',
        'nurture-15' => 'Day 15 reminder',
        'nurture-20' => 'Day 20 reminder',
        'nurture-30' => 'Last reminder',
        'hot-alert' => 'Hot lead alert',
        'fees-scholarship' => 'Fees note',
        'missed' => 'Missed call',
        'post-call' => 'After the call',
        'morning' => 'Morning report',
        'visit-day' => 'Visit tomorrow',
        'visit-hour' => 'Visit soon',
        'welcome' => 'Welcome note',
        'admitted' => 'Admitted note',
        'documents' => 'Documents note',
    ];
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

        return '/employee/messages'.($built !== '' ? '?'.$built : '');
    };

    $filtered = $filters['q'] !== '' || $filters['status'] !== '';
    $localTime = fn ($item) => ($item->sendAt ?: $item->createdAt)?->copy()->timezone('Asia/Kolkata');
@endphp
@push('page-styles')
    <link rel="stylesheet" href="/inbox.css?v=2">
@endpush
@section('title-ico')
    <span class="page-head-ico wa-head-ico">@include('partials.icon', ['name' => 'chat'])</span>
@endsection
@section('content')
<div class="inbox">
    <nav class="ib-tabs" aria-label="Filter messages by status">
        @foreach ($cards as $card)
            <a href="{{ $chip($card['status']) }}" data-state="{{ $card['status'] }}" @if($filters['status'] === $card['status']) aria-current="page" @endif>
                <i>@include('partials.icon', ['name' => $card['icon']])</i>
                {{ $card['status'] ? $card['label'] : 'All messages' }}
                <b>{{ number_format($card['value']) }}</b>
            </a>
        @endforeach
    </nav>
    <div class="ib-workspace">
        <section class="ib-directory">
            <header>
                <h2>Conversations <span>{{ $threads->total() }}</span></h2>
                @if($filtered)<a href="/employee/messages">Clear filters</a>@endif
            </header>
            <form id="message-filters" method="get" action="/employee/messages">
                <input type="search" name="q" value="{{ $filters['q'] }}" aria-label="Student, phone or template" placeholder="Student, phone or template">
                <button aria-label="Search" title="Search"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="10" cy="10" r="7"/><path d="m15 15 6 6"/></svg></button>
                @if ($filters['status'])<input type="hidden" name="status" value="{{ $filters['status'] }}">@endif
            </form>
            <div class="ib-list">
                @forelse($threads as $thread)
                    @php $latest = $thread['latest']; @endphp
                    <button type="button" class="ib-contact" aria-controls="thread-{{ $loop->index }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}">
                        <span class="ib-avatar">{{ $thread['name'] === 'Name pending' ? '?' : $initials($thread['name']) }}</span>
                        <span class="ib-info">
                            <span class="ib-line"><strong>{{ $thread['name'] }}</strong><time>{{ $localTime($latest)?->format('j M Y') }}</time></span>
                            <small>{{ $thread['role'] ?? 'Contact' }} · {{ $pretty($thread['phone']) }}</small>
                            <span class="ib-preview">{{ trim($latest->body ?? '') ?: 'No message text' }}</span>
                            <span class="ib-line"><span class="ib-tag" data-state="{{ $latest->status }}">{{ $statusLabel[$latest->status] ?? $latest->status }}</span>
                            <small>{{ $thread['count'] }} {{ Str::plural('message', $thread['count']) }}</small></span>
                        </span>
                    </button>
                @empty
                    <p class="ib-none">{{ $filtered ? 'No matches found.' : 'No conversations yet.' }}</p>
                @endforelse
            </div>
            <footer>
                <label>Rows <select name="per" form="message-filters" onchange="this.form.submit()">
                    @foreach([10,20,50] as $size)<option @selected($filters['per'] === $size)>{{ $size }}</option>@endforeach
                </select></label>
                <span>{{ $threads->firstItem() ?? 0 }}–{{ $threads->lastItem() ?? 0 }} of {{ $threads->total() }}</span>
                @if($threads->previousPageUrl())<a aria-label="Previous page" href="{{ $threads->previousPageUrl() }}">‹</a>@endif
                @if($threads->nextPageUrl())<a aria-label="Next page" href="{{ $threads->nextPageUrl() }}">›</a>@endif
            </footer>
        </section>
        @forelse($threads as $thread)
            @php
                $digits = preg_replace('/\D+/', '', $thread['phone'] ?? '');
                $day = null;
                $todayKey = now('Asia/Kolkata')->format('Y-m-d');
                $yestKey = now('Asia/Kolkata')->subDay()->format('Y-m-d');
            @endphp
            <section class="ib-chat" id="thread-{{ $loop->index }}" @if(!$loop->first) hidden @endif>
                <header>
                    <button type="button" class="ib-back" aria-label="Back to conversations">←</button>
                    <span class="ib-avatar">{{ $thread['name'] === 'Name pending' ? '?' : $initials($thread['name']) }}</span>
                    <div class="ib-title"><h2>{{ $thread['name'] }}</h2><small>{{ $thread['role'] ?? 'Contact' }} · {{ $pretty($thread['phone']) }}</small></div>
                    <div class="ib-actions">
                        @if($thread['leadId'])<a href="/employee/leads/{{ $thread['leadId'] }}">@include('partials.icon', ['name'=>'user']) Student file</a>@endif
                        @if($digits)<a class="ib-open" href="https://wa.me/{{ $digits }}" target="_blank" rel="noopener noreferrer">Open WhatsApp <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M5 19 19 5M6 5h13v13"/></svg></a>@endif
                    </div>
                </header>
                <div class="ib-log" tabindex="0" aria-label="Message history">
                    @foreach($thread['history'] as $item)
                        @php
                            $when = $item['at'] ? $item['at']->copy()->timezone('Asia/Kolkata') : null;
                            $dateKey = $when?->format('Y-m-d');
                            $dayLabel = $dateKey === $todayKey ? 'Today' : ($dateKey === $yestKey ? 'Yesterday' : $when?->format('d M Y'));
                            $isIn = ($item['dir'] ?? 'out') === 'in';
                            $itemStatus = (string) ($item['status'] ?? 'SENT');
                        @endphp
                        @if($dayLabel && $day !== $dateKey)
                            @php $day = $dateKey; @endphp
                            <div class="ib-day">{{ $dayLabel }}</div>
                        @endif
                        <article class="ib-msg {{ $isIn ? 'in' : 'out' }}" data-state="{{ $itemStatus }}">
                            @if($isIn)
                                <strong class="ib-sender">{{ $thread['name'] }}</strong>
                            @elseif(($item['template'] ?? '') !== '' && ($item['template'] ?? '') !== 'whatsapp-reply')
                                <div class="ib-line">
                                    <strong>{{ $templateLabel[$item['template']] ?? Str::headline($item['template']) }}</strong>
                                    @if($itemStatus !== 'SENT')
                                        <span class="ib-tag" data-state="{{ $itemStatus }}">{{ $statusLabel[$itemStatus] ?? $itemStatus }}</span>
                                    @endif
                                </div>
                            @elseif($itemStatus !== 'SENT')
                                <div class="ib-line">
                                    <span class="ib-tag" data-state="{{ $itemStatus }}">{{ $statusLabel[$itemStatus] ?? $itemStatus }}</span>
                                </div>
                            @endif
                            <p>{{ trim((string) ($item['body'] ?? '')) ?: 'No message text' }}</p>
                            @if(! empty($item['lastError']))<small class="ib-error">{{ $item['lastError'] }}</small>@endif
                            <div class="ib-meta">
                                <time>{{ $itemStatus === 'QUEUED' && ! empty($item['sendAt']) ? 'Scheduled · ' : '' }}{{ $when?->format('g:i a') ?? '—' }}</time>
                                @if(! $isIn)
                                    @if($itemStatus === 'SENT')
                                        <span class="ib-ticks sent" aria-label="Sent">✓✓</span>
                                    @elseif($itemStatus === 'QUEUED')
                                        <span class="ib-ticks queued" aria-label="Queued">◷</span>
                                    @elseif($itemStatus === 'FAILED')
                                        <span class="ib-ticks failed" aria-label="Failed">!</span>
                                    @endif
                                @endif
                            </div>
                        </article>
                    @endforeach
                </div>
            </section>
        @empty
            <div class="ib-empty">
                @include('partials.icon', ['name'=>'chat'])
                <h2>{{ $filtered ? 'No matching messages' : 'Your inbox is empty' }}</h2>
                @if($filtered)<a href="/employee/messages">View all messages</a>@else<p>Messages will appear here after a call or follow-up.</p>@endif
            </div>
        @endforelse
    </div>
</div>
@endsection
@section('scripts')
<script>
(() => {
    const inbox = document.querySelector('.inbox');
    const contacts = inbox.querySelectorAll('.ib-contact');
    const mobile = matchMedia('(max-width: 760px)');
    function showLatest(chat) {
        const log = chat?.querySelector('.ib-log');
        if (log && log.clientHeight && !log.dataset.ready) {
            log.scrollTop = log.scrollHeight;
            log.dataset.ready = '1';
        }
    }
    function selected() { return inbox.querySelector('.ib-chat:not([hidden])'); }
    contacts.forEach(button => button.addEventListener('click', () => {
        contacts.forEach(other => other.setAttribute('aria-pressed', String(other === button)));
        selected().hidden = true;
        const chat = document.getElementById(button.getAttribute('aria-controls'));
        chat.hidden = false;
        inbox.classList.add('reading');
        showLatest(chat);
        if (mobile.matches) chat.querySelector('.ib-back').focus();
    }));
    inbox.querySelectorAll('.ib-back').forEach(button => button.addEventListener('click', () => {
        inbox.classList.remove('reading');
        inbox.querySelector('[aria-pressed="true"]').focus();
    }));
    mobile.addEventListener('change', () => showLatest(selected()));
    showLatest(selected());
})();
</script>
@endsection

