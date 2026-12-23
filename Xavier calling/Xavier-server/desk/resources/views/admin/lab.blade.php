@extends('layouts.app')
@section('content')
<div
    id="lab-root"
    class="lab"
    data-ws-base="{{ $wsBase }}"
    data-initial-lead="{{ $initialLeadId }}"
    data-token-url="/admin/lab/token"
    data-lead-url="/admin/lab/leads"
>
    <aside class="lab-side">
        <div class="lab-side-h">
            <i class="px-mark violet">
                <svg class="ico-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M22 16.9v2a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h2a2 2 0 0 1 2 1.7c.1.9.3 1.8.6 2.6a2 2 0 0 1-.4 2.1L7.1 9.6a16 16 0 0 0 6 6l1.2-1.1a2 2 0 0 1 2.1-.4c.8.3 1.7.5 2.6.6a2 2 0 0 1 1.7 2.1z"/></svg>
            </i>
            <div>
                <strong id="lab-college">Admission desk</strong>
                <p class="lab-voicebadge">@include('partials.icon', ['name' => 'spark']) Priya · Real human voice</p>
            </div>
        </div>
        <ul class="lab-health" id="lab-health" aria-label="Voice server status">
            <li><i class="lab-hdot loading" id="lab-health-speech-dot"></i><span id="lab-health-speech">Checking speech…</span></li>
            <li><i class="lab-hdot loading" id="lab-health-brain-dot"></i><span id="lab-health-brain">Checking brain…</span></li>
            <li><i class="lab-hdot loading" id="lab-health-phone-dot"></i><span id="lab-health-phone">Checking phone…</span></li>
        </ul>
        <p class="lab-health-note" id="lab-health-note">Checking voice server…</p>
        <button type="button" class="lab-retry" id="lab-health-retry" hidden>Retry connection</button>
        <label>Lead
            <select id="lab-lead">
                @foreach ($leads as $lead)
                    @php $leadLabel = ($lead->name && $lead->name !== $lead->phone) ? $lead->name.' · '.$lead->phone : $lead->phone; @endphp
                    <option value="{{ $lead->id }}" data-language="{{ strtolower((string) ($lead->language ?? 'auto')) }}" @selected($lead->id === $initialLeadId)>{{ $leadLabel }}{{ ! empty($lead->isTest) ? ' · Test lead' : '' }}</option>
                @endforeach
            </select>
        </label>
        <label>Language
            <select id="lab-language">
                <option value="or" selected>Odia</option>
                <option value="hi">Hindi</option>
                <option value="en">English</option>
                <option value="auto">Detect</option>
            </select>
        </label>
        <button class="task-add lab-start" type="button" id="lab-start">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 16.9v2a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h2a2 2 0 0 1 2 1.7c.1.9.3 1.8.6 2.6a2 2 0 0 1-.4 2.1L7.1 9.6a16 16 0 0 0 6 6l1.2-1.1a2 2 0 0 1 2.1-.4c.8.3 1.7.5 2.6.6a2 2 0 0 1 1.7 2.1z"/></svg>
            <span class="lab-btn-label">Start call</span>
        </button>
        <div class="lab-actions">
            <button class="lab-quiet" type="button" id="lab-new">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M16 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="9.5" cy="7" r="3"/><path d="M19 8v6M22 11h-6"/></svg>
                <span class="lab-btn-label">New student</span>
            </button>
            <button class="lab-quiet" type="button" id="lab-mic" aria-pressed="false">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3a3 3 0 0 0-3 3v6a3 3 0 0 0 6 0V6a3 3 0 0 0-3-3z"/><path d="M19 11a7 7 0 0 1-14 0"/><path d="M12 18v3"/></svg>
                <span class="lab-btn-label">Speak</span>
            </button>
            <button class="lab-quiet is-danger" type="button" id="lab-hangup" disabled>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 16.9v2a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h2a2 2 0 0 1 2 1.7c.1.9.3 1.8.6 2.6a2 2 0 0 1-.4 2.1L7.1 9.6a16 16 0 0 0 6 6l1.2-1.1a2 2 0 0 1 2.1-.4c.8.3 1.7.5 2.6.6a2 2 0 0 1 1.7 2.1z"/><path d="M4 4l16 16"/></svg>
                <span class="lab-btn-label">Hang up</span>
            </button>
        </div>
        <p class="lab-status" id="lab-status" data-tone="idle" role="status"><i class="lab-status-dot" aria-hidden="true"></i><span id="lab-status-text">Idle</span></p>
    </aside>
    <section class="lab-stage">
        <div class="lab-stage-h">
            <h2>Practice</h2>
            <div class="lab-ctx">
                <span class="lab-ctx-chip" id="lab-ctx-lead">No lead selected</span>
                <span class="lab-ctx-chip" id="lab-ctx-lang">Odia</span>
                <span class="lab-ctx-note">Test leads stay off the dial queue</span>
            </div>
        </div>
        <div class="lab-transcript" id="lab-turns"></div>
        <template id="lab-empty-template">
            <div class="lab-empty" id="lab-empty">
                <span class="lab-empty-orb" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M2 10v4m4-8v12m4-15v18m4-14v10m4-9v8m4-6v4"/></svg>
                </span>
                <h3>Practice with Priya</h3>
                <p>Start a call, then type or speak. Odia, Hindi, and English all land on the same lead.</p>
                <div class="lab-steps" aria-hidden="true">
                    <span><b>1</b> Pick a lead</span>
                    <span><b>2</b> Start call</span>
                    <span><b>3</b> Type or speak</span>
                </div>
                <div class="lab-sample" aria-hidden="true">
                    <article class="bubble"><strong>Student</strong><div>Fees kitni hai is saal?</div></article>
                    <article class="bubble agent"><strong>Priya</strong><div>Is saal ki fees aur scholarship ki detail main abhi batati hoon…</div></article>
                </div>
                <p class="lab-sample-note">Sample conversation — actual practice Start call ke baad shuru hogi.</p>
            </div>
        </template>
        <div class="lab-prompts" aria-label="Quick prompts">
            <span class="lab-prompts-label">Try asking:</span>
            <button type="button" class="lab-chip" data-prompt="Fees kitni hai?">Fees kitni hai?</button>
            <button type="button" class="lab-chip" data-prompt="Hostel facility hai kya?">Hostel hai kya?</button>
            <button type="button" class="lab-chip" data-prompt="Scholarship milegi?">Scholarship milegi?</button>
            <button type="button" class="lab-chip" data-prompt="Campus visit kaise book hoga?">Campus visit?</button>
            <button type="button" class="lab-chip" data-prompt="Course duration kitna hai?">Course duration?</button>
        </div>
        <div class="lab-composer">
            <button type="button" class="lab-micbtn" id="lab-mic-2" aria-label="Speak" aria-pressed="false">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3a3 3 0 0 0-3 3v6a3 3 0 0 0 6 0V6a3 3 0 0 0-3-3z"/><path d="M19 11a7 7 0 0 1-14 0"/><path d="M12 18v3"/></svg>
            </button>
            <input id="lab-draft" placeholder="Type what the student says">
            <button class="task-add" type="button" id="lab-send">Send</button>
        </div>
    </section>
</div>
@endsection
@section('scripts')
<script src="/lab.js?v=3"></script>
@endsection
