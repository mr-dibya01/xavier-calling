@extends('layouts.app')
@section('top')
    <button class="lead-tool" type="button" id="lead-import-open">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 16V4"/><path d="M7 9l5-5 5 5"/><path d="M4 20h16"/></svg>
        Import
    </button>
    <a class="lead-tool" href="/employee/leads/export?{{ http_build_query(request()->except('page')) }}">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 4v12"/><path d="M7 11l5 5 5-5"/><path d="M4 20h16"/></svg>
        Export
    </a>
    <button class="task-add" type="button" id="lead-add-open" aria-haspopup="dialog" aria-controls="add-lead">+ Add New Lead</button>
@endsection
@section('content')
@php
    $tabs = [
        '' => 'All',
        'NEW' => 'New',
        'CONTACTED' => 'Contacted',
        'FOLLOW_UP' => 'Follow-up',
        'INTERESTED' => 'Interested',
        'NOT_INTERESTED' => 'Not Interested',
        'ENROLLED' => 'Converted',
    ];
    if (($statusCounts['TRANSFERRED'] ?? 0) > 0) {
        $tabs['TRANSFERRED'] = 'Transferred';
    }
    if (($statusCounts['CLOSED'] ?? 0) > 0) {
        $tabs['CLOSED'] = 'Closed';
    }
    $statusLabel = [
        'NEW' => 'New', 'CONTACTED' => 'Contacted', 'INTERESTED' => 'Interested', 'FOLLOW_UP' => 'Follow-up',
        'TRANSFERRED' => 'Transferred', 'NOT_INTERESTED' => 'Not Interested', 'ENROLLED' => 'Converted', 'CLOSED' => 'Closed',
    ];
    $scoreLabel = ['HOT' => 'Hot', 'WARM' => 'Warm', 'COLD' => 'Cold', 'UNQUALIFIED' => 'Unqualified'];
    $tones = ['#dbeafe|#1d4ed8', '#ffedd5|#c2410c', '#fce7f3|#be185d', '#dcfce7|#15803d', '#ede9fe|#6d28d9', '#e0f2fe|#0369a1'];
    $chip = function (?string $status) {
        $query = request()->except(['page', 'status']);
        if ($status) {
            $query['status'] = $status;
        }
        $built = http_build_query($query);

        return '/employee/leads'.($built !== '' ? '?'.$built : '');
    };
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
    $formSources = collect(['website', 'whatsapp', 'walk-in', 'manual', 'call', 'enquiry form', 'google', 'referral', 'facebook', 'qr', 'shiksha'])->merge($sources)->unique()->values();
    $sourceName = function (?string $source) {
        return $source === 'manual' ? 'Manual' : \App\Support\Desk::sourceLabel($source);
    };
    $allCount = (int) $statusCounts->sum();
