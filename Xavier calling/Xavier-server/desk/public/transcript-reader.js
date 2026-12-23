(() => {
  let playingAudio = null;
  let activeReader = null;
  let globalToken = 0;
  let studioCtx = null;
  let studioInputGain = null;

  function ensureStudioGraph() {
    const Ctx = window.AudioContext || window.webkitAudioContext;
    if (!Ctx) return null;
    if (!studioCtx) {
      studioCtx = new Ctx();
      const lowWarm = studioCtx.createBiquadFilter();
      lowWarm.type = 'lowshelf';
      lowWarm.frequency.value = 210;
      lowWarm.gain.value = 1.8;

      const softAir = studioCtx.createBiquadFilter();
      softAir.type = 'highshelf';
      softAir.frequency.value = 6200;
      softAir.gain.value = -2.0;

      const leveler = studioCtx.createDynamicsCompressor();
      leveler.threshold.value = -18;
      leveler.knee.value = 18;
      leveler.ratio.value = 2.5;
      leveler.attack.value = 0.006;
      leveler.release.value = 0.14;

      studioInputGain = studioCtx.createGain();
      studioInputGain.gain.value = 1.05;
      studioInputGain.connect(lowWarm);
      lowWarm.connect(softAir);
      softAir.connect(leveler);
      leveler.connect(studioCtx.destination);
    }
    if (studioCtx.state === 'suspended') {
      studioCtx.resume().catch(() => {});
    }
    return studioCtx;
  }

  function attachStudioWarmth(audio) {
    if (!audio || audio._studioNode) return audio._studioNode || null;
    try {
      const ctx = ensureStudioGraph();
      if (!ctx || ctx.state !== 'running') return null;
      const srcNode = ctx.createMediaElementSource(audio);
      srcNode.connect(studioInputGain);
      audio._studioNode = srcNode;
      return srcNode;
    } catch {
      // Fall back transparently to direct HTMLAudio playback
      return null;
    }
  }

  const readerStates = new WeakMap();

  function csrfToken() {
    return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
  }

  function getState(reader) {
    if (!readerStates.has(reader)) {
      readerStates.set(reader, {
        playing: false,
        paused: false,
        segIndex: 0,
        audio: null,
        audioSpeaker: null,
        segments: null,
      });
    }
    return readerStates.get(reader);
  }

  function setStatus(reader, msg) {
    const el = reader?.querySelector('.tr-tts-status');
    if (el) el.textContent = msg;
  }

  function selectedSpeaker(reader) {
    return reader?.querySelector('.tr-voice-select')?.value || 'kavya';
  }

  function updateButtons(reader) {
    const st = getState(reader);
    const playBtn = reader.querySelector('.tr-play-btn');
    const restartBtn = reader.querySelector('.tr-restart-btn');
    if (playBtn) {
      if (st.playing) {
        playBtn.textContent = '⏸ Pause';
      } else if (st.paused) {
        playBtn.textContent = '▶ Resume';
      } else {
        playBtn.textContent = '▶ Play Realistic Voice';
      }
    }
    if (restartBtn) {
      const show = st.playing || st.paused;
      restartBtn.hidden = !show;
      restartBtn.style.display = show ? 'inline-flex' : 'none';
    }
  }

  function highlightLine(reader, lineEl) {
    reader.querySelectorAll('.tr-line').forEach((el) => {
      el.style.background = el === lineEl ? '#dbeafe' : '';
    });
  }

  function resetReader(reader) {
    const st = getState(reader);
    globalToken += 1;
    if (st.audio) {
      try { st.audio._studioNode?.disconnect(); } catch {}
      st.audio.pause();
      st.audio.src = '';
      st.audio = null;
    }
    st.audioSpeaker = null;
    st.playing = false;
    st.paused = false;
    st.segIndex = 0;
    window.speechSynthesis?.cancel();
    highlightLine(reader, null);
    setStatus(reader, '48kHz Studio Conversational Voice · Tap any line to play');
    updateButtons(reader);
    if (activeReader === reader) activeReader = null;
  }

  function pauseReader(reader) {
    const st = getState(reader);
    if (!st.playing) return;
    globalToken += 1;
    if (st.audio && !st.audio.ended) {
      st.audio.pause();
    }
    window.speechSynthesis?.cancel();
    st.playing = false;
    st.paused = true;
    setStatus(reader, 'Paused — tap Resume to continue from here');
    updateButtons(reader);
  }

  function chunkSentences(text, maxLen = 400) {
    const clean = text.trim();
    if (clean.length <= maxLen) return [clean];
    const parts = clean.split(/(?<=[।.?!])\s+/u);
    const chunks = [];
    let current = '';
    for (const part of parts) {
      if (!part) continue;
      if ((current + ' ' + part).trim().length <= maxLen) {
        current = (current + ' ' + part).trim();
      } else {
        if (current) chunks.push(current);
        current = part.length <= maxLen ? part : part.slice(0, maxLen);
      }
    }
    if (current) chunks.push(current);
    return chunks.length ? chunks : [clean.slice(0, maxLen)];
  }

  function parseLine(el) {
    const text = (el.textContent || '').replace(/^(Agent|Customer|AGENT|STUDENT):\s*/i, '').trim();
    const role = el.dataset.role === 'customer' ? 'customer' : 'agent';
    return { text, role };
  }

  function buildSegments(reader) {
    const lines = Array.from(reader.querySelectorAll('.tr-line'));
    const segments = [];
    lines.forEach((el, lineIdx) => {
      const { text, role } = parseLine(el);
      if (!text) return;
      chunkSentences(text).forEach((chunk) => {
        segments.push({ el, lineIdx, text: chunk, role });
      });
    });
    return segments;
  }

  async function fetchSarvamAudio(text, role, speaker) {
    const res = await fetch('/employee/tts/speak', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        'X-CSRF-TOKEN': csrfToken(),
      },
      body: JSON.stringify({ text, role, speaker }),
    });
    if (!res.ok) return null;
    const data = await res.json();
    return data?.ok && data?.audio ? `data:${data.mime || 'audio/wav'};base64,${data.audio}` : null;
  }

  async function playFrom(reader, startSegIdx, resumeCurrentAudio = false) {
    playingAudio?.pause();
    if (activeReader && activeReader !== reader) {
      resetReader(activeReader);
    }

    const st = getState(reader);
    if (!st.segments) st.segments = buildSegments(reader);
    const segments = st.segments;
    if (!segments.length) return;

    activeReader = reader;
    st.playing = true;
    st.paused = false;
    st.segIndex = Math.max(0, Math.min(startSegIdx, segments.length - 1));
    const token = ++globalToken;
    updateButtons(reader);

    const speaker = selectedSpeaker(reader);
    try {
      const ctx = ensureStudioGraph();
      if (ctx && ctx.state === 'suspended') await ctx.resume();
    } catch {}
    let prefetched = null;

    for (let i = st.segIndex; i < segments.length; i += 1) {
      if (token !== globalToken) return;
      st.segIndex = i;
      const { el, text, role } = segments[i];

      highlightLine(reader, el);
      el.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
      const labelMap = {
        grok_ara: 'Kavya Studio',
        grok_eve: 'Kavya Expressive',
        ishita_lively: 'Ishita Lively',
        ishita_studio: 'Ishita Studio',
      };
      const prettyName = labelMap[speaker] || `${speaker.charAt(0).toUpperCase() + speaker.slice(1)}`;
      const label = role === 'agent'
        ? `${prettyName} (Counsellor)`
        : 'Student';
      setStatus(reader, `Speaking: ${label}...`);

      // Resume mid-sentence audio if paused in the same voice
      if (resumeCurrentAudio && i === startSegIdx && st.audio && st.audioSpeaker === speaker && !st.audio.ended) {
        resumeCurrentAudio = false;
        if (i + 1 < segments.length) {
          const nxt = segments[i + 1];
          prefetched = {
            index: i + 1,
            promise: fetchSarvamAudio(nxt.text, nxt.role, speaker).catch(() => null),
          };
        }
        const finished = await new Promise((resolve) => {
          if (token !== globalToken) return resolve(false);
          const audio = st.audio;
          audio.onended = () => resolve(true);
          audio.onerror = () => resolve(true);
          audio.play().catch(() => resolve(true));
        });
        if (!finished || token !== globalToken) return;
        st.audio = null;
        if (i + 1 < segments.length) {
          await new Promise((r) => setTimeout(r, 120));
        }
        continue;
      }
      resumeCurrentAudio = false;

      if (st.audio) {
        st.audio.pause();
        st.audio.src = '';
        st.audio = null;
      }

      let src = null;
      try {
        src = prefetched && prefetched.index === i
          ? await prefetched.promise
          : await fetchSarvamAudio(text, role, speaker);
      } catch {
        src = null;
      }
      if (token !== globalToken) return;

      if (i + 1 < segments.length) {
        const nxt = segments[i + 1];
        prefetched = {
          index: i + 1,
          promise: fetchSarvamAudio(nxt.text, nxt.role, speaker).catch(() => null),
        };
      }

      if (src) {
        const finished = await new Promise((resolve) => {
          if (token !== globalToken) return resolve(false);
          const audio = new Audio(src);
          const node = attachStudioWarmth(audio);
          const finish = () => {
            try { node?.disconnect(); } catch {}
            resolve(true);
          };
          st.audio = audio;
          st.audioSpeaker = speaker;
          audio.onended = finish;
          audio.onerror = finish;
          audio.play().catch(finish);
        });
        if (!finished || token !== globalToken) return;
        st.audio = null;
      } else if (window.speechSynthesis) {
        await new Promise((resolve) => {
          if (token !== globalToken) return resolve();
          const utter = new SpeechSynthesisUtterance(text);
          utter.lang = /[\u0B00-\u0B7F]/.test(text) ? 'or-IN' : (/[\u0900-\u097F]/.test(text) ? 'hi-IN' : 'en-IN');
          utter.rate = 0.95;
          utter.onend = () => resolve();
          utter.onerror = () => resolve();
          window.speechSynthesis.speak(utter);
        });
        if (token !== globalToken) return;
      }

      if (token !== globalToken) return;
      if (i + 1 < segments.length) {
        const nextRole = segments[i + 1].role;
        const turnPauseMs = nextRole !== role ? 320 : 135;
        await new Promise((r) => setTimeout(r, turnPauseMs));
      }
    }

    if (token === globalToken) {
      resetReader(reader);
    }
  }

  document.querySelectorAll('.tr-original audio').forEach((audio) => {
    const status = audio.parentElement.querySelector('[role=status]');
    audio.addEventListener('play', () => {
      if (activeReader) pauseReader(activeReader);
      if (playingAudio !== audio) playingAudio?.pause();
      playingAudio = audio;
      if (status) status.textContent = '';
    });
    audio.addEventListener('error', () => {
      if (status) status.textContent = 'Original recording unavailable.';
    });
    audio.closest('details')?.addEventListener('toggle', (event) => {
      if (!event.target.open) audio.pause();
    });
  });

  document.querySelectorAll('.tr-reader').forEach((reader) => {
    const playBtn = reader.querySelector('.tr-play-btn');
    const restartBtn = reader.querySelector('.tr-restart-btn');
    const voiceSelect = reader.querySelector('.tr-voice-select');

    playBtn?.addEventListener('click', () => {
      const st = getState(reader);
      if (st.playing) {
        pauseReader(reader);
      } else if (st.paused) {
        playFrom(reader, st.segIndex, true);
      } else {
        playFrom(reader, 0, false);
      }
    });

    restartBtn?.addEventListener('click', () => {
      resetReader(reader);
      playFrom(reader, 0, false);
    });

    voiceSelect?.addEventListener('change', () => {
      const st = getState(reader);
      if (st.playing) {
        const idx = st.segIndex;
        if (st.audio) {
          st.audio.pause();
          st.audio.src = '';
          st.audio = null;
        }
        playFrom(reader, idx, false);
      } else if (st.paused && st.audio) {
        st.audio.src = '';
        st.audio = null;
        st.audioSpeaker = null;
      }
    });

    reader.querySelectorAll('.tr-line').forEach((lineEl) => {
      lineEl.addEventListener('mouseenter', () => {
        const st = getState(reader);
        const cur = st.segments?.[st.segIndex]?.el;
        if (cur !== lineEl || (!st.playing && !st.paused)) {
          lineEl.style.background = '#f1f5f9';
        }
      });
      lineEl.addEventListener('mouseleave', () => {
        const st = getState(reader);
        const cur = st.segments?.[st.segIndex]?.el;
        lineEl.style.background = (st.playing || st.paused) && cur === lineEl ? '#dbeafe' : '';
      });
      lineEl.addEventListener('click', () => {
        const st = getState(reader);
        if (!st.segments) st.segments = buildSegments(reader);
        const idx = st.segments.findIndex((seg) => seg.el === lineEl);
        if (idx === -1) return;
        if (st.audio) {
          st.audio.pause();
          st.audio.src = '';
          st.audio = null;
        }
        globalToken += 1;
        playFrom(reader, idx, false);
      });
    });

    reader.closest('details')?.addEventListener('toggle', (event) => {
      if (!event.target.open) {
        const st = getState(reader);
        if (st.playing) pauseReader(reader);
      }
    });
  });

  window.addEventListener('pagehide', () => {
    playingAudio?.pause();
    if (activeReader) resetReader(activeReader);
  });
})();
