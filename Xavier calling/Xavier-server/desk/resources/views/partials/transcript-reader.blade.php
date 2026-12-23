@php
    $readerLines = \App\Services\CallVoice::readableLines($turns);
    $hasAudio = !empty($recording) && preg_match('~^(?:https?://|/(?![/\\\\]))~i', $recording);
@endphp
@once
    <link rel="stylesheet" href="/transcript-reader.css?v=12">
    <script defer src="/transcript-reader.js?v=12"></script>
@endonce
<div class="tr-reader">
    <div class="tr-players" style="display:flex;flex-direction:column;gap:8px;margin-bottom:10px;">
        @if ($hasAudio)
            <div class="tr-original">
                <strong>Original recording</strong>
                <audio controls preload="none" src="{{ $recording }}" aria-label="Original call recording"></audio>
                <small role="status"></small>
            </div>
        @else
            <div class="tr-original" style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                <strong style="font-size:12.5px;color:#334155;">Original recording:</strong>
                <small class="muted" role="status">Original recording unavailable.</small>
            </div>
        @endif

        @if (!empty($readerLines))
            <div class="tr-tts-bar" style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
                <button type="button" class="tr-play-btn" style="display:inline-flex;align-items:center;gap:6px;padding:6px 14px;border-radius:8px;border:none;background:#1d4ed8;color:#fff;font-size:13px;font-weight:600;cursor:pointer;">
                    ▶ Play Realistic Voice
                </button>
                <button type="button" class="tr-restart-btn" hidden style="display:none;align-items:center;gap:4px;padding:6px 10px;border-radius:8px;border:1px solid #cbd5e1;background:#fff;color:#334155;font-size:12.5px;font-weight:600;cursor:pointer;">
                    ↺ Restart
                </button>
                <select class="tr-voice-select" aria-label="Select AI female voice" style="padding:5px 10px;border:1px solid #cbd5e1;border-radius:8px;font-size:12.5px;background:#fff;color:#0f172a;">
                    <option value="kavya">Kavya (Real Human · Natural Emotions)</option>
                    <option value="ishita">Ishita (Real Human · Warm Companion)</option>
                    <option value="ishita_lively">Ishita Lively (Energetic Social Hindi)</option>
                    <option value="ishita_studio">Ishita Studio (Ultra-Human Emotion · Grok)</option>
                    <option value="grok_ara">Kavya Studio (Warm Emotion · Grok)</option>
                    <option value="ritu">Ritu (Warm &amp; Empathetic)</option>
                    <option value="shreya">Shreya (Natural Conversational)</option>
                    <option value="simran">Simran (Warm Companion)</option>
                    <option value="suhani">Suhani (Sweet &amp; Soft)</option>
                    <option value="roopa">Roopa (Calm &amp; Clear)</option>
                </select>
                <small class="muted tr-tts-status" role="status">Real Human Voice · Emotion-aware · Tap any line to play</small>
            </div>
        @endif
    </div>
    @foreach ($readerLines as $row)
        @php($role = strtolower($row['speaker'] ?? '') === 'agent' ? 'agent' : 'customer')
        <p class="tr-line" data-role="{{ $role }}" title="Click to play from this line" style="cursor:pointer;padding:4px 8px;border-radius:6px;margin:2px 0;transition:background .15s ease;"><b>{{ $isMovoice ? ($role === 'agent' ? 'Agent' : 'Customer') : $row['speaker'] }}:</b> {{ $row['text'] }}</p>
    @endforeach
</div>
