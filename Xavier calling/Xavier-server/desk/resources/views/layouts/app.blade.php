@guest
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? 'Xavier desk' }}</title>
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="stylesheet" href="https://api.fontshare.com/v2/css?f[]=satoshi@400,500,700,900&display=swap">
    <link rel="icon" href="/images/xchm-logo.png?v=3" type="image/png">
    <link rel="stylesheet" href="/desk.css">
</head>
<body>
    @yield('content')
</body>
</html>
@else
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @php
        $path = '/'.ltrim(request()->path(), '/');
        $heads = [
            '/' => ['Home', 'How a student moves from enquiry to admission'],
            '/live' => ['Live Floor', 'Real-time calling, admissions and follow-up monitoring'],
            '/employee' => ["Today's work", 'Calls, follow-ups and visits for today'],
            '/employee/leads' => ['Leads', 'Manage all student enquiries and follow-ups'],
            '/employee/follow-ups' => ['Follow-ups', 'Calls, messages and visits that still need action'],
            '/employee/reminders' => ['Reminders', 'What is due next'],
            '/employee/calls' => ['Call History', 'All AI and staff calls with details and outcomes'],
            '/employee/visits' => ['Campus Visits', 'Scheduled visits to the college'],
            '/employee/history' => ['Closed files', 'Not interested and closed files'],
            '/employee/messages' => ['WhatsApp', 'Message history and delivery status'],
            '/employee/morning' => ['Morning Report', 'Overnight calls ready for the team'],
            '/admin' => ['Admin', 'Team, campaigns, settings and admission data'],
            '/admin/employees' => ['Team', 'Counsellors and desk logins'],
            '/admin/allocation' => ['Assign leads', 'Give open files to a counsellor'],
            '/admin/permissions' => ['Access', 'Who can open each screen, campaign and setting'],
            '/admin/campaigns' => ['Campaigns', 'Start or pause automatic calling'],
            '/admin/settings' => ['College settings', 'College profile, calling hours and admission target'],
            '/admin/import' => ['CSV import', 'Bring in leads from a CSV'],
            '/admin/knowledge' => ['Knowledge', 'Courses and the answers Priya can say on a call'],
            '/admin/lab' => ['Voice lab', 'Practice the agent in the browser'],
        ];
        if (!isset($heads[$path]) && str_starts_with($path, '/employee/leads/')) {
            $heads[$path] = ['Lead file', 'One student, from the call to the next step'];
        }
        if (!isset($heads[$path]) && str_starts_with($path, '/employee/calls/')) {
            $heads[$path] = ['Call', 'What was said and what happens next'];
        }
        [$pageTitle, $pageSub] = $heads[$path] ?? [$title ?? 'Xavier', 'Xavier Hotel Management'];
    @endphp
    <title>{{ $pageTitle }} · Xavier</title>
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="stylesheet" href="https://api.fontshare.com/v2/css?f[]=satoshi@400,500,700,900&display=swap">
    <link rel="icon" href="/images/xchm-logo.png?v=3" type="image/png">
    <link rel="stylesheet" href="/live.css?v=123">
    @stack('page-styles')
    @if ($path === '/')
        <link rel="stylesheet" href="/home-header.css?v=3">
    @endif