@endphp
<div class="lead-board">
    <div class="lead-stats">
        @foreach ($cards as $card)
            <article class="lead-stat {{ $card['tone'] }}">
                <span>@include('partials.icon', ['name' => $card['icon']])</span>
                <div>
                    <small>{{ $card['label'] }}</small>
                    <b>{{ $card['value'] }}</b>
                    <em class="{{ $card['hint']['tone'] }}">{{ $card['hint']['text'] }}</em>
                </div>
            </article>
        @endforeach
    </div>
    <form id="lead-filters" class="lead-filters" method="get" action="/employee/leads">
        <label class="lead-search">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3-3"/></svg>
            <input name="q" value="{{ $filters['q'] }}" placeholder="Search by name, phone, city, course or enquiry ID">
        </label>
        <select name="status" aria-label="Status">
            <option value="">Status</option>
            @foreach ($statusLabel as $key => $label)
                <option value="{{ $key }}" @selected($filters['status'] === $key)>{{ $label }}</option>
            @endforeach
        </select>
        <select name="course" aria-label="Course">
            <option value="">Course</option>
            @foreach ($courses as $course)
                <option value="{{ $course }}" @selected($filters['course'] === $course)>{{ $course }}</option>
            @endforeach
        </select>
        <select name="source" aria-label="Source">
            <option value="">Source</option>
            @foreach ($sources as $source)
                <option value="{{ $source }}" @selected($filters['source'] === $source)>{{ $sourceName($source) }}</option>
            @endforeach
        </select>
        <select name="score" aria-label="Score">
            <option value="">Score</option>
            @foreach ($scoreLabel as $key => $label)
                <option value="{{ $key }}" @selected($filters['score'] === $key)>{{ $label }}</option>
            @endforeach
        </select>
        <select name="owner" aria-label="Assigned to">
            <option value="">Assigned To</option>
            <option value="none" @selected($filters['owner'] === 'none')>Unassigned</option>
            @foreach ($counsellors as $counsellor)
                <option value="{{ $counsellor->id }}" @selected($filters['owner'] === $counsellor->id)>{{ $counsellor->name }}</option>
            @endforeach
        </select>
        <button class="task-add" type="submit">Apply</button>
        <a class="lead-reset" href="/employee/leads">Reset</a>
    </form>
    <div class="lead-tabs">
        @foreach ($tabs as $key => $label)
            @php $count = $key === '' ? $allCount : (int) ($statusCounts[$key] ?? 0); @endphp
            <a href="{{ $chip($key ?: null) }}" class="{{ $filters['status'] === $key ? 'on' : '' }}">{{ $label }} ({{ $count }})</a>
        @endforeach
        <button type="button" class="task-add lead-list-add" aria-haspopup="dialog" aria-controls="add-lead">+ Add Lead</button>
    </div>
    <div class="lead-sheet">
    @if (auth()->user()->isAdmin())
        <form id="bulk-assign-form" method="post" action="/employee/leads/assign" style="display:flex;align-items:center;gap:10px;padding:10px 14px;border-bottom:1px solid #e2e8f0;background:#f8fafc;flex-wrap:wrap;">
            @csrf
            <span id="bulk-assign-count" style="font-size:12.5px;font-weight:600;color:#475569;">0 selected</span>
            <select name="ownerId" aria-label="Assign selected leads to" style="padding:6px 10px;border:1px solid #cbd5e1;border-radius:8px;font-size:13px;background:#fff;">
                <option value="">Unassigned</option>
                @foreach ($counsellors as $counsellor)
                    <option value="{{ $counsellor->id }}">{{ $counsellor->name }}</option>
                @endforeach
            </select>
            <button id="bulk-assign-btn" class="task-add" type="submit" disabled style="opacity:.55;cursor:not-allowed;">Assign selected</button>
            <div id="bulk-assign-ids"></div>
        </form>
    @endif
    <div class="lead-table-wrap">
        <table class="lead-table">
            <thead>
                <tr>
                    <th><input id="lead-all" type="checkbox" aria-label="Select all"></th>
                    <th>Name &amp; Details</th>
                    <th>Course</th>
                    <th>Source</th>
                    <th>Score</th>
                    <th>Status</th>
                    <th>Assigned To</th>
                    <th>Last Activity</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
            @forelse ($leads as $lead)
                @php
                    $when = $lead->updatedAt?->copy()->timezone('Asia/Kolkata');
                    $tone = $tones[abs(crc32((string) $lead->name)) % count($tones)];
                    [$bg, $fg] = explode('|', $tone);
                    $owner = $lead->owner->name ?? null;
                @endphp
                <tr>
                    <td><input class="lead-check" type="checkbox" value="{{ $lead->id }}" aria-label="Select {{ $lead->name }}"></td>
                    <td>
                        <a class="lead-person" href="/employee/leads/{{ $lead->id }}">
                            <i style="background:{{ $bg }};color:{{ $fg }}">{{ $initials($lead->name) }}</i>
                            <span>
                                <strong>{{ $lead->name }}</strong>
                                <small>{{ $pretty($lead->phone) }}</small>
                                @if ($lead->city)<small>{{ $lead->city }}</small>@endif
                            </span>
                        </a>
                    </td>
                    <td>{{ $lead->courseInterest ?: '—' }}</td>
                    <td><em class="lead-source">{{ $sourceName($lead->source) }}</em></td>
                    <td><b class="lead-score {{ strtolower((string) $lead->score) }}">{{ $scoreLabel[$lead->score] ?? $lead->score }}</b></td>
                    <td><b class="lead-state {{ strtolower((string) $lead->status) }}">{{ $statusLabel[$lead->status] ?? $lead->status }}</b></td>
                    <td>
                        @if (auth()->user()->isAdmin())
                            <form method="post" action="/employee/leads/{{ $lead->id }}/assign">
                                @csrf
                                <select name="ownerId" aria-label="Assign {{ $lead->name }}" onchange="this.form.submit()" style="padding:5px 8px;border:1px solid #cbd5e1;border-radius:8px;font-size:12.5px;background:#fff;max-width:145px;">
                                    <option value="">Unassigned</option>
                                    @foreach ($counsellors as $counsellor)
                                        <option value="{{ $counsellor->id }}" @selected($lead->ownerId === $counsellor->id)>{{ $counsellor->name }}</option>
                                    @endforeach
                                </select>
                            </form>
                        @elseif ($owner)
                            <span class="lead-owner"><i>{{ $initials($owner) }}</i>{{ strtok($owner, ' ') }}</span>
                        @else
                            <span class="muted">Unassigned</span>
                        @endif
                    </td>
                    <td class="lead-when">{{ $when?->format('d M Y') ?? '—' }}<small>{{ $when?->format('h:i A') }}</small></td>
                    <td class="lead-actions">
                        <div class="lead-acts">
                        <form method="post" action="/employee/leads/{{ $lead->id }}/{{ $useMovoice ? 'movoice' : 'dial' }}"
                              data-call-lead="{{ $lead->name }}" data-call-phone="{{ $pretty($lead->phone) }}"
                              data-provider="{{ $useMovoice ? 'Movoice AI' : 'Exotel' }}" data-consent="{{ (int) $lead->consent }}">
                            @csrf
                            <button class="lead-act call" type="submit" title="{{ $useMovoice ? 'Call with Movoice AI' : 'Call with Exotel' }}" aria-label="Call {{ $lead->name }} with {{ $useMovoice ? 'Movoice AI' : 'Exotel' }}">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M22 16.9v2a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h2a2 2 0 0 1 2 1.7c.1.9.3 1.8.6 2.6a2 2 0 0 1-.4 2.1L7.1 9.6a16 16 0 0 0 6 6l1.2-1.1a2 2 0 0 1 2.1-.4c.8.3 1.7.5 2.6.6a2 2 0 0 1 1.7 2.1z"/></svg>
                            </button>
                        </form>
                        <a class="lead-act" href="/employee/leads/{{ $lead->id }}" aria-label="Edit {{ $lead->name }}">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L8 18l-4 1 1-4 11.5-11.5z"/></svg>
                        </a>
                        <a class="lead-act" href="/employee/leads/{{ $lead->id }}" aria-label="Open {{ $lead->name }}">
                            <svg viewBox="0 0 24 24" fill="currentColor"><circle cx="6" cy="12" r="1.4"/><circle cx="12" cy="12" r="1.4"/><circle cx="18" cy="12" r="1.4"/></svg>
                        </a>
                        <form method="post" action="/employee/leads/{{ $lead->id }}/delete" onsubmit="return confirm('Delete {{ $lead->name }}?')">
                            @csrf
                            <button class="lead-act del" type="submit" aria-label="Delete {{ $lead->name }}">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 7h16"/><path d="M9 7V5h6v2"/><path d="M8 7l1 12h6l1-12"/></svg>
                            </button>
                        </form>
                        </div>
                    </td>
                </tr>
            @empty
                <tr><td colspan="9" class="task-empty">No leads match.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <footer class="lead-pager">
        <span>Showing {{ $leads->firstItem() ?? 0 }}–{{ $leads->lastItem() ?? 0 }} of {{ $leads->total() }} leads</span>
        <div>
            @if ($leads->currentPage() > 1)
                <a href="{{ $leads->previousPageUrl() }}" aria-label="Previous page">‹</a>
            @endif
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
            @if ($leads->hasMorePages())
                <a href="{{ $leads->nextPageUrl() }}" aria-label="Next page">›</a>
            @endif
        </div>
        <label>Rows per page
            <select name="per" form="lead-filters" aria-label="Rows per page" onchange="this.form.submit()">
                @foreach ([20, 50, 100] as $size)
                    <option value="{{ $size }}" @selected($filters['per'] === $size)>{{ $size }}</option>
                @endforeach
            </select>
        </label>
    </footer>
    </div>
