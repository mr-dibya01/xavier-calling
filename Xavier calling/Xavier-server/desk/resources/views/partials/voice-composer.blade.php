<form class="x-voice" id="x-voice" autocomplete="off">
    <span class="voice-heading">
        <svg width="22" height="22" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
            <path d="M2 10v4m4-8v12m4-15v18m4-14v10m4-9v8m4-6v4"/>
        </svg>
        Voice assistant
    </span>
    <label><span>Kind</span>
        <select id="x-voice-kind" aria-label="Voice kind">
            <option value="all">All voices</option>
            <option value="female">Female</option>
            <option value="male">Male</option>
        </select>
    </label>
    <label><span>Voice</span>
        <select id="x-voice-name" aria-label="Voice"></select>
    </label>
    <input id="x-voice-draft" type="text" placeholder="Apna sawal likho" aria-label="Message">
    <span class="sr-only" id="x-voice-status" role="status"></span>
    <button class="x-voice-go" id="x-voice-go" type="button" aria-label="Mic on">
        <svg class="ico ico-mic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M12 3a3 3 0 0 0-3 3v6a3 3 0 0 0 6 0V6a3 3 0 0 0-3-3z"/>
            <path d="M19 11a7 7 0 0 1-14 0"/><path d="M12 18v3"/>
        </svg>
        <svg class="ico ico-send" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M5 12h14M13 6l6 6-6 6"/>
        </svg>
        <span class="bars" aria-hidden="true"><i></i><i></i><i></i><i></i></span>
    </button>
</form>
<script src="/voice-mode.js?v=6"></script>
