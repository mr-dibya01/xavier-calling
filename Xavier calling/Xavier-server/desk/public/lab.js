(() => {
  const root = document.getElementById("lab-root");
  if (!root) return;

  const wsBase = root.dataset.wsBase || "ws://127.0.0.1:4001";
  const tokenUrl = root.dataset.tokenUrl;
  const leadUrl = root.dataset.leadUrl;
  const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute("content") || "";
  const leadSelect = document.getElementById("lab-lead");
  const languageSelect = document.getElementById("lab-language");
  const statusEl = document.getElementById("lab-status");
  const statusTextEl = document.getElementById("lab-status-text");
  const collegeEl = document.getElementById("lab-college");
  const turnsEl = document.getElementById("lab-turns");
  const draftEl = document.getElementById("lab-draft");
  const startBtn = document.getElementById("lab-start");
  const newBtn = document.getElementById("lab-new");
  const hangupBtn = document.getElementById("lab-hangup");
  const micButtons = [document.getElementById("lab-mic"), document.getElementById("lab-mic-2")].filter(Boolean);
  const ctxLeadEl = document.getElementById("lab-ctx-lead");
  const ctxLangEl = document.getElementById("lab-ctx-lang");
  const healthNoteEl = document.getElementById("lab-health-note");
  const retryBtn = document.getElementById("lab-health-retry");

  let socket = null;
  let listening = false;
  let connecting = false;
  let recorder = null;
  let callTimer = 0;
  let callStartedAt = 0;

  function setStatus(text, tone = "idle") {
    if (statusTextEl) statusTextEl.textContent = text;
    if (statusEl) statusEl.dataset.tone = tone;
  }

  function setBtnLabel(btn, text) {
    const label = btn?.querySelector(".lab-btn-label");
    if (label) label.textContent = text;
  }

  function syncControls() {
    const open = Boolean(socket && socket.readyState === WebSocket.OPEN);
    if (startBtn) {
      startBtn.disabled = connecting || open;
      setBtnLabel(startBtn, connecting ? "Connecting…" : "Start call");
    }
    if (hangupBtn) hangupBtn.disabled = !socket || socket.readyState === WebSocket.CLOSED;
    micButtons.forEach((btn) => {
      btn.classList.toggle("is-live", listening);
      btn.setAttribute("aria-pressed", listening ? "true" : "false");
      if (btn.id === "lab-mic") setBtnLabel(btn, listening ? "Stop" : "Speak");
      if (btn.id === "lab-mic-2") btn.setAttribute("aria-label", listening ? "Stop microphone" : "Speak");
    });
    if (draftEl) {
      draftEl.placeholder = listening
        ? "Listening… speak now, then tap Stop"
        : open || connecting
          ? "Type what the student says…"
          : "Type what the student says — Enter starts the call";
    }
  }

  function csrfHeaders() {
    return {
      "Content-Type": "application/json",
      Accept: "application/json",
      "X-CSRF-TOKEN": csrf,
      "X-Requested-With": "XMLHttpRequest",
    };
  }

  async function jsonPost(url, body) {
    const response = await fetch(url, {
      method: "POST",
      headers: csrfHeaders(),
      body: JSON.stringify(body),
    });
    const data = await response.json().catch(() => ({}));
    if (!response.ok) throw new Error(data.error || "Request failed.");
    return data;
  }

  function stopMic() {
    recorder?.stream.getTracks().forEach((track) => track.stop());
    if (recorder?.context) void recorder.context.close();
    recorder = null;
    listening = false;
    syncControls();
  }

  function startTimer() {
    stopTimer();
    callStartedAt = Date.now();
    const tick = () => {
      const s = Math.floor((Date.now() - callStartedAt) / 1000);
      setStatus(`On the line · ${Math.floor(s / 60)}:${String(s % 60).padStart(2, "0")}`, "live");
    };
    tick();
    callTimer = setInterval(tick, 500);
  }

  function stopTimer() {
    if (callTimer) clearInterval(callTimer);
    callTimer = 0;
  }

  function disconnect() {
    stopTimer();
    stopMic();
    if (socket) {
      if (socket.readyState === WebSocket.OPEN) {
        socket.send(JSON.stringify({ type: "stop" }));
      }
      socket.close();
    }
    socket = null;
    connecting = false;
    syncControls();
  }

  function restoreEmpty() {
    turnsEl.replaceChildren();
    const tpl = document.getElementById("lab-empty-template");
    if (tpl) turnsEl.appendChild(tpl.content.cloneNode(true));
  }

  function addTurn(role, text) {
    document.getElementById("lab-empty")?.remove();
    const article = document.createElement("article");
    article.className = `bubble ${role === "agent" ? "agent" : ""}`;
    const who = document.createElement("strong");
    who.textContent = role === "agent" ? "Priya" : "Student";
    const body = document.createElement("div");
    body.textContent = text;
    article.append(who, body);
    turnsEl.append(article);
    turnsEl.scrollTop = turnsEl.scrollHeight;
  }

  async function connect(leadId) {
    if (!leadId) {
      setStatus("Create or pick a student first.", "error");
      return;
    }
    disconnect();
    restoreEmpty();
    connecting = true;
    setStatus("Connecting…", "connecting");
    syncControls();
    let issued;
    try {
      issued = await jsonPost(tokenUrl, { leadId });
    } catch (error) {
      connecting = false;
      setStatus(error.message || "Could not connect.", "error");
      syncControls();
      throw error;
    }
    if (!issued.token) {
      connecting = false;
      setStatus(issued.error || "Voice lab is not configured.", "error");
      syncControls();
      return;
    }
    const language = languageSelect.value;
    const next = new WebSocket(
      `${wsBase}/lab?token=${encodeURIComponent(issued.token)}&leadId=${encodeURIComponent(leadId)}&language=${encodeURIComponent(language)}`
    );
    socket = next;
    let hadError = false;
    next.onopen = () => {
      connecting = false;
      startTimer();
      syncControls();
    };
    next.onclose = () => {
      connecting = false;
      stopTimer();
      stopMic();
      if (!hadError) setStatus("Call ended", "ended");
      syncControls();
    };
    next.onerror = () => {
      hadError = true;
      connecting = false;
      stopTimer();
      setStatus("Voice server is not reachable", "error");
      syncControls();
    };
    next.onmessage = (event) => {
      let message = {};
      try {
        message = JSON.parse(event.data);
      } catch {
        return;
      }
      if (message.type === "assistant" && message.text) addTurn("agent", message.text);
      if (message.type === "error" && message.message) setStatus(message.message, "error");
    };
    syncControls();
  }

  async function sendText() {
    const text = draftEl.value.trim();
    if (!text) return;
    const leadId = leadSelect.value;
    if (!socket || socket.readyState !== WebSocket.OPEN) await connect(leadId);
    const send = () => {
      if (!socket || socket.readyState !== WebSocket.OPEN) return;
      socket.send(JSON.stringify({ type: "text", text }));
      addTurn("student", text);
    };
    if (socket?.readyState === WebSocket.OPEN) send();
    else socket?.addEventListener("open", send, { once: true });
    draftEl.value = "";
  }

  async function toggleMic() {
    if (listening) {
      stopMic();
      return;
    }
    if (!socket || socket.readyState !== WebSocket.OPEN) await connect(leadSelect.value);
    const stream = await navigator.mediaDevices.getUserMedia({ audio: true });
    const context = new AudioContext();
    await context.audioWorklet.addModule("/pcm-worklet.js");
    const source = context.createMediaStreamSource(stream);
    const worklet = new AudioWorkletNode(context, "pcm-worklet");
    worklet.port.onmessage = (event) => {
      if (!socket || socket.readyState !== WebSocket.OPEN) return;
      const bytes = new Uint8Array(event.data);
      let binary = "";
      bytes.forEach((value) => {
        binary += String.fromCharCode(value);
      });
      socket.send(JSON.stringify({ type: "audio", pcm: btoa(binary) }));
    };
    source.connect(worklet);
    recorder = { context, worklet, stream };
    listening = true;
    syncControls();
  }

  async function createLead() {
    const map = { or: "OR", hi: "HI", en: "EN", auto: "AUTO" };
    const created = await jsonPost(leadUrl, { language: map[languageSelect.value] || "AUTO" });
    const option = document.createElement("option");
    option.value = created.id;
    option.textContent = created.phone ? `New student · ${created.phone}` : "New student · Test lead";
    option.dataset.language = languageSelect.value;
    option.selected = true;
    leadSelect.append(option);
    onLeadChange();
    await connect(created.id);
  }

  function updateLangChip() {
    const map = { or: "Odia", hi: "Hindi", en: "English", auto: "Auto-detect" };
    if (ctxLangEl) ctxLangEl.textContent = map[languageSelect.value] || languageSelect.value;
  }

  function onLeadChange() {
    const opt = leadSelect.selectedOptions?.[0];
    if (ctxLeadEl) ctxLeadEl.textContent = opt ? opt.textContent.trim() : "No lead selected";
    const lang = (opt?.dataset.language || "").toLowerCase();
    if (["or", "hi", "en", "auto"].includes(lang) && languageSelect.value !== lang) {
      languageSelect.value = lang;
    }
    updateLangChip();
  }

  function setHealth(key, dotState, text) {
    const dot = document.getElementById(`lab-health-${key}-dot`);
    const label = document.getElementById(`lab-health-${key}`);
    if (dot) dot.className = "lab-hdot " + (dotState || "");
    if (label) label.textContent = text;
  }

  async function loadHealth() {
    ["speech", "brain", "phone"].forEach((key) => setHealth(key, "loading", "Checking…"));
    if (healthNoteEl) healthNoteEl.textContent = "Checking voice server…";
    if (retryBtn) retryBtn.hidden = true;
    try {
      const response = await fetch(wsBase.replace(/^ws/, "http") + "/health");
      if (!response.ok) throw new Error("health " + response.status);
      const health = await response.json();
      if (health.collegeName && collegeEl) collegeEl.textContent = health.collegeName;
      setHealth("speech", health.sarvam ? "ok" : "warn", health.sarvam ? "Speech ready" : "Speech needs Sarvam key");
      setHealth("brain", health.llm ? "ok" : "warn", health.llm ? "Brain · model" : "Brain · desk rules");
      setHealth("phone", health.exotel ? "ok" : "warn", health.exotel ? "Phone · Exotel ready" : "Phone · not configured");
      if (healthNoteEl) {
        healthNoteEl.textContent = health.callingWindow
          ? "Inside calling hours."
          : "Outside calling hours — lab practice still works.";
      }
    } catch {
      setHealth("speech", "err", "Speech status unknown");
      setHealth("brain", "err", "Brain status unknown");
      setHealth("phone", "err", "Phone status unknown");
      if (healthNoteEl) healthNoteEl.textContent = "Voice server unreachable — check the voice service (port 4001), then retry.";
      if (retryBtn) retryBtn.hidden = false;
    }
  }

  if (!turnsEl.querySelector(".bubble")) restoreEmpty();
  onLeadChange();
  syncControls();
  void loadHealth();

  retryBtn?.addEventListener("click", () => { void loadHealth(); });
  leadSelect.addEventListener("change", onLeadChange);
  languageSelect.addEventListener("change", updateLangChip);
  document.querySelectorAll(".lab-chip").forEach((chip) => {
    chip.addEventListener("click", async () => {
      const text = chip.dataset.prompt || "";
      if (!text) return;
      if (socket && socket.readyState === WebSocket.OPEN) {
        draftEl.value = text;
        await sendText().catch((error) => setStatus(error.message, "error"));
        draftEl.focus();
      } else {
        draftEl.value = text;
        draftEl.focus();
      }
    });
  });
  startBtn?.addEventListener("click", () => {
    void connect(leadSelect.value).catch((error) => setStatus(error.message, "error"));
  });
  newBtn?.addEventListener("click", () => {
    void createLead().catch((error) => setStatus(error.message, "error"));
  });
  micButtons.forEach((btn) => {
    btn.addEventListener("click", () => {
      void toggleMic().catch((error) => setStatus(error.message || "Microphone was blocked.", "error"));
    });
  });
  hangupBtn?.addEventListener("click", disconnect);
  document.getElementById("lab-send")?.addEventListener("click", () => {
    void sendText().catch((error) => setStatus(error.message, "error"));
  });
  draftEl.addEventListener("keydown", (event) => {
    if (event.key === "Enter") {
      event.preventDefault();
      void sendText().catch((error) => setStatus(error.message, "error"));
    }
  });
  window.addEventListener("pagehide", () => {
    stopTimer();
    stopMic();
  });
})();
