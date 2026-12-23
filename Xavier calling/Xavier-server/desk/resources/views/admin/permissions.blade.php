@extends('layouts.app')
@php
    $editId = (string) ($editId ?? '');
    $tab = $tab ?? 'catalog';
    $letters = function ($name) {
        return collect(explode(' ', (string) $name))->map(fn ($w) => mb_substr($w, 0, 1))->take(2)->implode('');
    };
    $groupMeta = [
        'Student desk' => ['tone' => 'desk', 'hint' => 'Daily work for counsellors. Manage assigned student files.', 'badge' => 'Default ON for Counsellor'],
        'College' => ['tone' => 'college', 'hint' => 'Admin and college management. Optional for a counsellor.', 'badge' => 'Default OFF for Counsellor'],
        'Setup' => ['tone' => 'setup', 'hint' => 'System setup and knowledge base.', 'badge' => 'Default OFF for Counsellor'],
    ];
    $alwaysVisible = [
        ['Home', '/', 'grid'],
        ['Live floor', '/live', 'pulse'],
    ];
    $allKeys = \App\Support\Access::allKeys();
    $permLabels = [];
    foreach ($catalog as $items) {
        foreach ($items as $key => [$label]) {
            $permLabels[$key] = $label;
        }
    }
    $summaryFor = function ($user) use ($allKeys) {
        if ($user->isAdmin()) {
            return 'All '.count($allKeys).' permissions';
        }
        if ($user->usesCustomAccess()) {
            $extras = $user->extraPermissionKeys();
            return count($user->permissionKeys()).' selected'.(count($extras) ? ' · '.count($extras).' extra' : '');
        }
        return 'Counsellor default ('.count(\App\Support\Access::defaults('COUNSELLOR')).')';
    };
@endphp
@section('title-ico')
    <span class="page-head-ico acc-head-ico">@include('partials.icon', ['name' => 'key'])</span>