</head>
<body class="xavier-live{{ in_array($path, ['/admin', '/admin/employees', '/admin/allocation', '/admin/campaigns', '/admin/import'], true) ? ' col-desk' : '' }}">
@php
    $initials = collect(explode(' ', (string) auth()->user()->name))->map(fn ($w) => mb_substr($w, 0, 1))->take(2)->implode('');
    $staff = auth()->user();
    $leadIds = $staff->scopeLeads()->pluck('id');
    $navBadges = [
        '/employee/leads' => $staff->scopeLeads()->where('status', 'NEW')->count(),
        '/employee/follow-ups' => \App\Models\FollowUp::query()->whereIn('leadId', $leadIds)->overdue()->count(),
        '/employee/reminders' => \App\Models\FollowUp::query()->whereIn('leadId', $leadIds)->whereIn('status', \App\Models\FollowUp::ACTIVE_STATUSES)->whereBetween('dueAt', [\Illuminate\Support\Carbon::now('Asia/Kolkata')->startOfDay()->utc(), \Illuminate\Support\Carbon::now('Asia/Kolkata')->endOfDay()->utc()])->count(),
        '/employee/messages' => \App\Models\WhatsAppMessage::query()->whereIn('leadId', $leadIds)->where('status', 'QUEUED')->count(),
    ];
    $navSections = [
        ['Desk', [
            ['/', 'grid', 'Home'],
            ['/live', 'pulse', 'Live floor'],
            ['/employee', 'checklist', "Today's work"],
        ]],
        ['Students', [
            ['/employee/leads', 'users', 'Leads'],
            ['/employee/follow-ups', 'clock', 'Follow-ups'],
            ['/employee/reminders', 'bell', 'Reminders'],
            ['/employee/visits', 'pin', 'Campus visits'],
            ['/employee/calls', 'phone', 'Calls'],
            ['/employee/history', 'archive', 'Closed files'],
            ['/employee/messages', 'chat', 'WhatsApp'],
        ]],
        ['Reports', [
            ['/employee/morning', 'sun', 'Morning briefing'],
        ]],
        ['College', [
            ['/admin', 'shield', 'Admin desk'],
            ['/admin/employees', 'people', 'Team'],
            ['/admin/allocation', 'split', 'Assign leads'],
            ['/admin/campaigns', 'megaphone', 'Campaigns'],
            ['/admin/import', 'upload', 'CSV import'],
        ]],
        ['Setup', [
            ['/admin/settings', 'sliders', 'College settings'],
            ['/admin/knowledge', 'form', 'Knowledge'],
            ['/admin/lab', 'bot', 'Voice lab'],
            ['/admin/permissions', 'key', 'Access'],
        ]],
    ];
    $navSections = array_values(array_filter(array_map(function ($section) use ($staff) {
        [$group, $items] = $section;
        $items = array_values(array_filter($items, function ($item) use ($staff) {
            $need = \App\Support\Access::NAV[$item[0]] ?? null;

            return ! $need || $staff->canAccess($need);
        }));

        return $items ? [$group, $items] : null;
    }, $navSections)));
    $navOn = function (string $href) use ($path): bool {
        if (in_array($href, ['/', '/employee', '/live', '/admin'], true)) {
            return $path === $href;
        }
        return $path === $href || str_starts_with($path, $href.'/');
    };
