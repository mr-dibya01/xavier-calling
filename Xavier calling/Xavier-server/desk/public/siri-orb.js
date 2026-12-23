(() => {
  const canvas = document.getElementById("siri-voice-orb");
  if (!canvas || canvas.dataset.orbReady) return;
  canvas.dataset.orbReady = "1";

  const stage = canvas.closest(".siri-orb-stage");
  const host = canvas.closest("[data-orb-host], .floor-card.calls, .mv-live");
  const reducedMotion = Boolean(window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches);

  const VERT_SRC = `
    attribute vec2 aPos;
    varying vec2 vUv;
    void main() {
      vUv = aPos * 0.5 + 0.5;
      gl_Position = vec4(aPos, 0.0, 1.0);
    }
  `;

  const FRAG_SRC = `
    precision highp float;
    varying vec2 vUv;

    uniform float uTime;
    uniform float uAmp;
    uniform float uLow;
    uniform float uMid;
    uniform float uHigh;
    uniform float uDial;
    uniform float uListen;
    uniform float uSpeak;
    uniform float uIdle;

    const float PI = 3.14159265359;

    float hash21(vec2 p) {
      p = fract(p * vec2(123.34, 456.21));
      p += dot(p, p + 45.32);
      return fract(p.x * p.y);
    }

    float noise2(vec2 p) {
      vec2 i = floor(p);
      vec2 f = fract(p);
      vec2 u = f * f * (3.0 - 2.0 * f);
      float a = hash21(i);
      float b = hash21(i + vec2(1.0, 0.0));
      float c = hash21(i + vec2(0.0, 1.0));
      float d = hash21(i + vec2(1.0, 1.0));
      return mix(mix(a, b, u.x), mix(c, d, u.x), u.y);
    }

    float fbm(vec2 p) {
      float v = 0.0;
      float amp = 0.5;
      mat2 rot = mat2(0.80, -0.60, 0.60, 0.80);
      for (int i = 0; i < 4; i++) {
        v += amp * noise2(p);
        p = rot * p * 2.04 + vec2(1.7, 9.2);
        amp *= 0.5;
      }
      return v;
    }

    mat2 rot2(float a) {
      float c = cos(a);
      float s = sin(a);
      return mat2(c, -s, s, c);
    }

    void main() {
      vec2 p = (vUv - 0.5) * 2.0;
      float rawR = length(p);
      float angle = atan(p.y, p.x);

      // Rhythmic dialing pulse + speaking amplitude expansion
      float dialPulse = 0.5 + 0.5 * sin(uTime * 3.4);
      float baseRadius = mix(0.54, 0.60, 1.0 - uIdle)
        + uDial * (0.036 * dialPulse)
        + uListen * (0.022 + uAmp * 0.045)
        + uSpeak * (0.035 + uAmp * 0.115);

      // Organic liquid boundary deformation
      float waveFreq1 = sin(angle * 3.0 + uTime * 2.2) * (0.014 * uListen + (0.024 + uLow * 0.055) * uSpeak);
      float waveFreq2 = cos(angle * 5.0 - uTime * 3.1) * (0.008 * uListen + (0.015 + uMid * 0.042) * uSpeak);
      float waveFreq3 = sin(angle * 7.0 + uTime * 4.3) * ((0.008 + uHigh * 0.026) * uSpeak);
      float organicNoise = (fbm(p * 2.4 + vec2(uTime * 0.35, -uTime * 0.28)) - 0.5)
        * (0.012 * uDial + 0.022 * uListen + (0.035 + uAmp * 0.075) * uSpeak);

      float deformedRadius = baseRadius + waveFreq1 + waveFreq2 + waveFreq3 + organicNoise;
      float dist = rawR - deformedRadius;

      // Smooth anti-aliased sphere mask
      float sphereMask = 1.0 - smoothstep(-0.016, 0.016, dist);

      // 3D normal on the liquid sphere
      float normR = clamp(rawR / max(deformedRadius, 0.001), 0.0, 1.0);
      float nz = sqrt(max(0.0, 1.0 - normR * normR));
      vec3 normal = normalize(vec3(p / max(deformedRadius, 0.001), nz));

      // Palette: Electric Blue, Cyan, Violet, Magenta, Soft White
      vec3 electricBlue = vec3(0.145, 0.388, 0.922);
      vec3 cyanGlow     = vec3(0.024, 0.714, 0.831);
      vec3 skyCyan      = vec3(0.220, 0.741, 0.973);
      vec3 violetCore   = vec3(0.486, 0.227, 0.929);
      vec3 magentaSilk  = vec3(0.925, 0.282, 0.600);
      vec3 softWhite    = vec3(0.973, 0.984, 1.000);
      vec3 deepBase     = mix(vec3(0.095, 0.195, 0.480), vec3(0.055, 0.085, 0.245), 1.0 - uIdle);

      // Internal flowing coordinates
      vec2 flowUv = normal.xy * (1.25 - 0.18 * uAmp * uSpeak);
      vec2 r1 = rot2(uTime * (0.28 + 0.55 * uSpeak + 0.18 * uListen)) * flowUv;
      vec2 r2 = rot2(-uTime * (0.22 + 0.45 * uSpeak + 0.14 * uDial) + 1.4) * flowUv;

      float f1 = fbm(r1 * 2.3 + vec2(uTime * 0.16, -uTime * 0.12));
      float f2 = fbm(r2 * 2.8 + vec2(-uTime * 0.18, uTime * 0.14) + f1 * 1.1);

      // Flowing audio-reactive caustic ribbons inside the 3D sphere
      float ribbonA = exp(-pow((r1.y + (f1 - 0.5) * (0.65 + uAmp * 0.75 * uSpeak)) * 4.2, 2.0));
      float ribbonB = exp(-pow((r2.x + (f2 - 0.5) * (0.62 + uMid * 0.80 * uSpeak)) * 4.5, 2.0));
      float ribbonC = exp(-pow((length(flowUv) * 0.6 - 0.24 + (f1 - f2) * 0.35) * 5.0, 2.0));

      // State-aware color blending (calm cyan-blue for listening, full spectrum for speaking, serene blue-cyan for idle)
      float magentaMix = clamp(uSpeak * (0.72 + 0.28 * uMid) + uDial * 0.35 + uIdle * 0.08, 0.0, 1.0);
      float violetMix  = clamp(uSpeak * 0.85 + uDial * 0.65 + uListen * 0.22 + uIdle * 0.22, 0.0, 1.0);
      float cyanMix    = clamp(uListen * 1.05 + uSpeak * 0.90 + uDial * 0.65 + uIdle * 0.60, 0.0, 1.0);

      vec3 idleTint = mix(vec3(0.145, 0.388, 0.922), vec3(0.220, 0.741, 0.973), 0.45);
      vec3 inner = mix(deepBase, idleTint * 0.68, uIdle);
      inner = mix(inner, electricBlue, smoothstep(0.15, 0.85, f1) * 0.85);
      inner += cyanGlow * ribbonA * (0.50 + 0.65 * uListen + 0.55 * uLow) * cyanMix;
      inner += violetCore * ribbonB * (0.48 + 0.55 * uMid) * violetMix;
      inner += magentaSilk * ribbonC * (0.46 + 0.70 * uHigh) * magentaMix;

      // Soft white luminous core swirl
      float coreSwirl = smoothstep(0.56, 0.94, ribbonA * 0.55 + ribbonB * 0.55 + (1.0 - normR) * 0.32);
      inner = mix(inner, softWhite, coreSwirl * (0.20 + 0.42 * uAmp * uSpeak + 0.16 * uListen + 0.10 * uIdle));

      // Flowing liquid particles suspended inside & skimming the orb surface
      float particles = 0.0;
      float activeEnergy = max(max(uDial * 0.45, uListen * 0.75), uSpeak * (0.75 + uAmp * 0.65));
      for (int i = 0; i < 8; i++) {
        float fi = float(i);
        float speed = (0.45 + 0.11 * fi) * (0.35 + activeEnergy * 0.95);
        float orbit = (0.16 + 0.34 * fract(fi * 0.371)) * (1.0 + uAmp * 0.14 * uSpeak);
        float phase = fi * 1.93 + uTime * speed * (mod(fi, 2.0) == 0.0 ? 1.0 : -1.0);
        vec2 pPos = vec2(cos(phase) * orbit, sin(phase * 1.18 + fi * 0.4) * orbit * 0.86);
        float dPart = length(p - pPos);
        float pSize = mix(0.022, 0.044, fract(fi * 0.618)) * (1.0 + uHigh * 0.4 * uSpeak);
        particles += smoothstep(pSize, 0.0, dPart) * (0.16 + 0.62 * activeEnergy);
      }
      vec3 particleColor = mix(skyCyan, softWhite, 0.60);
      inner += particleColor * particles * 0.65;

      // 3D Fresnel glass rim & top-left specular highlight
      float fresnel = pow(1.0 - nz, 2.6);
      vec3 rimColor = mix(mix(electricBlue, skyCyan, 0.62), mix(violetCore, magentaSilk, 0.45), 0.35 * uSpeak + 0.2 * uDial);
      inner += rimColor * fresnel * (0.55 + 0.35 * uAmp + 0.22 * uListen);

      vec3 lightDir = normalize(vec3(-0.48, 0.56, 0.68));
      vec3 viewDir = vec3(0.0, 0.0, 1.0);
      vec3 halfVec = normalize(lightDir + viewDir);
      float spec = pow(max(dot(normal, halfVec), 0.0), 28.0);
      inner += softWhite * spec * (0.45 + 0.18 * uIdle);

      // Soft outer atmospheric bloom tailored for light #dbeafe card (true premultiplied light halo)
      float bloomDist = max(0.0, dist);
      float edgeFade = 1.0 - smoothstep(0.72, 0.98, rawR);
      float bloom = exp(-bloomDist * mix(11.0, 6.8, uSpeak * 0.85 + uListen * 0.45 + uDial * 0.35))
        * (0.14 * uIdle + 0.32 * uDial + 0.36 * uListen + (0.42 + uAmp * 0.32) * uSpeak)
        * edgeFade;
      vec3 bloomColor = mix(
        mix(electricBlue, skyCyan, 0.62),
        mix(violetCore, magentaSilk, 0.38),
        uSpeak * 0.55 + uDial * 0.35
      );
      bloomColor = mix(bloomColor, softWhite, 0.22);

      vec3 finalRgb = mix(bloomColor, clamp(inner, 0.0, 1.0), sphereMask);
      float alpha = clamp(max(sphereMask, bloom), 0.0, 1.0) * edgeFade;
      alpha *= mix(1.0, 0.86, uIdle * (1.0 - sphereMask * 0.12));

      gl_FragColor = vec4(finalRgb * alpha, alpha);
    }
  `;

  function compileShader(gl, type, source) {
    const shader = gl.createShader(type);
    if (!shader) return null;
    gl.shaderSource(shader, source);
    gl.compileShader(shader);
    if (!gl.getShaderParameter(shader, gl.COMPILE_STATUS)) {
      gl.deleteShader(shader);
      return null;
    }
    return shader;
  }

  function createWebGlRenderer(el) {
    const gl = el.getContext("webgl2", { alpha: true, antialias: true, premultipliedAlpha: true, powerPreference: "high-performance" })
      || el.getContext("webgl", { alpha: true, antialias: true, premultipliedAlpha: true, powerPreference: "high-performance" });
    if (!gl) return null;

    const vs = compileShader(gl, gl.VERTEX_SHADER, VERT_SRC);
    const fs = compileShader(gl, gl.FRAGMENT_SHADER, FRAG_SRC);
    if (!vs || !fs) return null;

    const program = gl.createProgram();
    if (!program) return null;
    gl.attachShader(program, vs);
    gl.attachShader(program, fs);
    gl.linkProgram(program);
    gl.deleteShader(vs);
    gl.deleteShader(fs);
    if (!gl.getProgramParameter(program, gl.LINK_STATUS)) {
      gl.deleteProgram(program);
      return null;
    }

    const buffer = gl.createBuffer();
    gl.bindBuffer(gl.ARRAY_BUFFER, buffer);
    gl.bufferData(gl.ARRAY_BUFFER, new Float32Array([-1, -1, 1, -1, -1, 1, 1, 1]), gl.STATIC_DRAW);

    const aPos = gl.getAttribLocation(program, "aPos");
    const locs = {
      uTime: gl.getUniformLocation(program, "uTime"),
      uAmp: gl.getUniformLocation(program, "uAmp"),
      uLow: gl.getUniformLocation(program, "uLow"),
      uMid: gl.getUniformLocation(program, "uMid"),
      uHigh: gl.getUniformLocation(program, "uHigh"),
      uDial: gl.getUniformLocation(program, "uDial"),
      uListen: gl.getUniformLocation(program, "uListen"),
      uSpeak: gl.getUniformLocation(program, "uSpeak"),
      uIdle: gl.getUniformLocation(program, "uIdle"),
    };

    return {
      kind: "webgl",
      render(state) {
        gl.viewport(0, 0, el.width, el.height);
        gl.clearColor(0, 0, 0, 0);
        gl.clear(gl.COLOR_BUFFER_BIT);
        gl.enable(gl.BLEND);
        gl.blendFunc(gl.ONE, gl.ONE_MINUS_SRC_ALPHA);
        gl.useProgram(program);
        gl.bindBuffer(gl.ARRAY_BUFFER, buffer);
        gl.enableVertexAttribArray(aPos);
        gl.vertexAttribPointer(aPos, 2, gl.FLOAT, false, 0, 0);

        gl.uniform1f(locs.uTime, state.time);
        gl.uniform1f(locs.uAmp, state.amp);
        gl.uniform1f(locs.uLow, state.low);
        gl.uniform1f(locs.uMid, state.mid);
        gl.uniform1f(locs.uHigh, state.high);
        gl.uniform1f(locs.uDial, state.dial);
        gl.uniform1f(locs.uListen, state.listen);
        gl.uniform1f(locs.uSpeak, state.speak);
        gl.uniform1f(locs.uIdle, state.idle);

        gl.drawArrays(gl.TRIANGLE_STRIP, 0, 4);
      },
      clear() {
        gl.viewport(0, 0, el.width, el.height);
        gl.clearColor(0, 0, 0, 0);
        gl.clear(gl.COLOR_BUFFER_BIT);
      },
      destroy() {
        try {
          if (buffer) gl.deleteBuffer(buffer);
          if (program) gl.deleteProgram(program);
        } catch { /* ignore */ }
      },
    };
  }

  function createCanvas2DRenderer(el) {
    const ctx = el.getContext("2d");
    if (!ctx) return null;
    const particles = Array.from({ length: 12 }, (_, idx) => ({
      phase: idx * 1.17,
      speed: 0.55 + (idx % 4) * 0.2,
      orbit: 0.28 + (idx % 5) * 0.11,
      size: 1.5 + (idx % 3) * 0.9,
    }));

    return {
      kind: "2d",
      render(state) {
        const w = el.width;
        const h = el.height;
        const cx = w * 0.5;
        const cy = h * 0.5;
        const maxR = Math.min(w, h) * 0.5;
        ctx.clearRect(0, 0, w, h);

        const dialPulse = 0.5 + 0.5 * Math.sin(state.time * 3.4);
        const radius = maxR * (
          0.54 * state.idle +
          (0.60 + 0.036 * dialPulse) * state.dial +
          (0.61 + 0.04 * state.amp) * state.listen +
          (0.63 + 0.11 * state.amp) * state.speak
        );

        // Soft outer bloom
        const bloomR = radius * (1.28 + 0.22 * state.speak + 0.16 * state.amp);
        const bloomGrad = ctx.createRadialGradient(cx, cy, radius * 0.45, cx, cy, bloomR);
        const bloomAlpha = 0.14 * state.idle + 0.28 * state.dial + 0.32 * state.listen + (0.38 + 0.25 * state.amp) * state.speak;
        bloomGrad.addColorStop(0, `rgba(56, 189, 248, ${bloomAlpha.toFixed(3)})`);
        bloomGrad.addColorStop(0.55, `rgba(124, 58, 237, ${(bloomAlpha * 0.55).toFixed(3)})`);
        bloomGrad.addColorStop(1, "rgba(236, 72, 153, 0)");
        ctx.fillStyle = bloomGrad;
        ctx.beginPath();
        ctx.arc(cx, cy, bloomR, 0, Math.PI * 2);
        ctx.fill();

        // Organic morphed contour
        const points = 64;
        ctx.save();
        ctx.beginPath();
        for (let i = 0; i <= points; i += 1) {
          const a = (i / points) * Math.PI * 2;
          const wave =
            Math.sin(a * 3 + state.time * 2.3) * (0.014 * state.listen + (0.025 + state.low * 0.055) * state.speak) +
            Math.cos(a * 5 - state.time * 3.1) * (0.008 * state.listen + (0.016 + state.mid * 0.04) * state.speak);
          const r = radius * (1 + wave);
          const x = cx + Math.cos(a) * r;
          const y = cy + Math.sin(a) * r;
          if (i === 0) ctx.moveTo(x, y);
          else ctx.lineTo(x, y);
        }
        ctx.closePath();
        ctx.clip();

        const baseGrad = ctx.createRadialGradient(cx - radius * 0.25, cy - radius * 0.25, radius * 0.1, cx, cy, radius * 1.15);
        baseGrad.addColorStop(0, "#38bdf8");
        baseGrad.addColorStop(0.45, "#2563eb");
        baseGrad.addColorStop(0.8, state.listen > 0.5 ? "#0284c7" : "#7c3aed");
        baseGrad.addColorStop(1, "#1e1b4b");
        ctx.fillStyle = baseGrad;
        ctx.fillRect(0, 0, w, h);

        ctx.globalCompositeOperation = "lighter";
        const drawRibbon = (ang, col, scale) => {
          const rx = cx + Math.cos(ang) * radius * 0.26;
          const ry = cy + Math.sin(ang * 1.2) * radius * 0.24;
          const g = ctx.createRadialGradient(rx, ry, 0, rx, ry, radius * scale);
          g.addColorStop(0, col);
          g.addColorStop(1, "rgba(255,255,255,0)");
          ctx.fillStyle = g;
          ctx.beginPath();
          ctx.arc(rx, ry, radius * scale, 0, Math.PI * 2);
          ctx.fill();
        };

        drawRibbon(state.time * 0.9, "rgba(6, 182, 212, 0.55)", 0.85);
        drawRibbon(-state.time * 0.7 + 2.1, `rgba(236, 72, 153, ${(0.12 + 0.45 * state.speak + 0.22 * state.dial).toFixed(3)})`, 0.78);
        drawRibbon(state.time * 0.55 + 4.2, "rgba(248, 250, 252, 0.34)", 0.52);

        const activeEnergy = Math.max(state.dial * 0.4, state.listen * 0.7, state.speak * (0.75 + state.amp * 0.6));
        if (activeEnergy > 0.05) {
          for (const part of particles) {
            const ang = part.phase + state.time * part.speed * (0.4 + activeEnergy);
            const px = cx + Math.cos(ang) * radius * part.orbit;
            const py = cy + Math.sin(ang * 1.15) * radius * part.orbit * 0.88;
            ctx.fillStyle = `rgba(248, 250, 252, ${(0.28 * activeEnergy).toFixed(3)})`;
            ctx.beginPath();
            ctx.arc(px, py, part.size * (w / 136), 0, Math.PI * 2);
            ctx.fill();
          }
        }
        ctx.restore();

        // Glass specular rim
        ctx.strokeStyle = "rgba(248, 250, 252, 0.36)";
        ctx.lineWidth = Math.max(1, w * 0.012);
        ctx.beginPath();
        ctx.arc(cx, cy, radius * 0.98, -Math.PI * 0.88, -Math.PI * 0.15);
        ctx.stroke();
      },
      clear() {
        ctx.clearRect(0, 0, el.width, el.height);
      },
      destroy() {},
    };
  }

  let renderer = createWebGlRenderer(canvas) || createCanvas2DRenderer(canvas);
  if (!renderer) return;

  let customAnalyser = null;
  let customFreq = null;
  let customTime = null;

  let voicePhase = "idle";
  let feedMode = "idle";
  let manualOverride = null;
  let rafId = 0;
  let lastFrameMs = 0;
  let animTime = 0;
  let settleLeft = 0;

  const current = {
    amp: 0,
    low: 0,
    mid: 0,
    high: 0,
    dial: 0,
    listen: 0,
    speak: 0,
    idle: 1,
  };

  function resolveTargetState() {
    if (manualOverride) return manualOverride;
    if (voicePhase === "speaking") return "speaking";
    if (voicePhase === "listening") return "listening";
    if (voicePhase === "connecting" || voicePhase === "thinking") return "dialing";
    if (feedMode === "speaking") return "speaking";
    if (feedMode === "dialing") return "dialing";
    return "idle";
  }

  function sampleAudio(targetState) {
    let low = 0;
    let mid = 0;
    let high = 0;
    let rms = 0;

    if (customAnalyser) {
      if (!customFreq || customFreq.length !== customAnalyser.frequencyBinCount) {
        customFreq = new Uint8Array(customAnalyser.frequencyBinCount);
      }
      if (!customTime || customTime.length !== customAnalyser.fftSize) {
        customTime = new Uint8Array(customAnalyser.fftSize);
      }
      customAnalyser.getByteFrequencyData(customFreq);
      customAnalyser.getByteTimeDomainData(customTime);
      const len = customFreq.length;
      const lowEnd = Math.max(1, Math.floor(len * 0.14));
      const midEnd = Math.max(lowEnd + 1, Math.floor(len * 0.45));
      for (let i = 0; i < len; i += 1) {
        const v = customFreq[i] / 255;
        if (i < lowEnd) low += v;
        else if (i < midEnd) mid += v;
        else high += v;
      }
      low /= lowEnd;
      mid /= Math.max(1, midEnd - lowEnd);
      high /= Math.max(1, len - midEnd);
      let sq = 0;
      for (let i = 0; i < customTime.length; i += 1) {
        const c = (customTime[i] - 128) / 128;
        sq += c * c;
      }
      rms = Math.min(1, Math.sqrt(sq / customTime.length) * 2.4);
    } else if (window.__xVoiceAudio && typeof window.__xVoiceAudio.getLevels === "function") {
      const levels = window.__xVoiceAudio.getLevels();
      const bank = targetState === "listening" ? levels.input : levels.output;
      if (bank) {
        low = bank.low || 0;
        mid = bank.mid || 0;
        high = bank.high || 0;
        rms = bank.rms || 0;
      }
    }

    const rawAmp = Math.max(rms, low * 0.65 + mid * 0.45);
    // Remote telephony or Movoice AI call active without local Web Audio stream
    if (rawAmp < 0.01 && targetState === "speaking") {
      const cadence = 0.24 + 0.16 * Math.abs(Math.sin(animTime * 4.2)) + 0.10 * Math.abs(Math.cos(animTime * 6.8));
      return { amp: cadence, low: cadence * 0.9, mid: cadence * 0.75, high: cadence * 0.55 };
    }
    return { amp: Math.min(1, rawAmp), low, mid, high };
  }

  function clearFrame() {
    if (renderer && typeof renderer.clear === "function") {
      renderer.clear();
    }
  }

  function resizeCanvas() {
    const dpr = Math.min(window.devicePixelRatio || 1, 2);
    const rect = canvas.getBoundingClientRect();
    const cssW = Math.max(96, Math.round(rect.width || 128));
    const cssH = Math.max(96, Math.round(rect.height || 128));
    const targetW = Math.round(cssW * dpr);
    const targetH = Math.round(cssH * dpr);
    if (canvas.width !== targetW || canvas.height !== targetH) {
      canvas.width = targetW;
      canvas.height = targetH;
      if (resolveTargetState() === "idle") {
        clearFrame();
      } else {
        drawFrame();
      }
    }
  }

  function drawFrame() {
    if (!renderer) return;
    renderer.render({
      time: animTime,
      amp: current.amp,
      low: current.low,
      mid: current.mid,
      high: current.high,
      dial: current.dial,
      listen: current.listen,
      speak: current.speak,
      idle: current.idle,
    });
  }

  function stopAnimationLoop() {
    if (rafId) {
      cancelAnimationFrame(rafId);
      rafId = 0;
    }
    lastFrameMs = 0;
    customFreq = null;
    customTime = null;
  }

  function syncStageState(state) {
    const active = state !== "idle";
    if (host) host.dataset.orbState = state;
    if (stage) stage.classList.toggle("is-active", active);
  }

  function step(nowMs) {
    rafId = 0;
    if (!lastFrameMs) lastFrameMs = nowMs;
    const dt = Math.min(0.05, Math.max(0.001, (nowMs - lastFrameMs) / 1000));
    lastFrameMs = nowMs;

    const targetState = resolveTargetState();
    syncStageState(targetState);

    if (targetState === "idle") {
      current.amp = 0;
      current.low = 0;
      current.mid = 0;
      current.high = 0;
      current.dial = 0;
      current.listen = 0;
      current.speak = 0;
      current.idle = 1;
      clearFrame();
      stopAnimationLoop();
      return;
    }

    const motionScale = reducedMotion ? 0.35 : 1.0;
    animTime += dt * motionScale;

    const targets = {
      dial: targetState === "dialing" ? 1 : 0,
      listen: targetState === "listening" ? 1 : 0,
      speak: targetState === "speaking" ? 1 : 0,
      idle: 0,
    };

    const blend = Math.min(1, dt * 8.5);
    current.dial += (targets.dial - current.dial) * blend;
    current.listen += (targets.listen - current.listen) * blend;
    current.speak += (targets.speak - current.speak) * blend;
    current.idle += (targets.idle - current.idle) * blend;

    const audio = sampleAudio(targetState);
    const attack = audio.amp > current.amp ? 0.38 : 0.16;
    current.amp += (audio.amp - current.amp) * Math.min(1, attack + dt * 4);
    current.low += (audio.low - current.low) * Math.min(1, 0.32 + dt * 4);
    current.mid += (audio.mid - current.mid) * Math.min(1, 0.32 + dt * 4);
    current.high += (audio.high - current.high) * Math.min(1, 0.32 + dt * 4);

    drawFrame();
    rafId = requestAnimationFrame(step);
  }

  function ensureRunning() {
    if (document.hidden) return;
    if (!rafId) {
      lastFrameMs = 0;
      rafId = requestAnimationFrame(step);
    }
  }

  function updateState() {
    const next = resolveTargetState();
    syncStageState(next);
    if (next === "idle") {
      stopAnimationLoop();
      current.idle = 1;
      current.dial = 0;
      current.listen = 0;
      current.speak = 0;
      current.amp = 0;
      current.low = 0;
      current.mid = 0;
      current.high = 0;
      settleLeft = 0;
      clearFrame();
      return;
    }
    settleLeft = 0.45;
    resizeCanvas();
    ensureRunning();
  }

  function onVoiceState(ev) {
    voicePhase = String(ev?.detail?.phase || "idle");
    updateState();
  }

  function applyFeed(data) {
    if (!data || typeof data !== "object") return;
    const liveCount = Number(data.liveCount || 0);
    if (liveCount <= 0) {
      feedMode = "idle";
      updateState();
      return;
    }
    const rows = Array.isArray(data.activity) ? data.activity : [];
    const hasSpeaking = rows.some((row) => row && row.status === "IN_PROGRESS");
    feedMode = hasSpeaking ? "speaking" : "dialing";
    updateState();
  }

  function onContextLost(ev) {
    ev.preventDefault();
    stopAnimationLoop();
    if (renderer) renderer.destroy();
    renderer = createCanvas2DRenderer(canvas);
    if (renderer) {
      if (resolveTargetState() === "idle") clearFrame();
      else drawFrame();
    }
  }

  function onVisibilityChange() {
    if (document.hidden) {
      stopAnimationLoop();
    } else if (resolveTargetState() !== "idle") {
      ensureRunning();
    }
  }

  const ro = typeof ResizeObserver !== "undefined" ? new ResizeObserver(resizeCanvas) : null;
  ro?.observe(canvas);
  window.addEventListener("resize", resizeCanvas);
  window.addEventListener("x-voice:state", onVoiceState);
  document.addEventListener("visibilitychange", onVisibilityChange);
  canvas.addEventListener("webglcontextlost", onContextLost);

  function destroy() {
    stopAnimationLoop();
    syncStageState("idle");
    clearFrame();
    ro?.disconnect();
    window.removeEventListener("resize", resizeCanvas);
    window.removeEventListener("x-voice:state", onVoiceState);
    document.removeEventListener("visibilitychange", onVisibilityChange);
    canvas.removeEventListener("webglcontextlost", onContextLost);
    customAnalyser = null;
    if (renderer) {
      renderer.destroy();
      renderer = null;
    }
  }

  window.addEventListener("pagehide", destroy);

  resizeCanvas();
  updateState();

  window.XavierCallsOrb = {
    applyFeed,
    setState(state) {
      manualOverride = state === null || state === undefined ? null : String(state);
      updateState();
    },
    attachAudio(analyserNode) {
      customAnalyser = analyserNode || null;
      customFreq = null;
      customTime = null;
    },
    getState() {
      return resolveTargetState();
    },
    isRunning() {
      return rafId !== 0;
    },
    destroy,
  };
})();