@endsection
@section('content')
<div class="acc-board" id="acc-board">
    <section class="col-hero acc-hero2">
        <div>
            <small>Access</small>
            <h2>Who opens which screen</h2>
            <p>Admin keeps every screen. A counsellor starts on the student desk. Extra college screens are switched on one person at a time.</p>
            <div class="acc-hero-acts">
                <a class="acc-hero-btn gold" href="#acc-new" data-open-new>+ New user</a>
                <a class="acc-hero-btn ghost" href="/admin/permissions?tab=pending" data-goto-tab="pending">Pending <b data-pending-count>{{ $pending->count() }}</b></a>
            </div>
        </div>
        <div class="col-hero-side">
            <b data-count="{{ count($allKeys) }}">{{ count($allKeys) }}</b>
            <span>screen permissions</span>
            <em data-pending-line>{{ $users->count() }} {{ $users->count() === 1 ? 'person' : 'people' }} · {{ $pending->count() }} waiting</em>
        </div>
    </section>
    @if (session('status'))
        <p class="asg-flash">{{ session('status') }}</p>
    @endif
    @if ($errors->any())
        <p class="imp-alert">{{ $errors->first() }}</p>
    @endif

    <section class="acc-top">
        <a class="acc-kpi" href="/admin/permissions?tab=users" data-goto-tab="users">
            <i class="blue">@include('partials.icon', ['name' => 'users'])</i>
            <div>
                <small>Total Users</small>
                <b data-count="{{ $users->count() }}" data-total-count>{{ $users->count() }}</b>
                <em>{{ $activeCount }} active + {{ $pending->count() }} pending</em>
            </div>
            @if ($newThisMonth)
                <span class="acc-up">+{{ $newThisMonth }} this month</span>
            @endif
        </a>
        <a class="acc-kpi" href="/admin/permissions?tab=users" data-goto-tab="users">
            <i class="navy">@include('partials.icon', ['name' => 'shield'])</i>
            <div>
                <small>Roles</small>
                <b data-count="2">2</b>
                <em>Admin, Counsellor</em>
            </div>
        </a>
        <a class="acc-kpi" href="/admin/permissions?tab=catalog" data-goto-tab="catalog">
            <i class="gold">@include('partials.icon', ['name' => 'key'])</i>
            <div>
                <small>Permissions</small>
                <b data-count="{{ count($allKeys) }}">{{ count($allKeys) }}</b>
                <em>Across 3 modules</em>
            </div>
        </a>
        <a class="acc-kpi" href="/admin/permissions?tab=pending" data-goto-tab="pending">
            <i class="amber">@include('partials.icon', ['name' => 'bell'])</i>
            <div>
                <small>Pending Approvals</small>
                <b data-count="{{ $pending->count() }}" data-pending-count>{{ $pending->count() }}</b>
                <em>{{ $pending->count() ? 'Needs team approval' : 'None waiting' }}</em>
            </div>
            @if ($pending->count())
                <span class="acc-kpi-dot" aria-hidden="true"></span>
            @endif
        </a>
        <aside class="acc-how">
            <strong>How it works</strong>
            <p>Two roles with 16 screen permissions. Counsellor gets 7 student-desk screens by default. You can grant extra screens as needed.</p>
            <div class="acc-how-links">
                <a href="#acc-new" data-open-new>New user</a>
                <a href="#acc-rules">View guide</a>
            </div>
        </aside>
    </section>

    <nav class="acc-tabs" aria-label="Access sections" role="tablist">
        <a href="/admin/permissions?tab=catalog" role="tab" data-tab-link="catalog" aria-selected="{{ $tab === 'catalog' ? 'true' : 'false' }}" class="{{ $tab === 'catalog' ? 'on' : '' }}">Permission Catalog</a>
        <a href="/admin/permissions?tab=users" role="tab" data-tab-link="users" aria-selected="{{ $tab === 'users' ? 'true' : 'false' }}" class="{{ $tab === 'users' ? 'on' : '' }}">Roles &amp; Users</a>
        <a href="/admin/permissions?tab=pending" role="tab" data-tab-link="pending" aria-selected="{{ $tab === 'pending' ? 'true' : 'false' }}" class="{{ $tab === 'pending' ? 'on' : '' }}">
            Pending Approvals
            <b data-pending-badge @if (! $pending->count()) hidden @endif>{{ $pending->count() }}</b>
        </a>
        <a href="/admin/permissions?tab=log" role="tab" data-tab-link="log" aria-selected="{{ $tab === 'log' ? 'true' : 'false' }}" class="{{ $tab === 'log' ? 'on' : '' }}">Activity Log</a>
    </nav>

    <div class="acc-split">
        <div class="acc-main">
            {{-- ═══ Catalog ═══ --}}
            <section class="acc-card" data-tab-panel="catalog" role="tabpanel" @if ($tab !== 'catalog') hidden @endif>
                <div class="acc-card-h">
                    <div>
                        <h2>Permission Catalog</h2>
                        <p>16 screen permissions grouped by module. Admin has all access. Counsellor gets student desk by default.</p>
                    </div>
                    <div class="acc-seg" role="group" aria-label="Preview a role">
                        <button type="button" data-preview-role="COUNSELLOR" aria-pressed="true" class="on">Preview: Counsellor</button>
                        <button type="button" data-preview-role="ADMIN" aria-pressed="false">Preview: Admin</button>
                    </div>
                </div>
                <p class="acc-preview-line" data-preview-line>Counsellor starts with <b>7 student-desk screens</b> — college &amp; setup screens stay off until granted.</p>
                <div class="acc-tools">
                    <label class="rem-search">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3-3"/></svg>
                        <input id="acc-q" type="search" placeholder="Search permissions…  ( / )">
                    </label>
                    <select id="acc-mod" aria-label="Modules">
                        <option value="">All modules</option>
                        @foreach ($catalog as $group => $items)
                            <option value="{{ $group }}">{{ $group }}</option>
                        @endforeach
                    </select>
                    <span class="acc-showing" id="acc-showing" aria-live="polite">Showing {{ count($allKeys) }} of {{ count($allKeys) }}</span>
                </div>
                <div class="acc-chips" role="group" aria-label="Filter permissions">
                    <button type="button" class="acc-chip on" data-cat-chip="all">All</button>
                    <button type="button" class="acc-chip" data-cat-chip="default-on">Default ON</button>
                    <button type="button" class="acc-chip" data-cat-chip="default-off">Default OFF</button>
                    <button type="button" class="acc-chip" data-cat-chip="locked">Admin only</button>
                </div>
                <div data-preview-scope="COUNSELLOR" data-preview="COUNSELLOR">
                @foreach ($catalog as $group => $items)
                    @php
                        $meta = $groupMeta[$group] ?? ['tone' => 'desk', 'hint' => '', 'badge' => ''];
                        $defCount = count(array_intersect(array_keys($items), $counsellorDefaults));
                    @endphp
                    <article class="acc-mod {{ $meta['tone'] }}" data-mod="{{ $group }}">
                        <button type="button" class="acc-mod-toggle" data-mod-toggle aria-expanded="true">
                            <span class="acc-mod-head-main">
                                <h3>{{ $group }} ({{ count($items) }})</h3>
                                <p>{{ $meta['hint'] }}</p>
                                <span class="acc-mod-bar" title="{{ $defCount }} of {{ count($items) }} on by default for Counsellor"><i style="width: {{ count($items) ? round($defCount * 100 / count($items)) : 0 }}%"></i></span>
                                <small class="acc-mod-bar-txt">Counsellor default {{ $defCount }}/{{ count($items) }}</small>
                            </span>
                            <span class="acc-mod-head-side">
                                <em>{{ $meta['badge'] }}</em>
                                <span class="acc-chev" aria-hidden="true">▾</span>
                            </span>
                        </button>
                        <div class="acc-mod-body">
                            <div class="acc-table">
                                <div class="acc-th">
                                    <span>Permission</span>
                                    <span>Screen / Feature</span>
                                    <span>Pages</span>
                                    <span class="col-counsellor-h">Counsellor (default)</span>
                                    <span class="col-admin-h">Admin</span>
                                </div>
                                @foreach ($items as $key => [$label, $hint])
                                    @php
                                        $lockedKey = in_array($key, $locked, true);
                                        $onDefault = in_array($key, $counsellorDefaults, true);
                                        $paths = $pagesByKey[$key] ?? [];
                                    @endphp
                                    <div class="acc-tr" data-hay="{{ strtolower($key.' '.$label.' '.$hint.' '.implode(' ', $paths)) }}" data-mod="{{ $group }}" data-on-default="{{ $onDefault ? '1' : '0' }}" data-locked="{{ $lockedKey ? '1' : '0' }}">
                                        <code title="Click to copy">{{ $key }}</code>
                                        <div>
                                            <strong>{{ $label }}</strong>
                                            <small>{{ $hint }}</small>
                                        </div>
                                        <span class="acc-paths">{{ $paths ? implode(', ', $paths) : '—' }}</span>
                                        @if ($lockedKey)
                                            <span class="acc-deny col-counsellor">Admin only</span>
                                        @else
                                            <span class="acc-sw col-counsellor {{ $onDefault ? 'on' : '' }}" role="img" aria-label="Counsellor default {{ $onDefault ? 'on' : 'off' }}"></span>
                                        @endif
                                        <span class="acc-sw on col-admin" role="img" aria-label="Admin on"></span>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    </article>
                @endforeach
                </div>
                <div class="rem-empty" id="acc-none" hidden>
                    <span>@include('partials.icon', ['name' => 'spark'])</span>
                    <strong>No permission matches that search</strong>
                    <p>Try a different word, or clear the filters.</p>
                    <button type="button" class="know-ghost" data-clear-cat>Clear search &amp; filters</button>
                </div>
            </section>

            {{-- ═══ Users ═══ --}}
            <section class="acc-card" data-tab-panel="users" role="tabpanel" @if ($tab !== 'users') hidden @endif>
                <div class="acc-card-h">
                    <div>
                        <h2>New user</h2>
                        <p>One login, one role, and the screens that role can open. Admin gets every screen. Counsellor starts with the student desk.</p>
                    </div>
                    <a class="know-add acc-open-new-btn" href="#acc-new" data-open-new>+ New user</a>
                </div>
                <div id="acc-new-home">
                    <form class="acc-new" id="acc-new-form" method="post" action="/admin/permissions/users" data-new-user>
                        @csrf
                        <div class="acc-new-grid">
                            <label>Name<input name="name" value="{{ old('name') }}" required maxlength="80"></label>
                            <label>Email<input type="email" name="email" value="{{ old('email') }}" required></label>
                            <label>Password<input type="password" name="password" minlength="12" required autocomplete="new-password"></label>
                            <label data-new-phone>Phone<input name="phone" value="{{ old('phone') }}" placeholder="Required for a counsellor"></label>
                        </div>
                        <div class="acc-role-seg" role="radiogroup" aria-label="Role">
                            <label class="acc-role-opt">
                                <input type="radio" name="role" value="COUNSELLOR" data-role-radio @checked(old('role', 'COUNSELLOR') === 'COUNSELLOR')>
                                <span><strong>Counsellor</strong><small>Student desk (7 screens)</small></span>
                            </label>
                            <label class="acc-role-opt">
                                <input type="radio" name="role" value="ADMIN" data-role-radio @checked(old('role') === 'ADMIN')>
                                <span><strong>Admin</strong><small>All 16 screens</small></span>
                            </label>
                        </div>
                        <p class="acc-new-note" data-admin-note hidden>An admin opens every screen, including Access. Password must be at least 12 characters.</p>
                        @foreach ($catalog as $group => $items)
                            <fieldset data-mod-group="{{ $group }}">
                                <div class="acc-field-h">
                                    <h4>{{ $group }}</h4>
                                    <span class="acc-mod-acts">
                                        <button type="button" data-mod-act="all">All</button>
                                        <button type="button" data-mod-act="default">Default</button>
                                        <button type="button" data-mod-act="none">None</button>
                                    </span>
                                </div>
                                <div class="perm-checks">
                                    @foreach ($items as $key => [$label, $hint])
                                        @php $lockedKey = in_array($key, $locked, true); @endphp
                                        <label class="{{ $lockedKey ? 'is-lock' : '' }}">
                                            <input type="checkbox" name="permissions[]" value="{{ $key }}"
                                                @checked($lockedKey ? false : in_array($key, old('permissions', $counsellorDefaults), true))
                                                {{ $lockedKey ? 'disabled' : '' }}
                                                data-new-box data-perm-box data-key="{{ $key }}" data-label="{{ $label }}"
                                                data-default="{{ in_array($key, $counsellorDefaults, true) ? '1' : '0' }}">
                                            <span>
                                                <strong>{{ $label }}</strong>
                                                <small>{{ $lockedKey ? 'Only an admin can open Access.' : $hint }}</small>
                                            </span>
                                        </label>
                                    @endforeach
                                </div>
                            </fieldset>
                        @endforeach
                        <button class="know-add acc-inline-save" type="submit">Create user</button>
                    </form>
                </div>
            </section>

            <section class="acc-card" data-tab-panel="users-list" role="tabpanel" @if ($tab !== 'users') hidden @endif>
                <div class="acc-card-h">
                    <div>
                        <h2>Roles &amp; Users</h2>
                        <p>Change a person’s role, or grant extra college screens to a counsellor.</p>
                    </div>
                </div>
                <div class="acc-tools acc-users-tools">
                    <label class="rem-search">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3-3"/></svg>
                        <input id="acc-user-q" type="search" placeholder="Search people…">
                    </label>
                    <span class="acc-chips acc-user-chips" role="group" aria-label="Filter people">
                        <button type="button" class="acc-chip on" data-user-chip="all">All</button>
                        <button type="button" class="acc-chip" data-user-chip="ADMIN">Admin</button>
                        <button type="button" class="acc-chip" data-user-chip="COUNSELLOR">Counsellor</button>
                        <button type="button" class="acc-chip" data-user-chip="pending">Pending</button>
                    </span>
                </div>
                <div class="acc-people" id="acc-people">
                    @foreach ($users as $user)
                        @php $keys = $user->permissionKeys(); @endphp
                        <article class="px-person {{ $editId === $user->id ? 'editing' : '' }}" id="edit-{{ $user->id }}"
                            data-user-row="{{ $user->id }}" data-role="{{ $user->role }}" data-approved="{{ $user->approved ? '1' : '0' }}"
                            data-hay="{{ strtolower($user->name.' '.$user->email.' '.$user->role) }}">
                            <div class="px-who">
                                <i class="perm-avatar {{ $user->role === 'ADMIN' ? '' : 'counsellor' }}">{{ $letters($user->name) }}</i>
                                <div>
                                    <strong>{{ $user->name }}</strong>
                                    <small>{{ $user->email }}</small>
                                </div>
                            </div>
                            <span class="perm-badge {{ $user->role === 'ADMIN' ? 'admin' : 'counsellor' }}" data-user-badge>{{ $user->role === 'ADMIN' ? 'Admin' : 'Counsellor' }}</span>
                            @if ($user->approved)
                                <span class="px-pill on" data-user-pill>Approved</span>
                            @else
                                <span class="px-pill wait" data-user-pill>Pending</span>
                            @endif
                            <p data-user-summary title="{{ $summaryFor($user) }}">{{ $summaryFor($user) }}</p>
                            <span class="acc-edit-slot" data-edit-slot>
                                @if ($user->approved)
                                    <a class="px-edit" href="/admin/permissions?tab=users&amp;edit={{ $user->id }}#edit-{{ $user->id }}" data-open-edit="{{ $user->id }}">Edit</a>
                                @else
                                    <span class="muted">Approve first</span>
                                @endif
                            </span>
                            <div class="perm-edit-row {{ $editId === $user->id ? 'open' : '' }}" data-form-home>
                                @if ($user->approved)
                                    <form class="perm-edit" id="perm-form-{{ $user->id }}" method="post" action="/admin/permissions/{{ $user->id }}" data-role-form data-user-id="{{ $user->id }}">
                                        @csrf
                                        <div class="perm-edit-top">
                                            <div class="acc-role-seg" role="radiogroup" aria-label="Role for {{ $user->name }}">
                                                <label class="acc-role-opt">
                                                    <input type="radio" name="role" value="ADMIN" data-role-radio @checked($user->role === 'ADMIN')>
                                                    <span><strong>Admin</strong><small>All {{ count($allKeys) }} screens</small></span>
                                                </label>
                                                <label class="acc-role-opt">
                                                    <input type="radio" name="role" value="COUNSELLOR" data-role-radio @checked($user->role === 'COUNSELLOR') {{ $user->counsellorId ? '' : 'disabled' }}>
                                                    <span><strong>Counsellor</strong><small>Student desk</small></span>
                                                </label>
                                            </div>
                                            <button class="know-add acc-inline-save" type="submit">Save access</button>
                                        </div>
                                        @if (! $user->counsellorId)
                                            <p class="muted" data-no-profile>This login has no counsellor profile, so it must stay an admin.</p>
                                        @endif
                                        <p class="acc-new-note" data-admin-note @if ($user->role !== 'ADMIN') hidden @endif>Admin opens every screen — permission boxes are locked on.</p>
                                        @foreach ($catalog as $group => $items)
                                            <fieldset data-mod-group="{{ $group }}">
                                                <div class="acc-field-h">
                                                    <h4>{{ $group }}</h4>
                                                    <span class="acc-mod-acts">
                                                        <button type="button" data-mod-act="all">All</button>
                                                        <button type="button" data-mod-act="default">Default</button>
                                                        <button type="button" data-mod-act="none">None</button>
                                                    </span>
                                                </div>
                                                <div class="perm-checks">
                                                    @foreach ($items as $key => [$label, $hint])
                                                        @php $lockedKey = in_array($key, $locked, true); @endphp
                                                        <label class="{{ $lockedKey ? 'is-lock' : '' }}">
                                                            <input type="checkbox" name="permissions[]" value="{{ $key }}"
                                                                @checked(! $lockedKey && in_array($key, $keys, true))
                                                                {{ $user->isAdmin() || $lockedKey ? 'disabled' : '' }}
                                                                data-perm-box data-key="{{ $key }}" data-label="{{ $label }}"
                                                                data-default="{{ in_array($key, $counsellorDefaults, true) ? '1' : '0' }}">
                                                            <span>
                                                                <strong>{{ $label }}</strong>
                                                                <small>{{ $lockedKey ? 'Only an admin role can keep Access.' : $hint }}</small>
                                                            </span>
                                                        </label>
                                                    @endforeach
                                                </div>
                                            </fieldset>
                                        @endforeach
                                    </form>
                                @endif
                            </div>
                        </article>
                    @endforeach
                </div>
                <div class="rem-empty" id="acc-users-none" hidden>
                    <strong>No person matches</strong>
                    <p>Try another search, or clear the filter.</p>
                    <button type="button" class="know-ghost" data-clear-users>Clear search &amp; filter</button>
                </div>
            </section>

            {{-- ═══ Pending ═══ --}}
            <section class="acc-card" data-tab-panel="pending" role="tabpanel" @if ($tab !== 'pending') hidden @endif>
                <div class="acc-card-h">
                    <div>
                        <h2>Pending Approvals</h2>
                        <p>New logins stay out until Team Approve. Then you can edit their access.</p>
                    </div>
                    <span class="acc-pending-mini"><b data-pending-count>{{ $pending->count() }}</b> waiting</span>
                </div>
                <div class="acc-pending" id="acc-pending-list">
                    @forelse ($pending as $user)
                        <article class="acc-wait" data-pending-row="{{ $user->id }}">
                            <div class="px-who">
                                <i class="perm-avatar {{ $user->role === 'ADMIN' ? '' : 'counsellor' }}">{{ $letters($user->name) }}</i>
                                <div>
                                    <strong>{{ $user->name }}</strong>
                                    <small>{{ $user->email }} · {{ $user->role === 'ADMIN' ? 'Admin' : 'Counsellor' }}</small>
                                </div>
                            </div>
                            <form method="post" action="/admin/employees/{{ $user->id }}/approve" data-ajax-form="approve">
                                @csrf
                                <button class="know-add" type="submit">Approve</button>
                            </form>
                            <form method="post" action="/admin/employees/{{ $user->id }}/decline" data-ajax-form="decline">
                                @csrf
                                <button class="know-ghost" type="submit" data-confirm-once data-confirm-text="Confirm decline?">Decline</button>
                            </form>
                        </article>
                    @empty
                        <div class="rem-empty" id="acc-pending-empty">
                            <span>@include('partials.icon', ['name' => 'check'])</span>
                            <strong>No one is waiting</strong>
                            <p>New counsellor sign-ups will appear here until you approve them.</p>
                        </div>
                    @endforelse
                </div>
            </section>

            {{-- ═══ Log ═══ --}}
            <section class="acc-card" data-tab-panel="log" role="tabpanel" @if ($tab !== 'log') hidden @endif>
                <div class="acc-card-h">
                    <div>
                        <h2>Activity Log</h2>
                        <p>Access changes are saved on the person. This desk does not keep a separate permission history.</p>
                    </div>
                </div>
                <div class="rem-empty">
                    <span>@include('partials.icon', ['name' => 'form'])</span>
                    <strong>No activity log yet</strong>
                    <p>Open Roles &amp; Users to see who is Admin, who is Counsellor, and which extras were granted.</p>
                    <a class="know-add" href="/admin/permissions?tab=users" data-goto-tab="users">Open Roles &amp; Users</a>
                </div>
            </section>
        </div>

        <aside class="acc-side">
            <section class="acc-card">
                <div class="acc-card-h tight">
                    <h2>Roles (2)</h2>
                </div>
                <a class="acc-role admin" href="/admin/permissions?tab=users&amp;role=ADMIN" data-role-filter-link="ADMIN">
                    <div>
                        <strong>Admin</strong>
                        <small><span data-role-count="ADMIN">{{ $admins->count() }}</span> {{ $admins->count() === 1 ? 'user' : 'users' }}</small>
                        <p>Full access to all 16 screens. College admin role.</p>
                        <em>All permissions enabled</em>
                    </div>
                </a>
                <a class="acc-role counsellor" href="/admin/permissions?tab=users&amp;role=COUNSELLOR" data-role-filter-link="COUNSELLOR">
                    <div>
                        <strong>Counsellor</strong>
                        <small><span data-role-count="COUNSELLOR">{{ $counsellors->count() }}</span> {{ $counsellors->count() === 1 ? 'user' : 'users' }}</small>
                        <p>Student desk by default (7 screens). Grant extra college screens as needed.</p>
                        <em>7 default permissions</em>
                    </div>
                </a>
            </section>

            <section class="acc-card" id="acc-rules">
                <div class="acc-card-h tight"><h2>Role Rules</h2></div>
                <ul class="acc-rules">
                    <li>New logins are Pending — Team must approve before access can be edited.</li>
                    <li>Counsellor login must have a counsellor profile.</li>
                    <li>Last Admin cannot be changed to Counsellor (at least 1 admin required).</li>
                    <li>Access page (<code>admin.permissions</code>) is always Admin only.</li>
                </ul>
            </section>

            <section class="acc-card">
                <div class="acc-card-h tight">
                    <h2>Screens always visible</h2>
                    <p>These are not part of the 16 permissions and will be visible to both Admin and Counsellor after login.</p>
                </div>
                <ul class="acc-always">
                    @foreach ($alwaysVisible as [$label, $href])
                        <li>
                            <span>{{ $label }}</span>
                            <code>{{ $href }}</code>
                            <em>Visible</em>
                        </li>
                    @endforeach
                </ul>
            </section>
        </aside>
    </div>

    {{-- ═══ Edit drawer ═══ --}}
    <div class="acc-overlay" id="acc-drawer-overlay" hidden></div>
    <aside class="acc-drawer" id="acc-drawer" role="dialog" aria-modal="true" aria-labelledby="acc-drawer-title" hidden>
        <header class="acc-drawer-h">
            <i class="perm-avatar" id="acc-drawer-avatar">?</i>
            <div>
                <h2 id="acc-drawer-title">Edit access</h2>
                <p id="acc-drawer-sub"></p>
            </div>
            <button type="button" class="acc-x" id="acc-drawer-close" aria-label="Close">✕</button>
        </header>
        <div class="acc-warn" id="acc-drawer-warn" hidden>
            <p><strong>Unsaved changes.</strong> Discard them and close?</p>
            <span>
                <button type="button" class="know-ghost" data-drawer-keep>Keep editing</button>
                <button type="button" class="know-ghost danger" data-drawer-discard>Discard</button>
            </span>
        </div>
        <p class="acc-form-error" id="acc-drawer-error" role="alert" hidden></p>
        <div class="acc-drawer-body">
            <div class="acc-drawer-slot" id="acc-drawer-slot"></div>
            <aside class="acc-preview" aria-label="Screen preview">
                <h3>Screen preview</h3>
                <p>After login, this person sees:</p>
                <ul class="acc-preview-list">
                    <li class="on pinned"><span>Home</span><code>/</code></li>
                    <li class="on pinned"><span>Live floor</span><code>/live</code></li>
                    @foreach ($catalog as $group => $items)
                        <li class="acc-preview-group">{{ $group }}</li>
                        @foreach ($items as $key => [$label])
                            <li data-preview-key="{{ $key }}" class="{{ in_array($key, $locked, true) ? 'locked-item' : '' }}"><span>{{ $label }}</span><code>{{ $key }}</code></li>
                        @endforeach
                    @endforeach
                </ul>
            </aside>
        </div>
        <footer class="acc-drawer-f">
            <div class="acc-drawer-summary">
                <b data-form-summary>—</b>
                <small data-form-diff>No changes yet</small>
            </div>
            <span class="acc-drawer-acts">
                <button type="button" class="know-ghost" data-drawer-cancel>Cancel</button>
                <button type="button" class="know-add" id="acc-drawer-save" disabled>Save access</button>
            </span>
        </footer>
    </aside>

    {{-- ═══ New user modal ═══ --}}
    <div class="acc-overlay" id="acc-modal-overlay" hidden></div>
    <div class="acc-modal" id="acc-modal" role="dialog" aria-modal="true" aria-labelledby="acc-modal-title" hidden>
        <header class="acc-drawer-h">
            <div>
                <h2 id="acc-modal-title">New user</h2>
                <p>One login, one role, screens included.</p>
            </div>
            <button type="button" class="acc-x" id="acc-modal-close" aria-label="Close">✕</button>
        </header>
        <p class="acc-form-error" id="acc-modal-error" role="alert" hidden></p>
        <div class="acc-drawer-body">
            <div class="acc-drawer-slot" id="acc-modal-slot"></div>
            <aside class="acc-preview" aria-label="Screen preview">
                <h3>Screen preview</h3>
                <p>After login, this user sees:</p>
                <ul class="acc-preview-list">
                    <li class="on pinned"><span>Home</span><code>/</code></li>
                    <li class="on pinned"><span>Live floor</span><code>/live</code></li>
                    @foreach ($catalog as $group => $items)
                        <li class="acc-preview-group">{{ $group }}</li>
                        @foreach ($items as $key => [$label])
                            <li data-preview-key="{{ $key }}" class="{{ in_array($key, $locked, true) ? 'locked-item' : '' }}"><span>{{ $label }}</span><code>{{ $key }}</code></li>
                        @endforeach
                    @endforeach
                </ul>
            </aside>
        </div>
        <footer class="acc-drawer-f">
            <div class="acc-drawer-summary">
                <b data-form-summary>—</b>
                <small data-form-diff></small>
            </div>
            <span class="acc-drawer-acts">
                <button type="button" class="know-ghost" data-modal-cancel>Cancel</button>
                <button type="submit" class="know-add" id="acc-modal-create" form="acc-new-form">Create user</button>
            </span>
        </footer>
    </div>
    <noscript><style>.acc-drawer,.acc-modal,.acc-overlay{display:none!important}</style></noscript>
