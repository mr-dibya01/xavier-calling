@extends('layouts.app')
@section('title-ico')
<span class="page-head-ico home-head-ico">@include('partials.icon', ['name' => 'grid'])</span>
@endsection
@section('content')
@php
    $s = $snap;
    $f = $filters;
    $qs = request()->query();
    $chip = function (string $key, string $value) use ($qs) {
        $next = $qs;
        if ($value === '' || (($qs[$key] ?? '') === $value)) {
            unset($next[$key]);
        } else {
            $next[$key] = $value;
        }
        return '/?'.http_build_query($next);
    };
    $steps = [
        ['n' => '01', 'tone' => 'leaf', 'icon' => 'form', 'title' => 'They arrive', 'copy' => 'An ad call, the enquiry form, a seminar QR, or a portal CSV.', 'href' => '/enquire', 'link' => 'Open the form'],
        ['n' => '02', 'tone' => 'indigo', 'icon' => 'bot', 'title' => 'AI answers', 'copy' => 'Priya Mohanty learns the course and the language. Calls run '.$s['calling'].'.', 'href' => '/employee/calls', 'link' => 'See calls'],
        ['n' => '03', 'tone' => 'coral', 'icon' => 'flame', 'title' => 'File is scored', 'copy' => 'Hot, warm, or cold. Hot students stay on the open leads list.', 'href' => '/employee/leads?score=HOT', 'link' => 'Hot leads'],
        ['n' => '04', 'tone' => 'gold', 'icon' => 'checklist', 'title' => 'Staff takes over', 'copy' => 'Daily tasks, a follow-up, or a campus visit.', 'href' => '/employee', 'link' => 'Today’s tasks'],
        ['n' => '05', 'tone' => 'teal', 'icon' => 'flag', 'title' => 'Seat or history', 'copy' => 'An admission counts toward '.$s['target'].' seats.', 'href' => '/employee/history', 'link' => 'History'],
        ['n' => '06', 'tone' => 'violet', 'icon' => 'pulse', 'title' => 'Watch it live', 'copy' => 'Calls, conversion, and overdue follow-ups on one floor.', 'href' => '/live', 'link' => 'Open live'],
    ];
