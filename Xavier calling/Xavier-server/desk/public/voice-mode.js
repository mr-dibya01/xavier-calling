(() => {
  const form = document.getElementById("x-voice");
  if (!form || form.dataset.ready) return;
  form.dataset.ready = "1";

  const kindBox = document.getElementById("x-voice-kind");
  const nameBox = document.getElementById("x-voice-name");
  const draft = document.getElementById("x-voice-draft");
  const status = document.getElementById("x-voice-status");
  const button = document.getElementById("x-voice-go");
  const voices = [
    ["eve", "female", "Energetic, British"],
    ["ara", "female", "Warm and friendly"],
    ["leo", "male", "Authoritative, British"],
    ["rex", "male", "Confident and clear"],
    ["sal", "all", "Smooth and balanced"],
    ["carina", "all", "Soft and soothing"],
    ["luna", "all", "Gentle and patient"],
    ["iris", "all", "Friendly and upbeat"],
    ["celeste", "all", "Calm and reassuring"],
    ["aurora", "all", "Serene and steady"],
    ["liora", "all", "Calm and luminous"],
    ["zagan", "all", "Powerful and dramatic"],
    ["helix", "all", "Bold and dynamic"],
    ["orion", "all", "Cinematic"],
    ["altair", "all", "Elegant"],
    ["zenith", "all", "Sharp and focused"],
    ["perseus", "all", "Strong and trustworthy"],
    ["helios", "all", "Upbeat"],
    ["lux", "all", "Grounded and calm"],
    ["kepler", "all", "Inventive"],
    ["rigel", "all", "Precise, Australian"],
    ["cosmo", "all", "Bright and curious"],
    ["ursa", "all", "Warm and steadfast"],
    ["sirius", "all", "Playful"],
    ["lumen", "all", "Warm and articulate"],
    ["castor", "all", "Easygoing"],
    ["naksh", "all", "Thoughtful, Indian"],
    ["atlas", "all", "Commanding"],
  ];

  const sessionId = crypto.randomUUID().replace(/-/g, "").slice(0, 8);
  const started = performance.now();
  const buffer = [];
  let flushTimer = 0;
  const csrf = document.querySelector('meta[name="csrf-token"]')?.content || "";

  function clip(value, depth) {
    if (typeof value === "string") return value.length > 400 ? value.slice(0, 400) + "…[" + value.length + " chars]" : value;
    if (Array.isArray(value)) return value.length > 50 ? value.slice(0, 50).map((item) => clip(item, depth + 1)) : value.map((item) => clip(item, depth + 1));
    if (value && typeof value === "object") {
      if (depth > 4) return "[depth]";
      const out = {};
      Object.keys(value).forEach((key) => { out[key] = clip(value[key], depth + 1); });
      return out;
    }
    return value;
  }

  function redactEvent(event) {
    const copy = clip(event, 0);
    if (copy && (copy.type === "response.output_audio.delta" || copy.type === "response.audio.delta" || copy.type === "input_audio_buffer.append")) {
      const raw = String(event.delta || event.audio || "");
      const bytes = raw ? Math.floor(atob(raw).length) : 0;
      delete copy.delta;
      delete copy.audio;
      copy.bytes = bytes;
    }
    return copy;
  }

  function schedule() {
    if (buffer.length >= 200) flush(false);
    else if (!flushTimer) flushTimer = window.setTimeout(() => flush(false), 1000);
  }

  function log(kind, data) {
    buffer.push(Object.assign({ t: Math.round(performance.now() - started), ts: Date.now(), kind }, data));
    if (location.hostname === "127.0.0.1" || location.hostname === "localhost") console.debug("[voice]", kind, data);
    schedule();
  }

  function flush(final) {
    window.clearTimeout(flushTimer);
    flushTimer = 0;
    if (!buffer.length) return;
    const entries = buffer.splice(0, buffer.length);
    fetch("/api/voice/log", {
      method: "POST",
      headers: { "Content-Type": "application/json", Accept: "application/json" },
      body: JSON.stringify({ sessionId, entries }),
      keepalive: final,
    }).catch(() => {});
  }

  const logger = {
    log,
    server(event, extra) { log("server", Object.assign({ phase: phase }, redactEvent(event), extra || {})); },
    client(event) { log("client", redactEvent(event)); },
    error(where, err, extra) { log("error", Object.assign({ where, name: err?.name || "Error", message: String(err?.message || err) }, extra || {})); },
    close() { flush(true); },
  };

  function paintVoices() {
    const kind = kindBox.value;
    const current = nameBox.value;
    nameBox.innerHTML = "";
    voices.filter((voice) => kind === "all" || voice[1] === kind).forEach((voice) => {
      const option = document.createElement("option");
      option.value = voice[0];
      option.textContent = voice[0] + " · " + voice[2];
      nameBox.appendChild(option);
    });
    if ([...nameBox.options].some((option) => option.value === current)) nameBox.value = current;
  }
  paintVoices();
  // Use a conversational voice on first visit. Respect later choices on this device.
  try {
    const saved = localStorage.getItem("xavier.deskVoice");
    if (voices.some(([id]) => id === saved)) nameBox.value = saved;
    else if (!nameBox.value || nameBox.value === "eve") nameBox.value = "ara";
  } catch { /* Storage can be disabled. */ }

  let phase = "idle";
  let ws = null;
  let ctx = null;
  let micStream = null;
  let worklet = null;
  let inputAnalyser = null;
  let outputAnalyser = null;
  let inputFreq = null;
  let outputFreq = null;
  let inputTime = null;
  let outputTime = null;
  let playTime = 0;
  let sources = [];
  let pending = [];
  let opened = false;
  let audioIn = { chunks: 0, bytes: 0, rmsMax: 0, rmsSum: 0, windows: 0 };
  let audioInTimer = 0;
  let responseStats = null;
  let speechStoppedT = 0;
  let createdT = 0;

  function emitVoiceState(extra) {
    window.dispatchEvent(new CustomEvent("x-voice:state", {
      detail: Object.assign({ phase, sessionId }, extra || {}),
    }));
  }

  function ensureOutputAnalyser() {
    if (!ctx) return null;
    if (!outputAnalyser) {
      outputAnalyser = ctx.createAnalyser();
      outputAnalyser.fftSize = 256;
      outputAnalyser.smoothingTimeConstant = 0.78;
      outputAnalyser.connect(ctx.destination);
      outputFreq = new Uint8Array(outputAnalyser.frequencyBinCount);
      outputTime = new Uint8Array(outputAnalyser.fftSize);
    }
    return outputAnalyser;
  }

  function readAnalyserLevels(analyser, freqBuf, timeBuf) {
    if (!analyser || !freqBuf || !timeBuf) return { low: 0, mid: 0, high: 0, rms: 0 };
    analyser.getByteFrequencyData(freqBuf);
    analyser.getByteTimeDomainData(timeBuf);
    let lowSum = 0;
    let midSum = 0;
    let highSum = 0;
    const len = freqBuf.length;
    const lowEnd = Math.max(1, Math.floor(len * 0.14));
    const midEnd = Math.max(lowEnd + 1, Math.floor(len * 0.45));
    for (let i = 0; i < len; i += 1) {
      const v = freqBuf[i] / 255;
      if (i < lowEnd) lowSum += v;
      else if (i < midEnd) midSum += v;
      else highSum += v;
    }
    let sq = 0;
    for (let i = 0; i < timeBuf.length; i += 1) {
      const centered = (timeBuf[i] - 128) / 128;
      sq += centered * centered;
    }
    return {
      low: Math.min(1, lowSum / lowEnd),
      mid: Math.min(1, midSum / Math.max(1, midEnd - lowEnd)),
      high: Math.min(1, highSum / Math.max(1, len - midEnd)),
      rms: Math.min(1, Math.sqrt(sq / timeBuf.length) * 2.4),
    };
  }

  window.__xVoiceAudio = {
    getPhase: () => phase,
    getLevels: () => {
      const out = readAnalyserLevels(outputAnalyser, outputFreq, outputTime);
      const inp = readAnalyserLevels(inputAnalyser, inputFreq, inputTime);
      return {
        phase,
        output: out,
        input: inp,
      };
    },
  };

  function setPhase(next) {
    if (phase === next) return;
    phase = next;
    form.classList.toggle("is-live", next !== "idle");
    form.classList.toggle("is-connecting", next === "connecting");
    form.classList.toggle("is-thinking", next === "thinking");
    form.classList.toggle("is-speaking", next === "speaking");
    const label = next === "idle" ? "Apna sawal likho" : next[0].toUpperCase() + next.slice(1) + "… · " + sessionId;
    if (next !== "idle") draft.placeholder = label;
    else if (!draft.value) draft.placeholder = "Apna sawal likho";
    status.textContent = label + (next === "idle" ? "" : "");
    button.setAttribute("aria-label", next === "idle" ? (draft.value.trim() ? "Send" : "Mic on") : "Mic off");
    logger.log("phase", { phase: next });
    emitVoiceState();
  }

  function fail(message) {
    stop("error");
    draft.placeholder = message + " (voice session " + sessionId + ")";
    status.textContent = draft.placeholder;
  }

  function bytesOf(b64) {
    try { return atob(b64).length; } catch { return 0; }
  }

  function pcm16(floats) {
    const out = new Int16Array(floats.length);
    for (let i = 0; i < floats.length; i += 1) {
      const sample = Math.max(-1, Math.min(1, floats[i]));
      out[i] = sample < 0 ? sample * 0x8000 : sample * 0x7fff;
    }
    return new Uint8Array(out.buffer);
  }

  function resample(input, from, to) {
    if (from === to) return input;
    const length = Math.max(1, Math.round(input.length * to / from));
    const out = new Float32Array(length);
    for (let i = 0; i < length; i += 1) {
      const pos = i * from / to;
      const left = Math.floor(pos);
      const right = Math.min(left + 1, input.length - 1);
      out[i] = input[left] + (input[right] - input[left]) * (pos - left);
    }
    return out;
  }

  function toBase64(bytes) {
    let text = "";
    for (let i = 0; i < bytes.length; i += 0x8000) {
      text += String.fromCharCode(...bytes.subarray(i, i + 0x8000));
    }
    return btoa(text);
  }

  function send(event) {
    if (!ws || ws.readyState !== WebSocket.OPEN) return;
    ws.send(JSON.stringify(event));
    if (event.type !== "input_audio_buffer.append") logger.client(event);
  }

  function stopPlayback(reason) {
    const dropped = sources.reduce((sum, source) => sum + (source.buffer?.duration || 0), 0);
    sources.forEach((source) => { try { source.stop(); } catch { /* already ended */ } });
    sources = [];
    playTime = 0;
    logger.log("play.stop", { reason, dropped_ms: Math.round(dropped * 1000) });
  }

  function playDelta(b64, responseId) {
    const raw = Uint8Array.from(atob(b64), (ch) => ch.charCodeAt(0));
    const view = new Int16Array(raw.buffer, raw.byteOffset, Math.floor(raw.byteLength / 2));
    const audio = new Float32Array(view.length);
    for (let i = 0; i < view.length; i += 1) audio[i] = view[i] / 32768;
    const buffer = ctx.createBuffer(1, audio.length, 24000);
    buffer.copyToChannel(audio, 0);
    const source = ctx.createBufferSource();
    source.buffer = buffer;
    const analyser = ensureOutputAnalyser();
    if (analyser) source.connect(analyser);
    else source.connect(ctx.destination);
    const when = playTime > ctx.currentTime ? playTime : ctx.currentTime + 0.15;
    if (responseStats && playTime && playTime < ctx.currentTime) responseStats.underruns += 1;
    source.start(when);
    playTime = when + buffer.duration;
    source.onended = () => {
      sources = sources.filter((item) => item !== source);
      if (!sources.length && phase === "speaking") setPhase("listening");
    };
    sources.push(source);
    if (responseStats) {
      responseStats.deltas += 1;
      responseStats.bytes += raw.byteLength;
      if (!responseStats.first) {
        responseStats.first = true;
        logger.log("audio.out.first", {
          response_id: responseId,
          bytes: raw.byteLength,
          since_response_created_ms: createdT ? Math.round(performance.now() - createdT) : null,
          since_speech_stopped_ms: speechStoppedT ? Math.round(performance.now() - speechStoppedT) : null,
          play_state: ctx.state,
        });
      }
    }
  }

  function flushPending() {
    if (!pending.length) return;
    logger.log("audio.flush", { chunks: pending.length });
    pending.splice(0).forEach((chunk) => send({ type: "input_audio_buffer.append", audio: chunk }));
  }

  async function startMic(stream) {
    const began = performance.now();
    micStream = stream;
    const track = micStream.getAudioTracks()[0];
    logger.log("mic.ok", { ms: Math.round(performance.now() - began), label: track?.label || "", settings: track?.getSettings?.() || {} });
    if (!ctx) ctx = new AudioContext();
    await ctx.resume();
    const code = `
      class Capture extends AudioWorkletProcessor {
        constructor() { super(); this.n = Math.round(sampleRate * 0.1); this.buf = new Float32Array(this.n); this.i = 0; }
        process(inputs) {
          const ch = inputs[0] && inputs[0][0];
          if (!ch) return true;
          for (let s = 0; s < ch.length; s += 1) {
            this.buf[this.i++] = ch[s];
            if (this.i >= this.n) { this.port.postMessage(this.buf); this.buf = new Float32Array(this.n); this.i = 0; }
          }
          return true;
        }
      }
      registerProcessor("capture", Capture);
    `;
    const url = URL.createObjectURL(new Blob([code], { type: "application/javascript" }));
    await ctx.audioWorklet.addModule(url);
    URL.revokeObjectURL(url);
    const source = ctx.createMediaStreamSource(micStream);
    inputAnalyser = ctx.createAnalyser();
    inputAnalyser.fftSize = 256;
    inputAnalyser.smoothingTimeConstant = 0.82;
    inputFreq = new Uint8Array(inputAnalyser.frequencyBinCount);
    inputTime = new Uint8Array(inputAnalyser.fftSize);
    source.connect(inputAnalyser);
    worklet = new AudioWorkletNode(ctx, "capture");
    worklet.port.onmessage = (event) => {
      const floats = event.data;
      let sum = 0;
      for (let i = 0; i < floats.length; i += 1) sum += floats[i] * floats[i];
      const rms = Math.sqrt(sum / floats.length);
      const pcm = pcm16(resample(floats, ctx.sampleRate, 24000));
      const encoded = toBase64(pcm);
      audioIn.chunks += 1;
      audioIn.bytes += pcm.byteLength;
      audioIn.rmsMax = Math.max(audioIn.rmsMax, rms);
      audioIn.rmsSum += rms;
      audioIn.windows += 1;
      if (opened && ws && ws.readyState === WebSocket.OPEN) send({ type: "input_audio_buffer.append", audio: encoded });
      else pending.push(encoded);
    };
    source.connect(worklet);
    logger.log("env", {
      ua: navigator.userAgent.slice(0, 180),
      mic_rate: ctx.sampleRate,
      mic_state: track?.readyState || "",
      play_rate: ctx.sampleRate,
      play_state: ctx.state,
      capture_frames: Math.round(ctx.sampleRate * 0.1),
      target_rate: 24000,
    });
  }

  let askOnly = false;
  let deskBrief = "";

  function speakingInstructions(brief) {
    return [
      "You are Xavier's AI desk assistant. Speak to one colleague in conversational Indian Hindi, with familiar English words like leads, calls and follow-up. Use aap. Start directly with the answer.",
      "Sound engaged and warm. Vary pitch and sentence length. Let your voice lift slightly on good news, soften on concerns and settle at the end of a thought. Pause for a short breath between topics. Give the most important number a little emphasis. Keep routine counts relaxed.",
      "For a full dashboard update, start with today's activity. Pause, then describe the current leads and admissions together in short sentences. Cover the scores and pending work. Close with one practical suggestion based on the most pressing fact. For a specific question, give just the requested detail cleanly. When asked about a student's call transcript or conversation, read the actual AI Counsellor and Student exchanges from the matching call in chronological order using only the transcript provided below.",
      "Speak in short, natural Hindi sentences. Use phrasing like ‘आज अब तक … लोगों ने पूछताछ की है’, ‘… में से … सीटें भर गई हैं’, ‘एक काम पहले कर लेते हैं…’. Insert only real values. Keep dashboard updates around 70 to 90 words, and share complete key exchanges when asked for a call transcript.",
      "Keep delivery cues and data definitions silent. Never mention overlapping categories unless asked. Do not translate labels literally or narrate stage directions. Avoid greetings, exaggerated praise, laughter and filler.",
      "Speak counts as Hindi words. Never invent numbers, trends, comparisons or completed actions. Distinguish today's activity from current totals. If something is unavailable, say so briefly. Never imply that a queued message was sent.",
      brief || "Dashboard figures are unavailable.",
    ].join("\n");
  }

  function sessionUpdate() {
    send({
      type: "session.update",
      session: {
        voice: nameBox.value || "ara",
        instructions: speakingInstructions(deskBrief),
        turn_detection: askOnly ? null : { type: "server_vad" },
        audio: {
          input: { format: { type: "audio/pcm", rate: 24000 }, transcription: { model: "grok-transcribe" } },
          output: { format: { type: "audio/pcm", rate: 24000 } },
        },
      },
    });
  }

  function finishSpoken() {
    const wait = () => {
      if (sources.length) {
        window.setTimeout(wait, 250);
        return;
      }
      stop("answered");
    };
    window.setTimeout(wait, 400);
  }

  function heardText(event) {
    const direct = typeof event.transcript === "string" ? event.transcript : "";
    const nested = event.item && event.item.content && event.item.content[0] && event.item.content[0].transcript;
    return String(direct || nested || "").trim();
  }

  async function start(text) {
    if (phase !== "idle") return;
    askOnly = Boolean(text);
    setPhase("connecting");
    draft.placeholder = text ? "Jawab aa raha hai…" : "Sun raha hoon…";
    status.textContent = draft.placeholder;
    logger.log("start", { url: "wss://api.x.ai/v1/realtime?model=grok-voice-latest", target_rate: 24000, mic: !text });
    const tokenStarted = performance.now();
    try {
      ctx = new AudioContext();
      const tokenPromise = fetch("/voice/token", {
        method: "POST",
        headers: { "Content-Type": "application/json", Accept: "application/json", "X-CSRF-TOKEN": csrf },
        body: JSON.stringify({ sessionId, path: window.location.pathname, question: text || "" }),
      });
      const micPromise = text
        ? Promise.resolve(null)
        : navigator.mediaDevices.getUserMedia({ audio: { echoCancellation: true, noiseSuppression: true } });
      const [tokenResponse, stream] = await Promise.all([tokenPromise, micPromise, ctx.resume()]).then((items) => [items[0], items[1]]);
      if (!tokenResponse.ok) {
        if (stream) stream.getTracks().forEach((track) => track.stop());
        const body = await tokenResponse.json().catch(() => ({}));
        throw new Error(body.error || "Voice sign-in failed");
      }
      const tokenBody = await tokenResponse.json();
      deskBrief = String(tokenBody.brief || "");
      logger.log("token.ok", { ms: Math.round(performance.now() - tokenStarted) });
      if (stream) await startMic(stream);
      logger.log("ws.connecting", {});
      const openedAt = performance.now();
      ws = new WebSocket("wss://api.x.ai/v1/realtime?model=grok-voice-latest", ["xai-client-secret." + tokenBody.token]);
      ws.addEventListener("open", () => {
        opened = true;
        logger.log("ws.open", { ms: Math.round(performance.now() - openedAt) });
        sessionUpdate();
        flushPending();
        setPhase("listening");
        if (text) {
          send({ type: "conversation.item.create", item: { type: "message", role: "user", content: [{ type: "input_text", text }] } });
          send({ type: "response.create" });
          setPhase("thinking");
        }
      });
      ws.addEventListener("message", (ev) => {
        let event;
        try { event = JSON.parse(String(ev.data)); } catch { return; }
        if (event.type === "response.output_audio.delta" || event.type === "response.audio.delta") {
          if (phase !== "speaking") setPhase("speaking");
          playDelta(event.delta, event.response_id || responseStats?.id || "");
          return;
        }
        logger.server(event);
        const spoken = heardText(event);
        if (spoken && /transcription|input_audio_transcription/.test(event.type || "")) {
          draft.value = spoken;
          form.classList.add("has-text");
        }
        if (event.type === "input_audio_buffer.speech_started") {
          stopPlayback("barge-in");
          setPhase("listening");
        } else if (event.type === "input_audio_buffer.speech_stopped") {
          speechStoppedT = performance.now();
          setPhase("thinking");
        } else if (event.type === "response.created") {
          createdT = performance.now();
          responseStats = { id: event.response?.id || "", deltas: 0, bytes: 0, underruns: 0, first: false, created: createdT };
          setPhase("thinking");
        } else if (event.type === "response.done") {
          const stats = responseStats;
          logger.log("audio.out", {
            response_id: stats?.id || "",
            status: event.response?.status || "",
            deltas: stats?.deltas || 0,
            bytes: stats?.bytes || 0,
            audio_ms: stats ? Math.round(stats.bytes / 2 / 24000 * 1000) : 0,
            wall_ms: stats ? Math.round(performance.now() - stats.created) : 0,
            underruns: stats?.underruns || 0,
          });
          if (askOnly) finishSpoken();
          else if (!sources.length) setPhase("listening");
        } else if (event.type === "error") {
          fail(event.error?.message || "Voice error");
        }
      });
      ws.addEventListener("error", () => logger.log("ws.error", {}));
      ws.addEventListener("close", (event) => {
        logger.log("ws.close", { code: event.code, reason: event.reason, wasClean: event.wasClean, by: phase === "idle" ? "client" : "server" });
        opened = false;
      });
    } catch (err) {
      logger.error(String(err.message || "").includes("sign-in") || String(err.message || "").includes("XAI_API_KEY") ? "token" : "mic", err, { ms: Math.round(performance.now() - tokenStarted) });
      const denied = err && (err.name === "NotAllowedError" || err.name === "NotFoundError");
      fail(denied ? "Mic allow karo, phir dubara dabao" : (err.message || "Voice could not start"));
    }
  }

  function stop(by) {
    logger.log("stop", { by: by || "client", phase });
    opened = false;
    pending = [];
    stopPlayback("stop");
    if (ws) {
      ws.close();
      ws = null;
    }
    if (worklet) {
      worklet.disconnect();
      worklet = null;
    }
    if (inputAnalyser) {
      try { inputAnalyser.disconnect(); } catch { /* ignore */ }
      inputAnalyser = null;
    }
    if (outputAnalyser) {
      try { outputAnalyser.disconnect(); } catch { /* ignore */ }
      outputAnalyser = null;
    }
    inputFreq = null;
    outputFreq = null;
    inputTime = null;
    outputTime = null;
    if (micStream) {
      micStream.getTracks().forEach((track) => track.stop());
      micStream = null;
    }
    setPhase("idle");
    logger.close();
  }

  audioInTimer = window.setInterval(() => {
    if (!audioIn.chunks) return;
    logger.log("audio.in", {
      chunks: audioIn.chunks,
      bytes: audioIn.bytes,
      rms_max: Number(audioIn.rmsMax.toFixed(4)),
      rms_avg: Number((audioIn.rmsSum / audioIn.windows).toFixed(4)),
      pending: pending.length,
      mic_state: micStream?.getAudioTracks?.()[0]?.readyState || "",
      phase,
    });
    audioIn = { chunks: 0, bytes: 0, rmsMax: 0, rmsSum: 0, windows: 0 };
  }, 2000);

  function voiceChanged() {
    try { localStorage.setItem("xavier.deskVoice", nameBox.value); } catch { /* optional */ }
    if (phase !== "idle") sessionUpdate();
  }
  kindBox.addEventListener("change", () => {
    paintVoices();
    voiceChanged();
  });
  nameBox.addEventListener("change", voiceChanged);
  draft.addEventListener("input", () => {
    form.classList.toggle("has-text", draft.value.trim().length > 0);
    if (phase === "idle") button.setAttribute("aria-label", draft.value.trim() ? "Send" : "Mic on");
  });
  button.addEventListener("click", () => {
    if (phase !== "idle") { stop("client"); return; }
    const text = draft.value.trim();
    draft.value = "";
    form.classList.remove("has-text");
    start(text);
  });
  form.addEventListener("submit", (event) => {
    event.preventDefault();
    button.click();
  });
  window.addEventListener("pagehide", () => { if (phase !== "idle") stop("client"); else logger.close(); });
})();