</div>
<dialog id="add-lead" class="lead-drawer lead-pop" aria-labelledby="add-lead-title">
    <header>
        <h2 id="add-lead-title">Add New Lead</h2>
        <button type="button" id="lead-add-close" aria-label="Close">×</button>
    </header>
    <div class="lead-drawer-tabs">
        <button type="button" class="on" data-lead-tab="basic">Basic Details</button>
        <button type="button" data-lead-tab="more">Additional Info</button>
    </div>
    <form method="post" action="/employee/leads">
        @csrf
        <input type="hidden" name="_lead_form" value="create">
        <div data-lead-pane="basic">
            <label>Full Name *<input name="name" value="{{ old('name') }}" placeholder="Enter student name" required autofocus></label>
            <label>Phone Number *<input type="tel" name="phone" value="{{ old('phone') }}" placeholder="+91  Enter phone number" required></label>
            <label>City<input name="city" value="{{ old('city') }}" list="lead-cities" placeholder="City"></label>
            <datalist id="lead-cities">
                @foreach ($cities as $city)<option value="{{ $city }}"></option>@endforeach
            </datalist>
            <label>Course Interested In
                <select name="courseInterest">
                    <option value="">Select course</option>
                    @foreach ($courses as $course)
                        <option value="{{ $course }}" @selected(old('courseInterest') === $course)>{{ $course }}</option>
                    @endforeach
                </select>
            </label>
            <label>Language Preference
                <select name="language">
                    @foreach (['AUTO' => 'Auto', 'OR' => 'Odia', 'HI' => 'Hindi', 'EN' => 'English'] as $code => $label)
                        <option value="{{ $code }}" @selected(old('language', 'AUTO') === $code)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label>Source
                <select name="source">
                    <option value="">Select source</option>
                    @foreach ($formSources as $source)
                        <option value="{{ $source }}" @selected(old('source') === $source)>{{ $sourceName($source) }}</option>
                    @endforeach
                </select>
            </label>
            <label>Notes (Optional)<textarea name="notes" rows="3" placeholder="Add any notes...">{{ old('notes') }}</textarea></label>
            <label class="lead-consent"><input type="checkbox" name="consent" value="1" @checked(old('consent'))> <span>Consent to call<small>I have permission to contact this student</small></span></label>
        </div>
        <div data-lead-pane="more" hidden>
            <label>Email<input type="email" name="email" value="{{ old('email') }}" placeholder="Email"></label>
            <label>Stream<input name="stream" value="{{ old('stream') }}" placeholder="12th stream"></label>
            <label>12th percentage<input name="percentage" value="{{ old('percentage') }}" inputmode="decimal" placeholder="Percentage"></label>
            <label>Intake<input name="intakeYear" value="{{ old('intakeYear') }}" placeholder="2026-27"></label>
            <label>Parent phone<input name="parentPhone" value="{{ old('parentPhone') }}" placeholder="Parent phone"></label>
            <label>Best time to call<input name="bestTime" value="{{ old('bestTime') }}" placeholder="Evening"></label>
        </div>
        <div class="lead-save">
            <button class="task-add" type="submit">Save Lead</button>
            <button class="lead-tool" type="submit" name="another" value="1">Save &amp; Add Another</button>
        </div>
    </form>