@endphp
<div class="home">
    <section class="home-hero">
        <div class="home-hero-copy">
            <p class="home-kicker">Admission floor · {{ $s['city'] }} · {{ $s['year'] }}</p>
            <h2>{{ $s['hello'] }}, {{ $s['firstName'] }}</h2>
            <p>{{ $total }} files match this view. {{ $s['enrolled'] }} of {{ $s['target'] }} seats are filled for {{ $s['college'] }}.</p>
            <div class="home-hero-actions">
                <a class="home-btn gold" href="/employee/leads">Open leads</a>
                <a class="home-btn ghost" href="/live">Watch live</a>
                <span class="home-chip">Priya Mohanty live {{ $s['calling'] }}</span>
            </div>
        </div>
        <div class="home-seats">
            <a class="home-seats-total" href="/employee/leads?status=ENROLLED">
                <div>
                    <small>Seats remaining</small>
                    <b>{{ $s['seatsLeft'] }}</b>
                </div>
                <div class="home-seats-meta">
                    <span>{{ $s['enrolled'] }} / {{ $s['target'] }} filled</span>
                    <strong>{{ $s['seatPct'] }}% of intake</strong>
                </div>
            </a>
            <i class="home-bar"><em style="width: {{ min(100, $s['seatPct']) }}%"></em></i>
            <div class="home-seat-grid" aria-label="Seats by course">
                @foreach(($courseSeats ?? []) as $cs)
                    <a class="home-seat-pill" href="{{ '/employee/leads?'.http_build_query(['course' => $cs['name']]) }}" title="{{ $cs['name'] }}{{ $cs['duration'] ? ' · '.$cs['duration'] : '' }}">
                        <span class="hsp-top"><em>{{ $cs['label'] }}</em><b>{{ $cs['left'] }}</b></span>
                        <span class="hsp-sub">{{ $cs['filled'] }} / {{ $cs['seats'] }} seats{{ $cs['duration'] ? ' · '.$cs['duration'] : '' }}</span>
                        <i class="hsp-bar"><u style="width: {{ min(100, $cs['pct']) }}%"></u></i>
                    </a>
                @endforeach
            </div>
        </div>
    </section>

    <?php 
        $openFilters = collect([$f['q'], $f['status'], $f['score'], $f['source'], $f['course'], $f['city'], $f['stream'], $f['language'], $f['owner'], $f['from'], $f['to']])->filter(fn ($value) => filled($value))->count();
     ?>
    <div class="dash-filter-box">
        <button class="dash-filter-toggle" type="button" id="dash-filter-toggle" aria-expanded="{{ $openFilters ? 'true' : 'false' }}" aria-controls="dash-filter-form">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 6h16"/><path d="M7 12h10"/><path d="M10 18h4"/></svg>
            <strong>Filters</strong>
            <b>{{ $openFilters ? $openFilters.' on' : 'All files' }}</b>
            <span>{{ $openFilters ? 'Hide' : 'Show' }}</span>
        </button>
    <form class="dash-filters" id="dash-filter-form" method="get" action="/" @if($openFilters === 0) hidden @endif>
        <label>Search
            <input name="q" value="{{ $f['q'] }}" placeholder="Name, phone, city, course">
        </label>
        <label>Status
            <select name="status">
                <option value="">All statuses</option>
                @foreach(['NEW','CONTACTED','INTERESTED','FOLLOW_UP','TRANSFERRED','NOT_INTERESTED','ENROLLED','CLOSED'] as $status)
                    <option value="{{ $status }}" @selected($f['status'] === $status)>{{ str_replace('_', ' ', $status) }}</option>
                @endforeach
            </select>
        </label>
        <label>Score
            <select name="score">
                <option value="">All scores</option>
                @foreach(['HOT','WARM','COLD','UNQUALIFIED'] as $score)
                    <option value="{{ $score }}" @selected($f['score'] === $score)>{{ $score }}</option>
                @endforeach
            </select>
        </label>
        <label>Source
            <select name="source">
                <option value="">All sources</option>
                @foreach($options['sources'] as $source)
                    <option value="{{ $source }}" @selected($f['source'] === $source)>{{ $source }}</option>
                @endforeach
            </select>
        </label>
        <label>Course
            <select name="course">
                <option value="">All courses</option>
                @foreach($options['courses'] as $course)
                    <option value="{{ $course }}" @selected($f['course'] === $course)>{{ $course }}</option>
                @endforeach
            </select>
        </label>
        <label>City
            <select name="city">
                <option value="">All cities</option>
                @foreach($options['cities'] as $city)
                    <option value="{{ $city }}" @selected($f['city'] === $city)>{{ $city }}</option>
                @endforeach
            </select>
        </label>
        <label>Stream
            <select name="stream">
                <option value="">All streams</option>
                @foreach($options['streams'] as $stream)
                    <option value="{{ $stream }}" @selected($f['stream'] === $stream)>{{ $stream }}</option>
                @endforeach
            </select>
        </label>
        <label>Language
            <select name="language">
                <option value="">All languages</option>
                @foreach(['OR' => 'Odia', 'HI' => 'Hindi', 'EN' => 'English', 'AUTO' => 'Auto'] as $code => $label)
                    <option value="{{ $code }}" @selected($f['language'] === $code)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <label>Owner
            <select name="owner">
                <option value="">All owners</option>
                <option value="none" @selected($f['owner'] === 'none')>Unassigned</option>
                @foreach($options['owners'] as $owner)
                    <option value="{{ $owner->id }}" @selected($f['owner'] === $owner->id)>{{ $owner->name }}</option>
                @endforeach
            </select>
        </label>
        <label>From
            <input type="date" name="from" value="{{ $f['from'] }}">
        </label>
        <label>To
            <input type="date" name="to" value="{{ $f['to'] }}">
        </label>
        <div class="dash-filter-actions">
            <button type="submit">Apply filters</button>
            <a href="/">Clear</a>
        </div>
    </form>
    </div>

    <div class="dash-pills">
        @foreach(['' => 'All', 'NEW' => 'New', 'CONTACTED' => 'Contacted', 'INTERESTED' => 'Interested', 'FOLLOW_UP' => 'Follow-up', 'ENROLLED' => 'Enrolled', 'HOT' => 'Hot'] as $value => $label)
            @php
                $key = $value === 'HOT' ? 'score' : 'status';
                $on = $value === '' ? ($f['status'] === '' && $f['score'] === '') : ($f[$key] === $value);
                $href = $value === '' ? '/?'.http_build_query(array_diff_key($qs, ['status' => 1, 'score' => 1])) : $chip($key, $value);
            @endphp
            <a class="{{ $on ? 'on' : '' }} tone-{{ strtolower($value ?: 'all') }}" href="{{ $href }}">{{ $label }}</a>
        @endforeach
    </div>

    @php
        $leadsUrl = fn (array $extra) => '/employee/leads?'.http_build_query(array_filter(
            array_merge(['q' => $f['q'], 'course' => $f['course'], 'source' => $f['source']], $extra),
            fn ($v) => $v !== '' && $v !== null,
        ));
    @endphp
    <section class="home-snap" aria-label="Filtered desk">
        <a class="home-kpi sky" href="{{ $leadsUrl(['status' => 'NEW']) }}"><i>@include('partials.icon', ['name' => 'users'])</i><div><b>{{ $s['newLeads'] }}</b><small>New files</small></div></a>
        <a class="home-kpi rose" href="{{ $leadsUrl(['score' => 'HOT']) }}"><i>@include('partials.icon', ['name' => 'flame'])</i><div><b>{{ $s['hot'] }}</b><small>Hot leads</small></div></a>
        <a class="home-kpi amber" href="{{ $leadsUrl(['score' => 'WARM']) }}"><i>@include('partials.icon', ['name' => 'sun'])</i><div><b>{{ $s['warm'] }}</b><small>Warm leads</small></div></a>
        <a class="home-kpi mint" href="{{ $leadsUrl(['status' => 'INTERESTED']) }}"><i>@include('partials.icon', ['name' => 'check'])</i><div><b>{{ $s['interested'] }}</b><small>Interested</small></div></a>
        <a class="home-kpi violet" href="/employee/follow-ups"><i>@include('partials.icon', ['name' => 'clock'])</i><div><b>{{ $s['overdue'] }}</b><small>Overdue</small></div></a>
        <a class="home-kpi teal" href="/employee/messages"><i>@include('partials.icon', ['name' => 'chat'])</i><div><b>{{ $s['queued'] }}</b><small>WhatsApp</small></div></a>
    </section>

    @php
        $scoreTotal = max(1, array_sum(array_column($charts['scores'], 'count')));
        $cursor = 0;
        $stops = [];
        foreach ($charts['scores'] as $slice) {
            $next = $cursor + ($slice['count'] / $scoreTotal) * 100;
            $stops[] = $slice['color'].' '.$cursor.'% '.$next.'%';
            $cursor = $next;
        }
    @endphp
    <section class="dash-charts">
        <article>
            <header><h3>Leads by status</h3><span>This filter</span></header>
            @foreach($charts['status'] as $bar)
                <div class="dash-bar{{ ((int) ($bar['count'] ?? 0)) === 0 ? ' is-zero' : '' }}">
                    <span>{{ $bar['label'] }}</span>
                    <i><em style="width: {{ $bar['pct'] }}%; background: {{ $bar['color'] }}"></em></i>
                    <b>{{ $bar['count'] }}</b>
                </div>
            @endforeach
        </article>
        <article class="dash-score">
            <header><h3>Score mix</h3><span>{{ $s['callsToday'] }} calls today</span></header>
            <div class="dash-donut" style="background: conic-gradient({{ implode(', ', $stops) }})"><span><strong>{{ $total }}</strong><small>files</small></span></div>
            <ul>
                @foreach($charts['scores'] as $slice)
                    <li class="{{ ((int) ($slice['count'] ?? 0)) === 0 ? 'is-zero' : '' }}"><i style="background: {{ $slice['color'] }}"></i>{{ $slice['label'] }} <b>{{ $slice['count'] }}</b></li>
                @endforeach
            </ul>
        </article>
        <article>
            <header><h3>New files, 7 days</h3><span>Whole desk</span></header>
            <div class="dash-week">
                @foreach($charts['week'] as $day)
                    <div>
                        <i><em style="height: {{ max(6, (int) round(($day['count'] / $charts['weekMax']) * 100)) }}%"></em></i>
                        <b>{{ $day['count'] }}</b>
                        <span>{{ $day['label'] }}</span>
                    </div>
                @endforeach
            </div>
        </article>
    </section>

    <section class="dash-split">
        <article>
            <header><h3>Which source come from</h3></header>
            @forelse($charts['sources'] as $source)
                <div class="dash-bar{{ ((int) ($source['count'] ?? 0)) === 0 ? ' is-zero' : '' }}">
                    <span>{{ $source['label'] }}</span>
                    <i><em style="width: {{ $source['pct'] }}%; background: #7c3aed"></em></i>
                    <b>{{ $source['count'] }}</b>
                </div>
            @empty
                <p>No sources in this view.</p>
            @endforelse
        </article>
        <article>
            <header><h3>Next follow-ups</h3><a href="/employee/follow-ups">Open all</a></header>
            @forelse($due as $item)
                <a class="dash-due" href="/employee/leads/{{ $item->leadId }}">
                    <strong>{{ $item->lead->name ?? 'Student' }}</strong>
                    <span>{{ optional($item->dueAt)->timezone('Asia/Kolkata')->format('d M, H:i') }}</span>
                </a>
            @empty
                <p>No pending follow-ups in this view.</p>
            @endforelse
        </article>
    </section>

    <section class="dash-board">
        <header class="home-sec">
            <div>
                <p class="home-kicker ink">Matching files</p>
                <h3>{{ $total }} leads</h3>
            </div>
            <a href="/employee/leads?{{ http_build_query(array_filter($f)) }}">Open the full list</a>
        </header>
        <div class="dash-table-wrap">
            <table class="dash-table">
                <thead>
                    <tr>
                        <th>Student</th>
                        <th>Course</th>
                        <th>City</th>
                        <th>Source</th>
                        <th>Score</th>
                        <th>Status</th>
                        <th>Owner</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($rows as $lead)
                        <tr>
                            <td><a href="/employee/leads/{{ $lead->id }}"><strong>{{ $lead->name }}</strong><small>{{ $lead->phone }}</small></a></td>
                            <td>{{ $lead->courseInterest ?: '—' }}</td>
                            <td>{{ $lead->city ?: '—' }}</td>
                            <td>{{ $lead->source ?: '—' }}</td>
                            <td><span class="dash-badge score-{{ strtolower($lead->score) }}">{{ $lead->score }}</span></td>
                            <td><span class="dash-badge status-{{ strtolower($lead->status) }}">{{ str_replace('_', ' ', $lead->status) }}</span></td>
                            <td>{{ $lead->owner->name ?? 'Unassigned' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7">No leads match these filters.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    @php
        $stepDetails = [
            '01' => [
                'badge' => $total.' files in view',
                'summary' => 'Every student entry — whether from a Facebook/Google ad, website enquiry form, seminar QR code, or CSV import — lands in one unified CRM file with source tracking.',
                'pills' => ['Auto-deduplicated phone', 'Source & campaign tagged', 'Instant desk entry'],
            ],
            '02' => [
                'badge' => $s['calling'],
                'summary' => 'Priya Mohanty speaks naturally in Hindi, English, or Odia, answers course & eligibility questions, and captures student intent without robotic scripts.',
                'pills' => ['Multilingual Voice & WhatsApp AI', 'Course & language detected', 'Transcript saved'],
            ],
            '03' => [
                'badge' => 'HOT · WARM · COLD',
                'summary' => 'Based on real conversation signals, each file is scored Hot, Warm, or Cold so counsellors immediately focus on high-intent students ready to visit or enroll.',
                'pills' => ['Intent-based scoring', 'Priority queue sorting', 'Zero manual guesswork'],
            ],
            '04' => [
                'badge' => 'Counsellor desk',
                'summary' => 'Your admission team takes over seamlessly with scheduled callbacks, campus visit bookings, reminders, and full call + WhatsApp history in one place.',
                'pills' => ['1-click Call with AI or Phone', 'Campus visit scheduling', 'Follow-up reminders'],
            ],
            '05' => [
                'badge' => $s['enrolled'].' / '.$s['target'].' seats',
                'summary' => 'Confirmed admissions update the live seat counter toward the '.$s['target'].'-seat intake, while closed files move cleanly into searchable history.',
                'pills' => [$s['seatsLeft'].' seats remaining', $s['seatPct'].'% intake filled', 'Full audit trail'],
            ],
            '06' => [
                'badge' => 'Real-time floor',
                'summary' => 'Track live AI and staff calls with real-time audio visualization, conversion velocity, counsellor performance, and overdue follow-ups on a single floor.',
                'pills' => ['Live call orb & status', 'Conversion analytics', 'Zero missed follow-ups'],
            ],
        ];
    @endphp

    <section class="home-journey path-studio" id="path-studio" aria-label="How a student reaches a seat">
        <header class="path-head">
            <div>
                <p class="home-kicker ink">The path</p>
                <h3>How a student reaches a seat</h3>
                <p class="path-sub">Click any stage below or run the interactive walkthrough to explore the live admission pipeline.</p>
            </div>
            <div class="path-controls">
                <span class="path-counter" id="path-counter">Stage 01 / 06</span>
                <button class="path-tour-btn" type="button" id="path-tour-btn" aria-pressed="false">
                    <span class="path-tour-dot" aria-hidden="true"></span>
                    <span>Auto-tour</span>
                </button>
            </div>
        </header>

        <div class="path-rail" role="tablist" aria-label="Admission stages">
            <div class="path-rail-track" aria-hidden="true"><span class="path-rail-fill" id="path-rail-fill"></span></div>
            @foreach($steps as $idx => $step)
                <button
                    type="button"
                    class="path-node {{ $step['tone'] }} {{ $idx === 0 ? 'is-active' : '' }}"
                    role="tab"
                    aria-selected="{{ $idx === 0 ? 'true' : 'false' }}"
                    data-step-index="{{ $idx }}"
                    data-step-n="{{ $step['n'] }}"
                >
                    <i>{{ $step['n'] }}</i>
                    <span>{{ $step['title'] }}</span>
                </button>
            @endforeach
        </div>

        <ol class="path-grid">
            @foreach($steps as $idx => $step)
                <?php  $detail = $stepDetails[$step['n']];  ?>
                <li
                    class="path-card {{ $step['tone'] }} {{ $idx === 0 ? 'is-active' : '' }}"
                    data-step-index="{{ $idx }}"
                    tabindex="0"
                    role="button"
                    aria-pressed="{{ $idx === 0 ? 'true' : 'false' }}"
                >
                    <div class="path-card-top">
                        <span class="path-ico">@include('partials.icon', ['name' => $step['icon']])</span>
                        <span class="path-badge">{{ $detail['badge'] }}</span>
                        <span class="path-num" aria-hidden="true">{{ $step['n'] }}</span>
                    </div>
                    <h2>{{ $step['title'] }}</h2>
                    <p>{{ $step['copy'] }}</p>
                    <div class="path-card-foot">
                        <a class="path-link" href="{{ $step['href'] }}" onclick="event.stopPropagation()">
                            <span>{{ $step['link'] }}</span>
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
                        </a>
                        <span class="path-inspect-hint">Inspect</span>
                    </div>
                </li>
            @endforeach
        </ol>

        <div class="path-spotlight leaf" id="path-spotlight" role="tabpanel" aria-live="polite">
            <div class="path-spot-main">
                <div class="path-spot-meta">
                    <span class="path-spot-step" id="path-spot-step">Stage 01</span>
                    <span class="path-spot-badge" id="path-spot-badge">{{ $stepDetails['01']['badge'] }}</span>
                </div>
                <h4 id="path-spot-title">{{ $steps[0]['title'] }}</h4>
                <p id="path-spot-summary">{{ $stepDetails['01']['summary'] }}</p>
                <div class="path-spot-pills" id="path-spot-pills">
                    @foreach($stepDetails['01']['pills'] as $pill)
                        <span>{{ $pill }}</span>
                    @endforeach
                </div>
            </div>
            <div class="path-spot-actions">
                <a class="path-spot-cta" id="path-spot-cta" href="{{ $steps[0]['href'] }}">
                    <span id="path-spot-cta-label">{{ $steps[0]['link'] }}</span>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
                </a>
                <div class="path-spot-nav">
                    <button type="button" id="path-prev" aria-label="Previous stage">← Prev</button>
                    <button type="button" id="path-next" aria-label="Next stage">Next →</button>
                </div>
            </div>
        </div>
    </section>
</div>
@endsection
@section('scripts')
<script>
const filterToggle = document.getElementById('dash-filter-toggle');
const filterForm = document.getElementById('dash-filter-form');
filterToggle?.addEventListener('click', () => {
    const open = filterForm.hidden;
    filterForm.hidden = !open;
    filterToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    filterToggle.querySelector('span').textContent = open ? 'Hide' : 'Show';
});

(() => {
    const studio = document.getElementById('path-studio');
    if (!studio) return;

    const stepsData = @json(collect($steps)->map(fn ($step) => array_merge($step, $stepDetails[$step['n']]))->values());
    const cards = Array.from(studio.querySelectorAll('.path-card'));
    const nodes = Array.from(studio.querySelectorAll('.path-node'));
    const fill = document.getElementById('path-rail-fill');
    const counter = document.getElementById('path-counter');
    const spotlight = document.getElementById('path-spotlight');
    const spotStep = document.getElementById('path-spot-step');
    const spotBadge = document.getElementById('path-spot-badge');
    const spotTitle = document.getElementById('path-spot-title');
    const spotSummary = document.getElementById('path-spot-summary');
    const spotPills = document.getElementById('path-spot-pills');
    const spotCta = document.getElementById('path-spot-cta');
    const spotCtaLabel = document.getElementById('path-spot-cta-label');
    const tourBtn = document.getElementById('path-tour-btn');
    const prevBtn = document.getElementById('path-prev');
    const nextBtn = document.getElementById('path-next');

    let activeIndex = 0;
    let tourTimer = 0;

    function renderStage(index) {
        activeIndex = (index + stepsData.length) % stepsData.length;
        const item = stepsData[activeIndex];

        cards.forEach((card, i) => {
            const on = i === activeIndex;
            card.classList.toggle('is-active', on);
            card.setAttribute('aria-pressed', on ? 'true' : 'false');
        });
        nodes.forEach((node, i) => {
            const on = i === activeIndex;
            node.classList.toggle('is-active', on);
            node.classList.toggle('is-passed', i < activeIndex);
            node.setAttribute('aria-selected', on ? 'true' : 'false');
        });

        if (fill) {
            fill.style.width = ((activeIndex / Math.max(1, stepsData.length - 1)) * 100) + '%';
        }
        if (counter) {
            counter.textContent = 'Stage ' + item.n + ' / 0' + stepsData.length;
        }
        if (spotlight) {
            spotlight.className = 'path-spotlight ' + item.tone;
        }
        if (spotStep) spotStep.textContent = 'Stage ' + item.n;
        if (spotBadge) spotBadge.textContent = item.badge;
        if (spotTitle) spotTitle.textContent = item.title;
        if (spotSummary) spotSummary.textContent = item.summary;
        if (spotCta) spotCta.href = item.href;
        if (spotCtaLabel) spotCtaLabel.textContent = item.link;
        if (spotPills) {
            spotPills.innerHTML = '';
            (item.pills || []).forEach((text) => {
                const span = document.createElement('span');
                span.textContent = text;
                spotPills.appendChild(span);
            });
        }
    }

    function stopTour() {
        if (tourTimer) {
            clearInterval(tourTimer);
            tourTimer = 0;
        }
        if (tourBtn) {
            tourBtn.classList.remove('is-playing');
            tourBtn.setAttribute('aria-pressed', 'false');
            tourBtn.querySelector('span:last-child').textContent = 'Auto-tour';
        }
    }

    function toggleTour() {
        if (tourTimer) {
            stopTour();
            return;
        }
        if (tourBtn) {
            tourBtn.classList.add('is-playing');
            tourBtn.setAttribute('aria-pressed', 'true');
            tourBtn.querySelector('span:last-child').textContent = 'Playing';
        }
        tourTimer = setInterval(() => renderStage(activeIndex + 1), 3200);
    }

    cards.forEach((card) => {
        const idx = Number(card.dataset.stepIndex || 0);
        card.addEventListener('click', () => { stopTour(); renderStage(idx); });
        card.addEventListener('keydown', (ev) => {
            if (ev.key === 'Enter' || ev.key === ' ') {
                ev.preventDefault();
                stopTour();
                renderStage(idx);
            }
        });
        card.addEventListener('mousemove', (ev) => {
            const rect = card.getBoundingClientRect();
            card.style.setProperty('--mx', ((ev.clientX - rect.left) / rect.width * 100).toFixed(1) + '%');
            card.style.setProperty('--my', ((ev.clientY - rect.top) / rect.height * 100).toFixed(1) + '%');
        });
    });

    nodes.forEach((node) => {
        const idx = Number(node.dataset.stepIndex || 0);
        node.addEventListener('click', () => { stopTour(); renderStage(idx); });
    });

    prevBtn?.addEventListener('click', () => { stopTour(); renderStage(activeIndex - 1); });
    nextBtn?.addEventListener('click', () => { stopTour(); renderStage(activeIndex + 1); });
    tourBtn?.addEventListener('click', toggleTour);

    studio.addEventListener('keydown', (ev) => {
        if (ev.key === 'ArrowRight') { stopTour(); renderStage(activeIndex + 1); }
        if (ev.key === 'ArrowLeft') { stopTour(); renderStage(activeIndex - 1); }
    });
    window.addEventListener('pagehide', stopTour);

    renderStage(0);
})();
</script>
@endsection

