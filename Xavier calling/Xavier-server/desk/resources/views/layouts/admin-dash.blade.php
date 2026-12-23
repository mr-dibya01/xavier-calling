<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? 'Admin Panel' }} · Xavier Hotel Management</title>
    <link rel="stylesheet" href="https://api.fontshare.com/v2/css?f[]=satoshi@400,500,700,900&display=swap">
    <link rel="icon" href="/images/xchm-logo.png?v=3" type="image/png">
    <link rel="stylesheet" href="/live.css?v=106">
</head>
<body class="xavier-live">
@php
    $initials = collect(explode(' ', (string) auth()->user()->name))->map(fn ($w) => mb_substr($w, 0, 1))->take(2)->implode('');
    $links = [
        ['/', 'grid', 'Dashboard'],
        ['/employee', 'users', 'Employee App'],
        ['/live', 'pulse', 'Live Dashboard'],
        ['/admin', 'shield', 'Admin Panel'],
        ['/admin/employees', 'people', 'Employee Management'],
        ['/admin/allocation', 'split', 'Lead Allocation'],
        ['/employee/leads', 'file', 'Leads & Enquiries'],
        ['/admin/campaigns', 'megaphone', 'Campaigns'],
        ['/admin/import', 'upload', 'Portal Import'],
        ['/employee/messages', 'chat', 'Communication'],
        ['/admin/settings', 'sliders', 'System Settings'],
        ['/admin/permissions', 'key', 'Permissions'],
        ['/live', 'chart', 'Reports & Analytics'],
    ];
@endphp
<div class="xdash" id="shell">
    <aside class="x-rail">
        <div class="x-brand-row">
            <a class="x-brand" href="/admin">
                <img src="/images/xchm-logo.png?v=3" alt="Xavier College of Hotel Management">
            </a>
            <button class="x-rail-close" type="button" title="Close sidebar" aria-label="Close sidebar">
                <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M18 6L6 18M6 6l12 12"/></svg>
            </button>
        </div>
        <nav class="x-nav">
            @foreach ($links as [$href, $icon, $label])
                <a href="{{ $href }}" class="{{ request()->getPathInfo() === $href ? 'active' : '' }}">
                    @include('partials.admin-icon', ['name' => $icon])
                    {{ $label }}
                </a>
            @endforeach
        </nav>
        <div class="x-who">
            <div class="x-user">
                <div class="x-avatar">{{ $initials }}</div>
                <div>
                    <strong>{{ auth()->user()->name }}</strong>
                    <small>{{ auth()->user()->email }}</small>
                </div>
            </div>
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
                <h1>Admin Panel</h1>
                <p>Manage team, campaigns, settings and data for {{ $board['yearLabel'] ?? '' }} admissions</p>
            </div>
            <div class="x-top-right">
                <div class="x-date">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M8 3v4M16 3v4M3 10h18"/></svg>
                    Academic Year {{ $board['yearLabel'] ?? '' }}
                </div>
                @include('partials.desk-tools')
            </div>
        </header>
        @include('partials.staff-view')
        <main class="x-main">
            @yield('content')
        </main>
    </div>
</div>
@yield('scripts')
@include('partials.rail-mobile')
@include('partials.toasts')
</body>
</html>