</dialog>
<dialog id="lead-import" class="lead-import">
    <form method="post" action="/employee/leads/import" enctype="multipart/form-data">
        @csrf
        <h2>Import leads</h2>
        <p>CSV with name and phone. City, course, source and consent are optional. Consent stays off unless the file says yes.</p>
        <input type="file" name="file" accept=".csv,text/csv" required>
        <div>
            <button class="task-add" type="submit">Upload</button>
            <button class="lead-tool" type="button" id="lead-import-close">Cancel</button>
        </div>
    </form>
</dialog>
@endsection
@section('scripts')
<script>
(() => {
const drawer = document.getElementById('add-lead');
const openDrawer = () => {
    drawer.querySelector('[data-lead-tab="basic"]').click();
    drawer.classList.add('open');
    drawer.showModal();
    drawer.querySelector('form').scrollTop = 0;
};
drawer.addEventListener('close', () => {
    drawer.classList.remove('open');
    if (location.hash === '#add-lead') history.replaceState(null, '', location.pathname + location.search);
});
document.querySelectorAll('button[aria-controls="add-lead"]').forEach(button => button.addEventListener('click', openDrawer));
document.getElementById('lead-add-close').addEventListener('click', () => drawer.close());
drawer.addEventListener('click', event => {
    if (event.target !== drawer) return;
    const box = drawer.getBoundingClientRect();
    if (event.clientX < box.left || event.clientX > box.right || event.clientY < box.top || event.clientY > box.bottom) drawer.close();
});
drawer.addEventListener('invalid', event => {
    const pane = event.target.closest('[data-lead-pane]');
    if (pane?.hidden) drawer.querySelector('[data-lead-tab="' + pane.dataset.leadPane + '"]').click();
}, true);
const hasErrors = @json($errors->any());
const leadFormFailed = @json($errors->any() && old('_lead_form') === 'create');
if (leadFormFailed || (!hasErrors && location.hash === '#add-lead')) openDrawer();

document.querySelectorAll('form[data-call-lead]').forEach(form => {
    const callButton = form.querySelector('button');
    form.addEventListener('submit', event => {
        const {callLead, callPhone, provider, consent} = form.dataset;
        if (callButton.disabled || consent !== '1') {
            event.preventDefault();
            if (consent !== '1') alert('Call consent is required. Check the student’s consent in Edit file.');
            return;
        }
        if (!confirm('Call ' + callLead + ' (' + callPhone + ') with ' + provider + '?')) {
            event.preventDefault();
            return;
        }
        callButton.disabled = true;
        callButton.setAttribute('aria-busy', 'true');
    });
});
window.addEventListener('pageshow', () => {
    document.querySelectorAll('form[data-call-lead] button[aria-busy]').forEach(button => {
        button.disabled = false;
        button.removeAttribute('aria-busy');
    });
});
document.querySelectorAll('[data-lead-tab]').forEach((button) => {
    button.addEventListener('click', () => {
        document.querySelectorAll('[data-lead-tab]').forEach((item) => item.classList.toggle('on', item === button));
        document.querySelectorAll('[data-lead-pane]').forEach((pane) => { pane.hidden = pane.dataset.leadPane !== button.dataset.leadTab; });
    });
});
function syncBulkAssign() {
    const checked = Array.from(document.querySelectorAll('.lead-check:checked')).map((box) => box.value).filter(Boolean);
    const countEl = document.getElementById('bulk-assign-count');
    const btn = document.getElementById('bulk-assign-btn');
    const bag = document.getElementById('bulk-assign-ids');
    if (countEl) countEl.textContent = checked.length + ' selected';
    if (btn) {
        btn.disabled = checked.length === 0;
        btn.style.opacity = checked.length === 0 ? '.55' : '1';
        btn.style.cursor = checked.length === 0 ? 'not-allowed' : 'pointer';
    }
    if (bag) {
        bag.innerHTML = '';
        checked.forEach((id) => {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'leadIds[]';
            input.value = id;
            bag.appendChild(input);
        });
    }
}
document.getElementById('lead-all')?.addEventListener('change', (event) => {
    document.querySelectorAll('.lead-check').forEach((box) => { box.checked = event.target.checked; });
    syncBulkAssign();
});
document.querySelectorAll('.lead-check').forEach((box) => box.addEventListener('change', syncBulkAssign));
const importer = document.getElementById('lead-import');
document.getElementById('lead-import-open')?.addEventListener('click', () => importer.showModal());
document.getElementById('lead-import-close')?.addEventListener('click', () => importer.close());
})();
</script>
@endsection
