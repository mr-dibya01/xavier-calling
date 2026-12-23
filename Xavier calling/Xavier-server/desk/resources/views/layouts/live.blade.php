<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? 'Live Dashboard' }} · Xavier Hotel Management</title>
    <link rel="stylesheet" href="https://api.fontshare.com/v2/css?f[]=satoshi@400,500,700,900&display=swap">
    <link rel="icon" href="/images/xchm-logo.png?v=3" type="image/png">
    <link rel="stylesheet" href="/live.css?v=106">
</head>
<body class="xavier-live">
@php
    $initials = collect(explode(' ', (string) auth()->user()->name))->map(fn ($w) => mb_substr($w, 0, 1))->take(2)->implode('');
@endphp
<div class="xdash" id="shell">
    <aside class="x-rail">
        <div class="x-brand-row">
            <div class="x-brand">
                <img src="/images/xchm-logo.png?v=3" alt="Xavier College of Hotel Management">
            </div>
            <button class="x-rail-close" type="button" title="Close sidebar" aria-label="Close sidebar">
                <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M18 6L6 18M6 6l12 12"/></svg>
            </button>
        </div>
        <nav class="x-nav">
            <a href="/employee">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M16 21v-2a4 4 0 0 0-4-4H7a4 4 0 0 0-4 4v2"/><circle cx="9.5" cy="7" r="3"/><path d="M21 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a3 3 0 0 1 0 5.74"/></svg>
                Employee App
            </a>
            <a href="/live" class="active">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 19V9"/><path d="M10 19V5"/><path d="M16 19v-7"/><path d="M22 19V3"/></svg>
                Live Dashboard
            </a>
            <a href="/employee/leads">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="3"/><path d="M19 8v6"/><path d="M22 11h-6"/></svg>
                Leads
            </a>
            <a href="/employee">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M9 11h6"/><path d="M9 15h4"/><rect x="4" y="3" width="16" height="18" rx="2"/><path d="M8 3v4M16 3v4"/></svg>
                Daily Tasks
            </a>
            <a href="/employee/follow-ups">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
                Follow-ups
            </a>
            <a href="/employee/visits">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 21s7-6.2 7-11a7 7 0 1 0-14 0c0 4.8 7 11 7 11z"/><circle cx="12" cy="10" r="2.2"/></svg>
                Campus Visits
            </a>
            <a href="/employee/calls">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M22 16.9v2a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h2a2 2 0 0 1 2 1.7c.1.9.3 1.8.6 2.6a2 2 0 0 1-.4 2.1L7.1 9.6a16 16 0 0 0 6 6l1.2-1.1a2 2 0 0 1 2.1-.4c.8.3 1.7.5 2.6.6a2 2 0 0 1 1.7 2.1z"/></svg>
                Call History
            </a>
            <a href="/employee/morning">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 19h16"/><path d="M7 19V8l5-3 5 3v11"/><path d="M9 19v-6h6v6"/></svg>
                Morning Report
            </a>
            <a href="/employee/messages">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M21 12a8 8 0 0 1-8 8H7l-4 3V12a8 8 0 1 1 18 0z"/></svg>
                Messages
            </a>
            @if (auth()->user()->isAdmin())
                <a href="/admin">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9c.3.7.9 1.2 1.6 1.2H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/></svg>
                    Admin Panel
                </a>
            @endif
        </nav>
        <div class="x-who">
            <div class="x-user">
                <div class="x-avatar">{{ $initials }}</div>
                <div>
                    <strong>{{ auth()->user()->name }}</strong>
                    <small>{{ auth()->user()->isAdmin() ? 'Admin' : 'Counsellor' }} · <span class="x-dot"></span>Online</small>
                </div>
            </div>
            @if (auth()->user()->isAdmin())
                <a href="/admin/settings">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8L21 18.2a2 2 0 1 1-2.8 2.8l-1.4-1.3a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1-1.5 1.7 1.7 0 0 0-1.8.3L5.8 21A2 2 0 1 1 3 18.2l1.3-1.4a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1 1.7 1.7 0 0 0-.3-1.8L3 5.8A2 2 0 1 1 5.8 3l1.4 1.3a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3L18.2 3A2 2 0 1 1 21 5.8l-1.3 1.4a1.7 1.7 0 0 0-.3 1.8V9c.3.7.9 1.2 1.6 1.2H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/></svg>
                    Settings
                </a>
            @endif
            <form method="post" action="/logout">@csrf<button class="signout" type="submit">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="M16 17l5-5-5-5"/><path d="M21 12H9"/></svg>
                Sign Out
            </button></form>
        </div>
    </aside>
    <div class="x-rail-backdrop" aria-hidden="true"></div>
    <div class="x-stage">
        <header class="x-top">
            <button class="x-menu" type="button" onclick="document.getElementById('shell').classList.toggle('open')" aria-label="Menu">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
            </button>
            <div class="x-title">
                <h1>Live Dashboard</h1>
                <p>Real-time admission tracking, calls and team performance</p>
            </div>
            <div class="x-top-right">
                <form class="x-date" method="get" action="/live">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M8 3v4M16 3v4M3 10h18"/></svg>
                    <span id="date-label">{{ $dash['dateLabel'] ?? 'Today' }}</span>
                    <input type="date" name="date" value="{{ $dash['date'] ?? now('Asia/Kolkata')->toDateString() }}" onchange="this.form.submit()">
                </form>
                <div class="x-chip x-live"><i></i> Live</div>
                <div class="x-chip">Auto refresh · 15 sec</div>
                @include('partials.desk-tools')
            </div>
        </header>
        @include('partials.staff-view')
        <main class="x-main">
            @yield('content')
        </main>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/gsap@3.12.5/dist/gsap.min.js"></script>
<script>
if (window.gsap) window.gsap.from('.kpi, .card, .x-hero', { y: 18, opacity: 0, duration: 0.55, stagger: 0.05, ease: 'power3.out' });
</script>
@yield('scripts')
@include('partials.rail-mobile')
@include('partials.toasts')
</body>
</html>
