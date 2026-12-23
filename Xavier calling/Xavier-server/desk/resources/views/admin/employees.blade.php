@extends('layouts.app')
@php
    $initials = function (?string $name) {
        $parts = preg_split('/\s+/', trim((string) \App\Support\Desk::englishName($name))) ?: [];

        return strtoupper(mb_substr((string) ($parts[0] ?? '?'), 0, 1).mb_substr((string) ($parts[1] ?? ''), 0, 1));
    };
    $tones = ['#dbeafe|#1d4ed8', '#dcfce7|#15803d', '#ede9fe|#6d28d9', '#fce7f3|#be185d', '#ffedd5|#c2410c', '#e0f2fe|#0369a1'];
    $toneOf = function (?string $name) use ($tones) {
        $pair = $tones[abs(crc32((string) $name)) % count($tones)];
        [$bg, $fg] = explode('|', $pair);

        return [$bg, $fg];
    };
    $pretty = function (?string $phone) {
        $digits = preg_replace('/\D+/', '', (string) $phone) ?? '';
        if (str_starts_with($digits, '91') && strlen($digits) > 10) {
            $rest = substr($digits, 2);

            return '+91 '.substr($rest, 0, 5).' '.substr($rest, 5);
        }

        return $phone ?: '—';
    };
    $available = $counsellors->where('available', true)->count();
@endphp
@section('top')
<button class="emp-new" type="button" onclick="document.getElementById('new-login').showModal()">
    @include('partials.icon', ['name' => 'user'])
    New Login
</button>
@endsection
@section('content')
<section class="col-hero">
    <div>
        <small>College team</small>
        <h2>Who can take the next student</h2>
        <p>{{ $available }} of {{ $counsellors->count() }} counsellors are free for a transfer. {{ $pending->count() }} login {{ $pending->count() === 1 ? 'request is' : 'requests are' }} waiting.</p>
    </div>
    <div class="col-hero-side">
        <b>{{ $counsellors->count() }}</b>
        <span>counsellors on the desk</span>
        <em>{{ $users->count() }} approved logins</em>
    </div>
</section>
<div class="board-stats cols-4 emp-kpis">
    <article class="lead-stat amber emp-kpi"><span>@include('partials.icon', ['name' => 'clock'])</span><div><small>Waiting</small><b>{{ $pending->count() }}</b><em class="flat">Need a decision</em></div></article>
    <article class="lead-stat blue emp-kpi"><span>@include('partials.icon', ['name' => 'users'])</span><div><small>Counsellors</small><b>{{ $counsellors->count() }}</b><em class="flat">{{ $available }} available</em></div></article>
    <article class="lead-stat green emp-kpi"><span>@include('partials.icon', ['name' => 'check'])</span><div><small>Available</small><b>{{ $available }}</b><em class="flat">Can take a transfer</em></div></article>
    <article class="lead-stat violet emp-kpi"><span>@include('partials.icon', ['name' => 'user'])</span><div><small>Logins</small><b>{{ $users->count() }}</b><em class="flat">Approved staff</em></div></article>
</div>

<section class="emp-panel tone-amber">
    <div class="emp-panel-h">
        <h2>@include('partials.icon', ['name' => 'shield']) Waiting for access</h2>
    </div>
    @if ($pending->isEmpty())
        <div class="emp-wait-empty">
            <div class="emp-wait-art" aria-hidden="true">
                <span></span><span></span>
                <i></i>
            </div>
            <strong>No one is waiting for access.</strong>
            <p>New login requests will appear here for review.</p>
        </div>
    @else
        <div class="lead-table-wrap emp-table-wrap">
            <table class="lead-table emp-table">
                <thead><tr><th>#</th><th>Name</th><th>Email</th><th>Phone</th><th>Status</th><th></th></tr></thead>
                <tbody>
                @foreach ($pending as $i => $user)
                    @php [$bg, $fg] = $toneOf($user->name); @endphp
                    <tr>
                        <td>{{ $i + 1 }}</td>
                        <td>
                            <span class="lead-person">
                                <i style="background:{{ $bg }};color:{{ $fg }}">{{ $initials($user->name) }}</i>
                                <strong>{{ \App\Support\Desk::englishName($user->name) }}</strong>
                            </span>
                        </td>
                        <td>{{ $user->email }}</td>
                        <td>{{ $pretty($user->counsellor->phone ?? null) }}</td>
                        <td><b class="lead-state queued">Waiting</b></td>
                        <td>
                            <span class="team-actions">
                                <form method="post" action="/admin/employees/{{ $user->id }}/approve">@csrf<button class="task-add" type="submit">Approve</button></form>
                                <form method="post" action="/admin/employees/{{ $user->id }}/decline">@csrf<button class="lead-reset" type="submit">Decline</button></form>
                            </span>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
</section>