</div>
@endsection
@section('scripts')
<script>
(function () {
    var board = document.getElementById('acc-board');
    if (!board) return;
    board.classList.add('js-on');
    var ALL_KEYS = @json($allKeys);
    var DEFAULT_KEYS = @json($counsellorDefaults);
    var LOCKED_KEYS = @json($locked);
    var LABELS = @json($permLabels);
    var EDIT_ID = @json($editId);
    var reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    function $(s, r) { return (r || document).querySelector(s); }
    function $$(s, r) { return Array.from((r || document).querySelectorAll(s)); }
    function esc(v) {
        return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) {
            return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;'}[c];
        });
    }
    function toast(msg, kind) {
        if (window.xToast) { window.xToast(msg, kind || 'ok'); }
    }
    function setUrl(params) {
        var url = new URL(window.location.href);
        Object.keys(params).forEach(function (k) {
            if (params[k] === '' || params[k] == null) { url.searchParams.delete(k); }
            else { url.searchParams.set(k, params[k]); }
        });
        window.history.replaceState(null, '', url.toString());
    }

    /* ── Count-up ── */
    $$('[data-count]', board).forEach(function (el) {
        var target = parseInt(el.getAttribute('data-count'), 10) || 0;
        if (reduced || target === 0) { el.textContent = target; return; }
        var start = null;
        function step(ts) {
            if (!start) start = ts;
            var p = Math.min(1, (ts - start) / 750);
            el.textContent = Math.round(target * (1 - Math.pow(1 - p, 3)));
            if (p < 1) requestAnimationFrame(step);
        }
        requestAnimationFrame(step);
    });

    /* ── Tabs (no reload) ── */
    var tabLinks = $$('[data-tab-link]', board);
    function activateTab(name, focusPanel) {
        var valid = ['catalog', 'users', 'pending', 'log'];
        if (valid.indexOf(name) < 0) name = 'catalog';
        tabLinks.forEach(function (a) {
            var on = a.getAttribute('data-tab-link') === name;
            a.classList.toggle('on', on);
            a.setAttribute('aria-selected', on ? 'true' : 'false');
        });
        $$('[data-tab-panel]', board).forEach(function (p) {
            var key = p.getAttribute('data-tab-panel');
            var on = key === name || (name === 'users' && key === 'users-list');
            p.hidden = !on;
            if (on) {
                p.classList.remove('panel-in'); void p.offsetWidth; p.classList.add('panel-in');
                if (focusPanel) { var h = $('h2', p); if (h) { h.setAttribute('tabindex', '-1'); h.focus({preventScroll: true}); } }
            }
        });
        setUrl({tab: name, edit: name === 'users' ? EDIT_ID_FROM_URL() : ''});
    }
    function EDIT_ID_FROM_URL() {
        var ed = new URL(window.location.href).searchParams.get('edit');
        return ed && drawerForm && drawerForm.getAttribute('data-user-id') === ed ? ed : '';
    }
    tabLinks.forEach(function (a) {
        a.addEventListener('click', function (e) {
            e.preventDefault();
            activateTab(a.getAttribute('data-tab-link'));
        });
    });
    document.addEventListener('click', function (e) {
        var go = e.target.closest('[data-goto-tab]');
        if (go) {
            e.preventDefault();
            EDIT_ID = '';
            activateTab(go.getAttribute('data-goto-tab'));
            return;
        }
        var roleLink = e.target.closest('[data-role-filter-link]');
        if (roleLink) {
            e.preventDefault();
            activateTab('users');
            setUserChip(roleLink.getAttribute('data-role-filter-link'));
            setUrl({tab: 'users', role: roleLink.getAttribute('data-role-filter-link')});
        }
    });

    /* ── Catalog: search / filter / preview / accordion ── */
    var catSearch = $('#acc-q'), catMod = $('#acc-mod'), catNone = $('#acc-none'), catShowing = $('#acc-showing');
    var catState = {chip: 'all', preview: 'COUNSELLOR'};
    var catRows = $$('.acc-tr[data-hay]', board);
    function applyCatalog() {
        if (!catSearch) return;
        var q = catSearch.value.trim().toLowerCase();
        var group = catMod ? catMod.value : '';
        var visible = 0;
        catRows.forEach(function (row) {
            var okQ = !q || (row.getAttribute('data-hay') || '').indexOf(q) > -1;
            var okG = !group || row.getAttribute('data-mod') === group;
            var okC = catState.chip === 'all'
                || (catState.chip === 'default-on' && row.getAttribute('data-on-default') === '1')
                || (catState.chip === 'default-off' && row.getAttribute('data-on-default') === '0' && row.getAttribute('data-locked') !== '1')
                || (catState.chip === 'locked' && row.getAttribute('data-locked') === '1');
            var on = okQ && okG && okC;
            row.hidden = !on;
            if (on) visible++;
        });
        $$('.acc-mod', board).forEach(function (block) {
            var any = $$('.acc-tr', block).some(function (r) { return !r.hidden; });
            block.hidden = !any;
        });
        if (catNone) catNone.hidden = visible > 0;
        if (catShowing) catShowing.textContent = 'Showing ' + visible + ' of ' + ALL_KEYS.length;
    }
    if (catSearch) catSearch.addEventListener('input', applyCatalog);
    if (catMod) catMod.addEventListener('change', applyCatalog);
    $$('[data-cat-chip]', board).forEach(function (chip) {
        chip.addEventListener('click', function () {
            catState.chip = chip.getAttribute('data-cat-chip');
            $$('[data-cat-chip]', board).forEach(function (c) { c.classList.toggle('on', c === chip); });
            applyCatalog();
        });
    });
    function clearCatalog() {
        if (catSearch) catSearch.value = '';
        if (catMod) catMod.value = '';
        catState.chip = 'all';
        $$('[data-cat-chip]', board).forEach(function (c) { c.classList.toggle('on', c.getAttribute('data-cat-chip') === 'all'); });
        applyCatalog();
        if (catSearch) catSearch.focus();
    }
    var clearCatBtn = $('[data-clear-cat]', board);
    if (clearCatBtn) clearCatBtn.addEventListener('click', clearCatalog);
    $$('[data-preview-role]', board).forEach(function (btn) {
        btn.addEventListener('click', function () {
            catState.preview = btn.getAttribute('data-preview-role');
            $$('[data-preview-role]', board).forEach(function (b) {
                var on = b === btn;
                b.classList.toggle('on', on);
                b.setAttribute('aria-pressed', on ? 'true' : 'false');
            });
            var scope = $('[data-preview-scope]', board);
            if (scope) scope.setAttribute('data-preview', catState.preview);
            var line = $('[data-preview-line]', board);
            if (line) {
                line.innerHTML = catState.preview === 'ADMIN'
                    ? 'Admin opens <b>all 16 screens</b> — including Access itself.'
                    : 'Counsellor starts with <b>7 student-desk screens</b> — college &amp; setup screens stay off until granted.';
            }
        });
    });
    document.addEventListener('click', function (e) {
        var toggle = e.target.closest('[data-mod-toggle]');
        if (toggle) {
            var block = toggle.closest('.acc-mod');
            var body = $('.acc-mod-body', block);
            var closed = block.classList.toggle('closed');
            toggle.setAttribute('aria-expanded', closed ? 'false' : 'true');
            if (body) body.hidden = closed;
            return;
        }
        var code = e.target.closest('.acc-tr code');
        if (code && navigator.clipboard) {
            navigator.clipboard.writeText(code.textContent.trim()).then(function () { toast('Copied: ' + code.textContent.trim()); });
        }
    });
    document.addEventListener('keydown', function (e) {
        if (e.key !== '/') return;
        var t = e.target;
        if (t && /^(INPUT|TEXTAREA|SELECT)$/.test(t.tagName)) return;
        var panel = $('[data-tab-panel="catalog"]', board);
        if (panel && !panel.hidden && catSearch) { e.preventDefault(); catSearch.focus(); }
    });

    /* ── Users: search + filter ── */
    var userQ = $('#acc-user-q');
    var userChip = 'all';
    function applyUsers() {
        var q = userQ ? userQ.value.trim().toLowerCase() : '';
        var visible = 0;
        $$('[data-user-row]', board).forEach(function (row) {
            var okQ = !q || (row.getAttribute('data-hay') || '').indexOf(q) > -1;
            var okC = userChip === 'all'
                || (userChip === 'pending' && row.getAttribute('data-approved') === '0')
                || (userChip !== 'pending' && row.getAttribute('data-role') === userChip);
            var on = okQ && okC;
            row.hidden = !on;
            if (on) visible++;
        });
        var none = $('#acc-users-none');
        if (none) none.hidden = visible > 0;
    }
    function setUserChip(name) {
        userChip = name;
        $$('[data-user-chip]', board).forEach(function (c) { c.classList.toggle('on', c.getAttribute('data-user-chip') === name); });
        applyUsers();
    }
    if (userQ) userQ.addEventListener('input', applyUsers);
    $$('[data-user-chip]', board).forEach(function (c) {
        c.addEventListener('click', function () { setUserChip(c.getAttribute('data-user-chip')); setUrl({role: c.getAttribute('data-user-chip') === 'all' ? '' : c.getAttribute('data-user-chip')}); });
    });
    var clearUsersBtn = $('[data-clear-users]', board);
    if (clearUsersBtn) clearUsersBtn.addEventListener('click', function () {
        if (userQ) userQ.value = '';
        setUserChip('all');
    });

    /* ── Form state helpers (drawer + modal share these) ── */
    function formRole(form) {
        var r = $('input[name="role"]:checked', form);
        return r ? r.value : 'COUNSELLOR';
    }
    function boxes(form) { return $$('[data-perm-box]', form); }
    function selectedKeys(form) {
        if (formRole(form) === 'ADMIN') return new Set(ALL_KEYS);
        var s = new Set();
        boxes(form).forEach(function (b) { if (b.checked && LOCKED_KEYS.indexOf(b.value) < 0) s.add(b.value); });
        return s;
    }
    function captureState(form) {
        var checks = {};
        boxes(form).forEach(function (b) { checks[b.value] = b.checked; });
        return {role: formRole(form), checks: checks};
    }
    function restoreState(form, snap) {
        $$('input[name="role"]', form).forEach(function (r) { r.checked = r.value === snap.role; });
        boxes(form).forEach(function (b) { if (b.value in snap.checks) b.checked = snap.checks[b.value]; });
        syncForm(form);
    }
    function stateEquals(a, b) { return JSON.stringify(a) === JSON.stringify(b); }
    function isLockedBox(box) {
        var label = box.closest('label');
        return LOCKED_KEYS.indexOf(box.value) > -1 || (label && label.classList.contains('is-lock'));
    }
    function syncForm(form) {
        var admin = formRole(form) === 'ADMIN';
        boxes(form).forEach(function (box) {
            var locked = isLockedBox(box);
            box.disabled = admin || locked;
            if (admin && !locked) box.checked = true;
            if (locked) box.checked = false;
        });
        $$('[data-mod-act]', form).forEach(function (b) { b.disabled = admin; });
        $$('[data-admin-note]', form).forEach(function (n) { n.hidden = !admin; });
        $$('[data-new-phone]', form).forEach(function (n) { n.hidden = admin; });
        updateFormUI(form);
    }
    function dialogOf(form) {
        return form.closest('.acc-drawer, .acc-modal') || board;
    }
    function updateFormUI(form) {
        var scope = dialogOf(form);
        var sel = selectedKeys(form);
        var admin = formRole(form) === 'ADMIN';
        var extras = Array.from(sel).filter(function (k) { return DEFAULT_KEYS.indexOf(k) < 0 && LOCKED_KEYS.indexOf(k) < 0; });
        var summaryEl = $('[data-form-summary]', scope);
        if (summaryEl) {
            summaryEl.textContent = admin
                ? 'Admin · all ' + ALL_KEYS.length + ' screens'
                : sel.size + ' of ' + ALL_KEYS.length + ' selected' + (extras.length ? ' · ' + extras.length + ' extra' : ' · counsellor default');
        }
        $$('[data-preview-key]', scope).forEach(function (li) {
            li.classList.toggle('on', admin || sel.has(li.getAttribute('data-preview-key')));
        });
        var snap = form._accSnap;
        var diffEl = $('[data-form-diff]', scope);
        var saveBtn = scope.id === 'acc-drawer' ? $('#acc-drawer-save') : null;
        if (snap && scope.id === 'acc-drawer') {
            var cur = captureState(form);
            var dirty = !stateEquals(cur, snap);
            if (saveBtn) saveBtn.disabled = !dirty;
            if (diffEl) {
                if (!dirty) { diffEl.textContent = 'No changes yet'; }
                else {
                    var oldSel = snap.role === 'ADMIN' ? new Set(ALL_KEYS) : new Set(Object.keys(snap.checks).filter(function (k) { return snap.checks[k] && LOCKED_KEYS.indexOf(k) < 0; }));
                    var added = Array.from(sel).filter(function (k) { return !oldSel.has(k); }).map(function (k) { return LABELS[k] || k; });
                    var removed = Array.from(oldSel).filter(function (k) { return !sel.has(k); }).map(function (k) { return LABELS[k] || k; });
                    var parts = [];
                    if (snap.role !== formRole(form)) parts.push('Role: ' + snap.role + ' → ' + formRole(form));
                    if (added.length) parts.push('+' + added.slice(0, 3).join(', ') + (added.length > 3 ? '…' : ''));
                    if (removed.length) parts.push('−' + removed.slice(0, 3).join(', ') + (removed.length > 3 ? '…' : ''));
                    diffEl.textContent = parts.join('  ·  ') || 'Changes made';
                }
            }
        }
    }
    document.addEventListener('change', function (e) {
        var form = e.target.closest ? e.target.closest('form[data-role-form], form[data-new-user]') : null;
        if (!form) return;
        if (e.target.matches('[data-role-radio]')) {
            if (e.target.value === 'COUNSELLOR' && form._accMode === 'edit') {
                boxes(form).forEach(function (b) {
                    if (!isLockedBox(b)) b.checked = b.getAttribute('data-default') === '1';
                });
            }
            syncForm(form);
        } else if (e.target.matches('[data-perm-box]')) {
            updateFormUI(form);
        }
    });
    document.addEventListener('click', function (e) {
        var act = e.target.closest('[data-mod-act]');
        if (!act || act.disabled) return;
        var fs = act.closest('fieldset');
        var form = act.closest('form');
        var mode = act.getAttribute('data-mod-act');
        $$('[data-perm-box]', fs).forEach(function (b) {
            if (isLockedBox(b)) return;
            if (mode === 'all') b.checked = true;
            else if (mode === 'none') b.checked = false;
            else b.checked = b.getAttribute('data-default') === '1';
        });
        if (form) updateFormUI(form);
    });

    /* ── AJAX helper ── */
    function formError(form, msg) {
        var scope = dialogOf(form);
        var box = $('.acc-form-error', scope);
        if (box) { box.textContent = msg; box.hidden = !msg; }
        if (msg) toast(msg, 'err');
    }
    function errorMessage(data, fallback) {
        if (data && data.errors) {
            var first = Object.values(data.errors)[0];
            if (first && first[0]) return first[0];
        }
        return (data && data.message) || fallback;
    }
    function postForm(form) {
        return fetch(form.action, {
            method: 'POST',
            headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'},
            body: new FormData(form),
            credentials: 'same-origin'
        }).then(function (res) {
            return res.json().catch(function () { return {}; }).then(function (data) {
                if (!res.ok) {
                    var err = new Error(errorMessage(data, 'Something went wrong. Please try again.'));
                    err.data = data;
                    throw err;
                }
                return data;
            });
        });
    }
    function setBusy(btn, busy,label) {
        if (!btn) return;
        if (busy) { btn._accLabel = btn.textContent; btn.disabled = true; btn.textContent = label || 'Saving…'; }
        else { btn.disabled = false; btn.textContent = btn._accLabel || btn.textContent; }
    }

    /* ── Counts ── */
    var totalUsers = parseInt(($('[data-total-count]', board) || {}).textContent, 10) || 0;
    var pendingUsers = parseInt(($('[data-pending-count]', board) || {}).textContent, 10) || 0;
    function renderCounts() {
        $$('[data-total-count]', board).forEach(function (el) { el.textContent = totalUsers; });
        $$('[data-pending-count]', board).forEach(function (el) { el.textContent = pendingUsers; });
        var badge = $('[data-pending-badge]', board);
        if (badge) { badge.textContent = pendingUsers; badge.hidden = pendingUsers === 0; }
        var line = $('[data-pending-line]', board);
        if (line) line.textContent = totalUsers + (totalUsers === 1 ? ' person' : ' people') + ' · ' + pendingUsers + ' waiting';
    }
    function bumpRoleCount(role, delta) {
        var el = $('[data-role-count="' + role + '"]', board);
        if (el) el.textContent = Math.max(0, (parseInt(el.textContent, 10) || 0) + delta);
    }

    /* ── Build edit form for AJAX-created / newly-approved users ── */
    function buildEditForm(user) {
        var src = $('form[data-new-user]', board);
        var form = document.createElement('form');
        form.className = 'perm-edit';
        form.id = 'perm-form-' + user.id;
        form.method = 'post';
        form.action = '/admin/permissions/' + user.id;
        form.setAttribute('data-role-form', '');
        form.setAttribute('data-user-id', user.id);
        form._accMode = 'edit';
        var token = src ? $('input[name="_token"]', src) : null;
        if (token) form.appendChild(token.cloneNode());
        var top = document.createElement('div');
        top.className = 'perm-edit-top';
        top.innerHTML =
            '<div class="acc-role-seg" role="radiogroup" aria-label="Role">' +
            '<label class="acc-role-opt"><input type="radio" name="role" value="ADMIN" data-role-radio' + (user.role === 'ADMIN' ? ' checked' : '') + '><span><strong>Admin</strong><small>All ' + ALL_KEYS.length + ' screens</small></span></label>' +
            '<label class="acc-role-opt"><input type="radio" name="role" value="COUNSELLOR" data-role-radio' + (user.role === 'COUNSELLOR' ? ' checked' : '') + (user.hasCounsellor ? '' : ' disabled') + '><span><strong>Counsellor</strong><small>Student desk</small></span></label>' +
            '</div>' +
            (user.hasCounsellor ? '' : '<p class="muted">This login has no counsellor profile, so it must stay an admin.</p>') +
            '<p class="acc-new-note" data-admin-note' + (user.role === 'ADMIN' ? '' : ' hidden') + '>Admin opens every screen — permission boxes are locked on.</p>' +
            '<button class="know-add acc-inline-save" type="submit">Save access</button>';
        form.appendChild(top);
        if (src) {
            $$('fieldset', src).forEach(function (fs) {
                var clone = fs.cloneNode(true);
                $$('[data-perm-box]', clone).forEach(function (box) {
                    box.removeAttribute('data-new-box');
                    var locked = LOCKED_KEYS.indexOf(box.value) > -1;
                    box.checked = !locked && user.keys.indexOf(box.value) > -1;
                    box.disabled = locked || user.role === 'ADMIN';
                });
                form.appendChild(clone);
            });
        }
        form._accMode = 'edit';
        return form;
    }
    function updateUserRow(user) {
        var row = $('[data-user-row="' + user.id + '"]', board);
        if (!row) return null;
        row.setAttribute('data-role', user.role);
        row.setAttribute('data-approved', user.approved ? '1' : '0');
        row.setAttribute('data-hay', (user.name + ' ' + user.email + ' ' + user.role).toLowerCase());
        var badge = $('[data-user-badge]', row);
        if (badge) { badge.textContent = user.roleLabel; badge.className = 'perm-badge ' + (user.role === 'ADMIN' ? 'admin' : 'counsellor'); }
        var summary = $('[data-user-summary]', row);
        if (summary) { summary.textContent = user.summary; summary.title = user.summary; }
        return row;
    }
    function insertUserRow(user) {
        var slot = $('#acc-people');
        if (!slot) return null;
        var row = document.createElement('article');
        row.className = 'px-person acc-new-row';
        row.id = 'edit-' + user.id;
        row.setAttribute('data-user-row', user.id);
        row.setAttribute('data-role', user.role);
        row.setAttribute('data-approved', user.approved ? '1' : '0');
        row.setAttribute('data-hay', (user.name + ' ' + user.email + ' ' + user.role).toLowerCase());
        row.innerHTML =
            '<div class="px-who"><i class="perm-avatar ' + (user.role === 'ADMIN' ? '' : 'counsellor') + '">' + esc(user.initials) + '</i>' +
            '<div><strong>' + esc(user.name) + '</strong><small>' + esc(user.email) + '</small></div></div>' +
            '<span class="perm-badge ' + (user.role === 'ADMIN' ? 'admin' : 'counsellor') + '" data-user-badge>' + esc(user.roleLabel) + '</span>' +
            '<span class="px-pill on" data-user-pill>Approved</span>' +
            '<p data-user-summary title="' + esc(user.summary) + '">' + esc(user.summary) + '</p>' +
            '<span class="acc-edit-slot" data-edit-slot><a class="px-edit" href="/admin/permissions?tab=users&amp;edit=' + esc(user.id) + '#edit-' + esc(user.id) + '" data-open-edit="' + esc(user.id) + '">Edit</a></span>' +
            '<div class="perm-edit-row" data-form-home></div>';
        var home = $('[data-form-home]', row);
        if (home) home.appendChild(buildEditForm(user));
        slot.insertBefore(row, slot.firstChild);
        return row;
    }

    /* ── Drawer ── */
    var drawer = $('#acc-drawer'), drawerOverlay = $('#acc-drawer-overlay'), drawerSlot = $('#acc-drawer-slot');
    var drawerForm = null, drawerSaved = false;
    function openDrawer(userId, trigger) {
        var mNow = $('#acc-modal'), moNow = $('#acc-modal-overlay');
        if (mNow && !mNow.hidden) {
            closeModal();
            mNow.hidden = true;
            if (moNow) moNow.hidden = true;
        }
        var row = $('[data-user-row="' + userId + '"]', board);
        if (!row) return;
        var form = $('form[data-role-form]', row);
        if (!form) { window.location.href = '/admin/permissions?tab=users&edit=' + encodeURIComponent(userId); return; }
        form._accMode = 'edit';
        drawerForm = form;
        drawerSaved = false;
        form._accHome = form.parentNode;
        form._accNext = form.nextSibling;
        form._accSnap = captureState(form);
        drawerSlot.appendChild(form);
        var nameEl = $('.px-who strong', row), emailEl = $('.px-who small', row);
        $('#acc-drawer-title').textContent = nameEl ? nameEl.textContent : 'Edit access';
        $('#acc-drawer-sub').textContent = emailEl ? emailEl.textContent : '';
        $('#acc-drawer-avatar').textContent = ($('#acc-drawer-avatar') && $('.perm-avatar', row)) ? $('.perm-avatar', row).textContent : '?';
        $('#acc-drawer-warn').hidden = true;
        formError(form, '');
        syncForm(form);
        drawer.hidden = false; drawerOverlay.hidden = false;
        requestAnimationFrame(function () { drawer.classList.add('open'); drawerOverlay.classList.add('open'); });
        document.body.classList.add('acc-locked');
        setUrl({tab: 'users', edit: userId, role: ''});
        EDIT_ID = userId;
        var closeBtn = $('#acc-drawer-close');
        if (closeBtn) closeBtn.focus();
        void trigger;
    }
    function closeDrawer(restore) {
        if (!drawerForm) return;
        if (restore && !drawerSaved) restoreState(drawerForm, drawerForm._accSnap);
        var form = drawerForm;
        if (form._accHome) {
            form._accHome.insertBefore(form, form._accNext || null);
            form._accHome.classList.remove('open');
            var ownerRow = form._accHome.closest('.px-person');
            if (ownerRow) ownerRow.classList.remove('editing');
        }
        drawerForm = null;
        drawer.classList.remove('open'); drawerOverlay.classList.remove('open');
        document.body.classList.remove('acc-locked');
        setTimeout(function () { drawer.hidden = true; drawerOverlay.hidden = true; }, reduced ? 0 : 260);
        setUrl({tab: 'users', edit: ''});
        EDIT_ID = '';
    }
    function requestCloseDrawer() {
        if (!drawerForm) return;
        if (drawerForm._accSnap && !stateEquals(captureState(drawerForm), drawerForm._accSnap)) {
            $('#acc-drawer-warn').hidden = false;
        } else {
            closeDrawer(true);
        }
    }
    document.addEventListener('click', function (e) {
        var opener = e.target.closest('[data-open-edit]');
        if (opener) {
            e.preventDefault();
            activateTab('users');
            openDrawer(opener.getAttribute('data-open-edit'), opener);
            return;
        }
        if (e.target === drawerOverlay) { requestCloseDrawer(); return; }
        if (e.target.closest('#acc-drawer-close') || e.target.closest('[data-drawer-cancel]')) { requestCloseDrawer(); return; }
        if (e.target.closest('[data-drawer-keep]')) { $('#acc-drawer-warn').hidden = true; return; }
        if (e.target.closest('[data-drawer-discard]')) { closeDrawer(true); return; }
        if (e.target.closest('#acc-drawer-save')) {
            if (drawerForm) drawerForm.requestSubmit();
        }
    });

    /* ── New-user modal ── */
    var modal = $('#acc-modal'), modalOverlay = $('#acc-modal-overlay'), modalSlot = $('#acc-modal-slot');
    var newForm = $('form[data-new-user]', board);
    if (newForm) newForm._accMode = 'new';
    function openModal(trigger) {
        if (drawer && !drawer.hidden && drawerForm) {
            closeDrawer(true);
            drawer.hidden = true;
            drawerOverlay.hidden = true;
        }
        var form = $('form[data-new-user]', board) || newForm;
        if (!form) return;
        form._accMode = 'new';
        form._accHome = form.parentNode;
        modalSlot.appendChild(form);
        formError(form, '');
        syncForm(form);
        modal.hidden = false; modalOverlay.hidden = false;
        requestAnimationFrame(function () { modal.classList.add('open'); modalOverlay.classList.add('open'); });
        document.body.classList.add('acc-locked');
        var first = $('input[name="name"]', form);
        if (first) first.focus();
        void trigger;
    }
    function closeModal() {
        var form = $('form[data-new-user]', modal) || newForm;
        if (form && form._accHome) form._accHome.appendChild(form);
        modal.classList.remove('open'); modalOverlay.classList.remove('open');
        document.body.classList.remove('acc-locked');
        setTimeout(function () { modal.hidden = true; modalOverlay.hidden = true; }, reduced ? 0 : 260);
    }
    document.addEventListener('click', function (e) {
        var opener = e.target.closest('[data-open-new]');
        if (opener) {
            e.preventDefault();
            openModal(opener);
            return;
        }
        if (e.target === modalOverlay || e.target.closest('#acc-modal-close') || e.target.closest('[data-modal-cancel]')) {
            if (!modal.hidden) closeModal();
        }
    });
    document.addEventListener('keydown', function (e) {
        if (e.key !== 'Escape') return;
        if (modal && !modal.hidden) closeModal();
        else if (drawer && !drawer.hidden) requestCloseDrawer();
    });

    /* ── Confirm-once (decline) ── */
    document.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-confirm-once]');
        if (!btn) return;
        if (!btn._armed) {
            e.preventDefault();
            btn._armed = true;
            btn._orig = btn.textContent;
            btn.textContent = btn.getAttribute('data-confirm-text') || 'Confirm?';
            btn.classList.add('danger-armed');
            setTimeout(function () {
                btn._armed = false;
                btn.textContent = btn._orig || 'Decline';
                btn.classList.remove('danger-armed');
            }, 3500);
        }
    });

    /* ── Submit handling (delegated, AJAX with form fallback) ── */
    document.addEventListener('submit', function (e) {
        var form = e.target;
        if (!form || !form.getAttribute) return;
        if (form.matches('[data-role-form]')) {
            e.preventDefault();
            if (!window.fetch) { form.submit(); return; }
            var saveBtn = $('#acc-drawer-save');
            var inlineBtn = $('.acc-inline-save', form.closest('.acc-drawer, .acc-modal') ? form : board) || $('button[type="submit"]', form);
            var oldRole = formRole(form);
            setBusy(saveBtn, true, 'Saving…');
            formError(form, '');
            postForm(form).then(function (data) {
                if (!data.user) throw new Error('Saved, but the server reply was incomplete.');
                toast(data.message || 'Access saved.');
                var prevRole = (drawerForm === form) ? (form._accSnap ? form._accSnap.role : oldRole) : oldRole;
                form._accSnap = captureState(form);
                form._accMode = 'edit';
                syncForm(form);
                var row = updateUserRow(data.user);
                if (row && prevRole !== data.user.role) {
                    bumpRoleCount(prevRole, -1);
                    bumpRoleCount(data.user.role, 1);
                }
                if (drawerForm === form) {
                    drawerSaved = true;
                    closeDrawer(false);
                }
            }).catch(function (err) {
                formError(form, err.message);
            }).finally(function () {
                setBusy(saveBtn, false);
                if (inlineBtn) { inlineBtn.disabled = false; }
            });
            return;
        }
        if (form.matches('[data-new-user]')) {
            e.preventDefault();
            if (!window.fetch) { form.submit(); return; }
            var createBtn = $('#acc-modal-create');
            setBusy(createBtn, true, 'Creating…');
            formError(form, '');
            postForm(form).then(function (data) {
                if (!data.user) throw new Error('Created, but the server reply was incomplete.');
                toast(data.message || 'User created.');
                closeModal();
                form.reset();
                var counsellorRadio = $('input[name="role"][value="COUNSELLOR"]', form);
                if (counsellorRadio) counsellorRadio.checked = true;
                syncForm(form);
                var row = insertUserRow(data.user);
                totalUsers++; renderCounts();
                bumpRoleCount(data.user.role, 1);
                if (userQ) userQ.value = '';
                setUserChip('all');
                activateTab('users');
                if (row) {
                    row.scrollIntoView({behavior: reduced ? 'auto' : 'smooth', block: 'center'});
                    setTimeout(function () { openDrawer(data.user.id, row); }, reduced ? 0 : 350);
                }
            }).catch(function (err) {
                formError(form, err.message);
            }).finally(function () { setBusy(createBtn, false); });
            return;
        }
        if (form.matches('[data-ajax-form]')) {
            e.preventDefault();
            if (!window.fetch) { form.submit(); return; }
            var kind = form.getAttribute('data-ajax-form');
            var card = form.closest('[data-pending-row]');
            var uid = card ? card.getAttribute('data-pending-row') : '';
            var btn = $('button[type="submit"]', form);
            setBusy(btn, true, kind === 'approve' ? 'Approving…' : 'Declining…');
            postForm(form).then(function (data) {
                toast(data.message || 'Done.');
                if (card) {
                    card.classList.add('leaving');
                    setTimeout(function () { card.remove(); }, reduced ? 0 : 240);
                }
                pendingUsers = Math.max(0, pendingUsers - 1);
                var empty = $('#acc-pending-empty');
                if (pendingUsers === 0 && !empty) {
                    var wrap = $('#acc-pending-list');
                    if (wrap) {
                        var div = document.createElement('div');
                        div.className = 'rem-empty';
                        div.id = 'acc-pending-empty';
                        div.innerHTML = '<strong>No one is waiting</strong><p>New counsellor sign-ups will appear here until you approve them.</p>';
                        wrap.appendChild(div);
                    }
                }
                if (empty) empty.hidden = false;
                if (kind === 'approve' && data.user) {
                    pendingUsers = pendingUsers; // already decremented above
                    var row2 = updateUserRow(data.user);
                    if (row2) {
                        var pill = $('[data-user-pill]', row2);
                        if (pill) { pill.className = 'px-pill on'; pill.textContent = 'Approved'; }
                        var slot2 = $('[data-edit-slot]', row2);
                        if (slot2 && !slot2.querySelector('[data-open-edit]')) {
                            slot2.innerHTML = '<a class="px-edit" href="/admin/permissions?tab=users&amp;edit=' + esc(data.user.id) + '#edit-' + esc(data.user.id) + '" data-open-edit="' + esc(data.user.id) + '">Edit</a>';
                        }
                        var home2 = $('[data-form-home]', row2);
                        if (home2 && !home2.querySelector('form[data-role-form]')) home2.appendChild(buildEditForm(data.user));
                    }
                    bumpRoleCount(data.user.role, 1);
                }
                if (kind === 'decline') {
                    var row3 = $('[data-user-row="' + uid + '"]', board);
                    if (row3) row3.remove();
                    totalUsers = Math.max(0, totalUsers - 1);
                }
                renderCounts();
                applyUsers();
            }).catch(function (err) {
                formError(form, err.message);
            }).finally(function () { setBusy(btn, false); });
        }
    });

    /* ── Init ── */
    var roleParam = new URL(window.location.href).searchParams.get('role');
    if (roleParam && ['ADMIN', 'COUNSELLOR'].indexOf(roleParam) > -1) setUserChip(roleParam);
    // mark new-user form mode + initial sync for preview in modal (when opened)
    $$('form[data-role-form]', board).forEach(function (f) { f._accMode = 'edit'; });
    if (newForm) syncForm(newForm);
    if (drawer) {
        // keep footer save in sync even before first open
        var sb = $('#acc-drawer-save');
        if (sb) sb.disabled = true;
    }
    if (EDIT_ID && EDIT_ID !== '') {
        activateTab('users');
        // open after a tick so layout is ready
        setTimeout(function () { openDrawer(EDIT_ID, null); }, 60);
    }
    applyCatalog();
    applyUsers();
})();
</script>
@endsection