@endphp
<div class="xdash" id="shell">
    <aside class="x-rail">
        <div class="x-brand-row">
            <a class="x-brand" href="/live">
                <span class="x-crest"><img src="/images/xchm-logo.png?v=3" alt="Xavier College of Hotel Management"></span>
            </a>
            <button class="x-rail-toggle" type="button" id="rail-toggle" title="Collapse sidebar" aria-label="Collapse sidebar">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M15 6l-6 6 6 6"/></svg>
            </button>
            <button class="x-rail-close" type="button" title="Close sidebar" aria-label="Close sidebar">
                <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M18 6L6 18M6 6l12 12"/></svg>
            </button>
        </div>
        <nav class="x-nav" id="rail-nav">
            @if(auth()->user()?->role === 'COUNSELLOR' && auth()->user()->counsellorId && auth()->user()->approved && auth()->user()->canAccess('desk.leads') && !session('staff_view'))
                <section class="x-nav-group"><a href="/counsellor" title="Xavier Connect">@include('partials.icon', ['name'=>'phone-out'])<span>Xavier Connect</span></a></section>
            @endif
            @foreach ($navSections as [$group, $items])
                <section class="x-nav-group">
                    <p class="x-nav-kicker">{{ $group }}</p>
                    @foreach ($items as [$href, $icon, $label])
                        @php $count = (int) ($navBadges[$href] ?? 0); @endphp
                        <a href="{{ $href }}" class="{{ $navOn($href) ? 'active' : '' }}" title="{{ $label }}">
                            @include('partials.icon', ['name' => $icon])
                            <span>{{ $label }}</span>
                            @if ($count > 0)
                                <em>{{ $count > 99 ? '99+' : $count }}</em>
                            @endif
                        </a>
                    @endforeach
                </section>
            @endforeach
        </nav>
        <div class="x-dock">
            <div class="x-who">
                <div class="x-user">
                    <div class="x-avatar">{{ $initials }}</div>
                    <div>
                        <strong>{{ $staff->name }}</strong>
                        <small><span class="x-dot"></span>{{ $staff->isAdmin() ? 'Admin desk' : 'Counsellor' }}</small>
                    </div>
                </div>
                <form method="post" action="/logout">@csrf<button class="signout" type="submit">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="M16 17l5-5-5-5"/><path d="M21 12H9"/></svg>
                    <span>Sign out</span>
                </button></form>
            </div>
        </div>
    </aside>
    <div class="x-rail-backdrop" aria-hidden="true"></div>
    <div class="x-stage">
        <header class="x-top">
            <button class="x-menu" type="button" onclick="document.getElementById('shell').classList.toggle('open')" aria-label="Menu">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
            </button>
            <div class="x-title">
                @yield('title-ico')
                <div>
                    <h1>{{ $pageTitle }}</h1>
                    <p>{{ $path === '/' ? now('Asia/Kolkata')->format('D, j M Y') : $pageSub }}</p>
                </div>
            </div>
            <div class="x-top-right">
                @yield('top')
                @if ($path !== '/live')
                @if ($path !== '/')
                <div class="x-date">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M8 3v4M16 3v4M3 10h18"/></svg>
                    {{ now('Asia/Kolkata')->format('D, j M Y') }}
                </div>
                @endif
                <a class="x-chip x-live" href="/live"><i></i> Live floor</a>
                @endif
                @include('partials.desk-tools')
            </div>
        </header>
        @include('partials.staff-view')
        @if ($path !== '/admin/settings')
            @include('partials.voice-composer')
        @endif
        <main class="x-main">
            @yield('content')
        </main>
    </div>
</div>
<script>
(function () {
    const shell = document.getElementById('shell');
    const nav = document.getElementById('rail-nav');
    const toggle = document.getElementById('rail-toggle');
    const scrollKey = 'x-nav-scroll';
    const railKey = 'x-rail-collapsed';
    if (!shell) return;
    const setRail = function (min) {
        shell.classList.toggle('rail-min', min);
        if (toggle) {
            toggle.setAttribute('title', min ? 'Expand sidebar' : 'Collapse sidebar');
            toggle.setAttribute('aria-label', min ? 'Expand sidebar' : 'Collapse sidebar');
        }
        try { localStorage.setItem(railKey, min ? '1' : '0'); } catch (e) {}
    };
    try { if (localStorage.getItem(railKey) === '1') setRail(true); } catch (e) {}
    toggle?.addEventListener('click', function () { setRail(!shell.classList.contains('rail-min')); });
    if (nav) {
        const remember = function () { sessionStorage.setItem(scrollKey, String(nav.scrollTop)); };
        const restore = function () {
            const saved = sessionStorage.getItem(scrollKey);
            if (saved !== null) nav.scrollTop = Number(saved);
            else document.querySelector('.x-nav a.active')?.scrollIntoView({ block: 'nearest' });
        };
        restore();
        requestAnimationFrame(restore);
        nav.addEventListener('scroll', remember, { passive: true });
        nav.querySelectorAll('a').forEach(function (link) {
            link.addEventListener('click', remember);
        });
        nav.querySelectorAll('.x-nav-kicker').forEach(function (kicker) {
            kicker.addEventListener('click', function () {
                const group = kicker.parentElement;
                if (!group) return;
                const top = group.getBoundingClientRect().top - nav.getBoundingClientRect().top + nav.scrollTop;
                nav.scrollTo({ top: top, behavior: 'smooth' });
            });
        });
    }
})();
</script>
@yield('scripts')
@include('partials.rail-mobile')
@include('partials.toasts')
</body>
</html>
@endguest

