@if ($movoiceCalls !== null)
@php
    $activeAiCall = $movoiceCalls->first(function ($call) {
        return ! \App\Models\MovoiceCall::isTerminalStatus($call->status)
            && ($call->created_at === null || $call->created_at->greaterThanOrEqualTo(now()->subMinutes(20)));
    });
    $initialOrbState = $activeAiCall ? \App\Models\MovoiceCall::orbStateForStatus($activeAiCall->status) : 'idle';
@endphp
<section class="mv-history" id="ai-calls">
    <header>
        <strong>Movoice AI calls</strong>
        <a href="/employee/leads/{{ $lead->id }}#ai-calls">Refresh</a>
    </header>
    @if ($activeAiCall)
        <div class="mv-live" id="mv-live-orb" data-orb-host data-orb-state="{{ $initialOrbState }}">
            <div class="siri-orb-stage is-active" aria-hidden="true">
                <canvas id="siri-voice-orb"></canvas>
            </div>
            <div class="mv-live-copy">
                <strong id="mv-live-title">{{ $initialOrbState === 'speaking' ? 'AI call connected' : 'Calling with AI...' }}</strong>
                <span id="mv-live-sub">{{ $activeAiCall->agent_name ?: 'Movoice AI' }} · {{ ucfirst($activeAiCall->status) }}</span>
            </div>
        </div>
    @endif
    @forelse ($movoiceCalls as $call)
        <details>
            <summary>
                {{ ($call->started_at ?? $call->ended_at ?? $call->created_at)->timezone('Asia/Kolkata')->format('d M Y, g:i A') }} IST
                · {{ $call->agent_name ?: 'Movoice AI' }} · {{ ucfirst($call->status) }}
                @if ($call->duration_seconds !== null)
                    · {{ intdiv($call->duration_seconds, 60) }}m {{ $call->duration_seconds % 60 }}s
                @endif
            </summary>
            @if ($call->status === 'completed' || !empty($call->transcript) || !empty($call->recording_url))
                @php($callNote = \App\Services\CallSummary::forMovoiceCall($call))
                <p class="mv-call-note" style="background:#f8fafc;border-left:3px solid #2563eb;padding:8px 12px;border-radius:6px;margin:8px 0;font-size:13px;color:#0f172a;">
                    <strong>Call note:</strong> {{ $callNote }}
                </p>
                @include('partials.transcript-reader', [
                    'turns' => $call->transcript ?? [],
                    'isMovoice' => true,
                    'recording' => $call->recording_url,
                ])
            @else
                <p>Refresh after the call ends to see the summary and transcript.</p>
            @endif
        </details>
    @empty
        <p>No AI calls recorded for this student yet.</p>
    @endforelse
    @if ($movoiceCalls->hasPages())
        <footer>
            @if ($movoiceCalls->previousPageUrl())<a href="{{ $movoiceCalls->previousPageUrl() }}">Newer calls</a>@endif
            @if ($movoiceCalls->nextPageUrl())<a href="{{ $movoiceCalls->nextPageUrl() }}">Older calls</a>@endif
        </footer>
    @endif
</section>
@if ($activeAiCall)
<script src="/siri-orb.js?v=4"></script>
<script>
(() => {
    const liveBox = document.getElementById('mv-live-orb');
    const titleEl = document.getElementById('mv-live-title');
    const subEl = document.getElementById('mv-live-sub');
    if (!liveBox) return;

    const agentLabel = @json($activeAiCall->agent_name ?: 'Movoice AI');
    const statusUrl = @json('/employee/leads/'.$lead->id.'/movoice/status');
    let timer = 0;
    let stopped = false;

    window.XavierCallsOrb?.setState(@json($initialOrbState));

    function teardown(reloadAfter) {
        if (stopped) return;
        stopped = true;
        if (timer) {
            clearTimeout(timer);
            timer = 0;
        }
        window.XavierCallsOrb?.setState('idle');
        window.XavierCallsOrb?.destroy();
        liveBox.hidden = true;
        if (reloadAfter) {
            if (window.location.hash !== '#ai-calls') {
                window.location.hash = 'ai-calls';
            }
            window.location.reload();
        }
    }

    async function pollMovoice() {
        if (stopped) return;
        try {
            const response = await fetch(statusUrl, { headers: { Accept: 'application/json' } });
            if (response.ok) {
                const data = await response.json();
                if (!data.active) {
                    teardown(true);
                    return;
                }
                const orbState = data.orbState === 'speaking' ? 'speaking' : 'dialing';
                window.XavierCallsOrb?.setState(orbState);
                if (titleEl) {
                    titleEl.textContent = orbState === 'speaking' ? 'AI call connected' : 'Calling with AI...';
                }
                if (subEl) {
                    const statusText = String(data.callStatus || 'active').replace(/[_-]+/g, ' ');
                    subEl.textContent = agentLabel + ' · ' + statusText.charAt(0).toUpperCase() + statusText.slice(1);
                }
            }
        } catch {
            // Keep polling quietly on transient network hiccups
        }
        if (!stopped) {
            timer = setTimeout(pollMovoice, 2000);
        }
    }

    timer = setTimeout(pollMovoice, 1500);
    window.addEventListener('pagehide', () => teardown(false));
})();
</script>
@endif
@endif

