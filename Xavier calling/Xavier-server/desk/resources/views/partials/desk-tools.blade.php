@php
    $deskUser = auth()->user();
    $deskAdmin = request()->attributes->get('deskAdmin');
    $canSwitch = $deskAdmin || ($deskUser->isAdmin() && $deskUser->approved);
    $staffAccounts = $canSwitch ? \App\Models\User::query()->where('approved', true)
        ->where('role', 'COUNSELLOR')->orderBy('name')->get(['id', 'name', 'email']) : collect();
    $deskInitials = collect(explode(' ', (string) $deskUser->name))->map(fn ($w) => mb_substr($w, 0, 1))->take(2)->implode('');
    $bellCount = isset($navBadges) ? ($navBadges['/employee/follow-ups'] ?? 0) : (isset($dash) ? ($dash['overdueCount'] ?? 0) : (isset($board) ? ($board['overdue'] ?? 0) : 0));
@endphp
<form class="x-search" method="get" action="/employee/leads" data-global-search>
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3-3"/></svg>
    <input name="q" value="{{ request('q') }}" placeholder="Search students" autocomplete="off" aria-label="Search students">
    <button type="submit">Search</button>
    <div class="x-search-pop" hidden></div>
</form>
<a class="x-icon-btn" href="/employee/follow-ups" title="Follow-ups">
    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M18 8A6 6 0 1 0 6 8c0 7-3 8-3 8h18s-3-1-3-8"/><path d="M13.7 21a2 2 0 0 1-3.4 0"/></svg>
    @if (($bellCount ?? 0) > 0)<b></b>@endif
</a>
<div class="x-profile">
    <button class="x-mini" type="button" aria-controls="desk-accounts" aria-expanded="false" aria-label="Account menu">{{ $deskInitials }}</button>
    <div class="x-profile-menu" id="desk-accounts" aria-label="Account options" role="region" hidden>
        <strong>{{ $deskUser->name }}</strong>
        <small>{{ $deskUser->email }}</small>
        <em>{{ $deskUser->isAdmin() ? 'Admin' : 'Counsellor' }} · Current account</em>
        @if ($deskAdmin)
            <form action="/account/return" method="post">
                @csrf
                <button type="submit" class="profile-return">← Back to Admin</button>
            </form>
        @endif
        @if ($canSwitch)
            <section class="profile-staff" aria-label="Staff accounts">
                <h3>Staff accounts <span>{{ $staffAccounts->count() }}</span></h3>
                @if ($staffAccounts->count() > 5)
                    <input type="search" placeholder="Find staff by name or email" aria-label="Find staff">
                @endif
                <div class="staff-list">
                    @foreach ($staffAccounts as $account)
                        <form method="post" action="/account/staff/{{ $account->id }}">
                            @csrf
                            <button type="submit" @disabled($account->id === $deskUser->id)>
                                <span class="staff-initial">{{ mb_strtoupper(mb_substr($account->name, 0, 1)) }}</span>
                                <span><b>{{ $account->name }}</b><small>{{ $account->email }}</small></span>
                                <span aria-hidden="true">{{ $account->id === $deskUser->id ? '✓' : '→' }}</span>
                            </button>
                        </form>
                    @endforeach
                    <small @if ($staffAccounts->isNotEmpty()) hidden @endif>No matching staff accounts</small>
                </div>
            </section>
        @endif
        <a href="/">Dashboard</a>
        <a href="/employee">Today’s work</a>
        @if ($deskUser->canAccess('admin.settings'))
            <a href="/admin/settings">College settings</a>
        @endif
        <form method="post" action="/logout">@csrf<button type="submit">Sign out</button></form>
    </div>
</div>
<script>
(() => {
  if (window.__deskTools) return;
  window.__deskTools = true;
  document.querySelectorAll('.x-profile').forEach((box) => {
    const button = box.querySelector('.x-mini');
    const menu = box.querySelector('.x-profile-menu');
    let timer;
    let pinned = false;
    const show = (visible) => {
      clearTimeout(timer);
      menu.hidden = !visible;
      button.setAttribute('aria-expanded', String(visible));
      if (!visible) pinned = false;
    };
    box.addEventListener('pointerenter', event => {
      if (event.pointerType === 'mouse') show(true);
    });
    box.addEventListener('pointerleave', event => {
      if (event.pointerType === 'mouse' && !pinned && !menu.contains(document.activeElement)) {
        timer = setTimeout(() => show(false), 240);
      }
    });
    button.addEventListener('click', () => {
      pinned = !pinned;
      show(pinned);
    });
    box.addEventListener('keydown', event => {
      if (event.key === 'Escape' && !menu.hidden) {
        show(false);
        button.focus();
      }
    });
    box.addEventListener('focusout', event => {
      if (event.relatedTarget && !box.contains(event.relatedTarget)) show(false);
    });
    document.addEventListener('click', event => {
      if (!box.contains(event.target)) show(false);
    });
    const filter = menu.querySelector('.profile-staff input[type=search]');
    filter?.addEventListener('input', () => {
      const term = filter.value.trim().toLowerCase();
      const rows = menu.querySelectorAll('.staff-list form');
      rows.forEach(row => { row.hidden = !row.textContent.toLowerCase().includes(term); });
      menu.querySelector('.staff-list > small').hidden = Array.from(rows).some(row => !row.hidden);
    });
  });
  document.querySelectorAll('[data-global-search]').forEach((form) => {
    const input = form.querySelector('input');
    const pop = form.querySelector('.x-search-pop');
    let timer;
    const paint = (leads) => {
      if (!leads.length) {
        pop.innerHTML = '<p>No matching students</p>';
      } else {
        const esc = (value) => String(value ?? '').replace(/[&<>"']/g, (ch) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch]));
        pop.innerHTML = leads.map((lead) => `<a href="${esc(lead.href)}"><strong>${esc(lead.name)}</strong><small>${esc(lead.phone)}${lead.city ? ' · ' + esc(lead.city) : ''}</small><em>${esc(lead.status)}</em></a>`).join('');
      }
      pop.hidden = false;
    };
    input.addEventListener('input', () => {
      clearTimeout(timer);
      const q = input.value.trim();
      if (q.length < 2) { pop.hidden = true; return; }
      timer = setTimeout(async () => {
        const response = await fetch('/search?q=' + encodeURIComponent(q), { headers: { Accept: 'application/json' } });
        if (!response.ok) return;
        const data = await response.json();
        paint(data.leads || []);
      }, 180);
    });
    form.addEventListener('submit', (event) => {
      if (input.value.trim().length < 2) event.preventDefault();
    });
  });
})();
</script>