<section class="emp-panel tone-blue">
    <div class="emp-panel-h">
        <h2>@include('partials.icon', ['name' => 'users']) Counsellors ({{ $counsellors->count() }})</h2>
        <label class="emp-search">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3-3"/></svg>
            <input data-emp-search="counsellor-table" placeholder="Search counsellor by name or phone...">
        </label>
    </div>
    <div class="lead-table-wrap emp-table-wrap">
        <table class="lead-table emp-table" id="counsellor-table">
            <thead>
                <tr><th>#</th><th>Name</th><th>Phone</th><th>Status</th><th>Last Active</th><th></th></tr>
            </thead>
            <tbody>
            @forelse ($counsellors as $i => $counsellor)
                @php
                    [$bg, $fg] = $toneOf($counsellor->name);
                    $when = $lastActive[$counsellor->id] ?? null;
                @endphp
                <tr data-search="{{ strtolower(\App\Support\Desk::englishName($counsellor->name).' '.$counsellor->phone) }}">
                    <td>{{ $i + 1 }}</td>
                    <td>
                        <span class="lead-person">
                            <i style="background:{{ $bg }};color:{{ $fg }}">{{ $initials($counsellor->name) }}</i>
                            <strong>{{ \App\Support\Desk::englishName($counsellor->name) }}</strong>
                        </span>
                    </td>
                    <td>{{ $pretty($counsellor->phone) }}</td>
                    <td><b class="lead-state {{ $counsellor->available ? 'available' : 'away' }}">{{ $counsellor->available ? 'Available' : 'Away' }}</b></td>
                    <td>{{ $when ? \App\Support\Desk::ago($when) : '—' }}</td>
                    <td>
                        <span class="emp-row-acts">
                            <button class="emp-edit" type="button" onclick="document.getElementById('edit-{{ $counsellor->id }}').showModal()">Edit</button>
                            <button class="emp-dots" type="button" aria-label="More" onclick="document.getElementById('edit-{{ $counsellor->id }}').showModal()">⋯</button>
                        </span>
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="task-empty">No counsellors yet.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @foreach ($counsellors as $counsellor)
        <dialog class="desk-dialog" id="edit-{{ $counsellor->id }}">
            <form method="post" action="/admin/counsellors/{{ $counsellor->id }}">
                @csrf
                <header><h2>Edit counsellor</h2><button type="button" onclick="this.closest('dialog').close()" aria-label="Close">×</button></header>
                <label>Name<input name="name" value="{{ $counsellor->name }}" required></label>
                <label>Phone<input name="phone" value="{{ $counsellor->phone }}" required></label>
                <label class="check"><input type="checkbox" name="available" value="1" @checked($counsellor->available)> Available for transfer</label>
                <button class="task-add" type="submit">Save counsellor</button>
            </form>
        </dialog>
    @endforeach
</section>

<section class="emp-panel tone-violet">
    <div class="emp-panel-h">
        <h2>@include('partials.icon', ['name' => 'key']) Logins ({{ $users->count() }})</h2>
        <label class="emp-search">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3-3"/></svg>
            <input data-emp-search="login-table" placeholder="Search by name, email or role...">
        </label>
    </div>
    <div class="lead-table-wrap emp-table-wrap">
        <table class="lead-table emp-table" id="login-table">
            <thead>
                <tr><th>#</th><th>Name</th><th>Email</th><th>Role</th></tr>
            </thead>
            <tbody>
            @forelse ($users as $i => $user)
                @php [$bg, $fg] = $toneOf($user->name); $role = $user->role === 'ADMIN' ? 'Admin' : 'Employee'; @endphp
                <tr data-search="{{ strtolower(\App\Support\Desk::englishName($user->name).' '.$user->email.' '.$role) }}">
                    <td>{{ $i + 1 }}</td>
                    <td>
                        <span class="lead-person">
                            <i style="background:{{ $bg }};color:{{ $fg }}">{{ $initials($user->name) }}</i>
                            <strong>{{ \App\Support\Desk::englishName($user->name) }}</strong>
                        </span>
                    </td>
                    <td>{{ $user->email }}</td>
                    <td><b class="emp-role {{ strtolower($role) }}">{{ $role }}</b></td>
                </tr>
            @empty
                <tr><td colspan="4" class="task-empty">No logins yet.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</section>

<dialog class="desk-dialog" id="new-login">
    <form method="post" action="/admin/employees">
        @csrf
        <header><h2>New login</h2><button type="button" onclick="this.closest('dialog').close()" aria-label="Close">×</button></header>
        <label>Name<input name="name" required></label>
        <label>Email<input type="email" name="email" required></label>
        <label>Password<input type="password" name="password" minlength="12" required></label>
        <label>Role
            <select name="role">
                <option value="COUNSELLOR">Employee</option>
                <option value="ADMIN">Admin</option>
            </select>
        </label>
        <label>Phone<input name="phone" placeholder="Required for an employee"></label>
        <button class="task-add" type="submit">Create login</button>
    </form>
</dialog>
@endsection
@section('scripts')
<script>
document.querySelectorAll('[data-emp-search]').forEach((input) => {
    input.addEventListener('input', () => {
        const q = input.value.trim().toLowerCase();
        const table = document.getElementById(input.dataset.empSearch);
        if (!table) return;
        table.querySelectorAll('tbody tr[data-search]').forEach((row) => {
            row.hidden = Boolean(q) && !row.dataset.search.includes(q);
        });
    });
});
</script>
@endsection
