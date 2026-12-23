import WebSocket from "ws";
import { sarvamCode, sttLanguageCode, type Lang } from "@ai-calling/agent";
import { resampleLinear16, stripWavHeader } from "./audio";
import { directSpeech } from "./speech-direction";

function sarvamKey(prefer: "stt" | "tts" | "any") {
  const names = prefer === "stt"
    ? ["SARVAM_STT_API_KEY", "SARVAM_API_KEY"]
    : prefer === "tts"
      ? ["SARVAM_TTS_API_KEY", "SARVAM_API_KEY"]
      : ["SARVAM_API_KEY", "SARVAM_STT_API_KEY", "SARVAM_TTS_API_KEY"];
  for (const name of names) {
    const value = process.env[name]?.trim();
    if (value) return value;
  }
  return "";
}

export function sarvamConfigured() {
  return Boolean(sarvamKey("any"));
}

function firstString(...values: unknown[]) {
  for (const value of values) {
    if (typeof value === "string" && value.trim()) return value.trim();
  }
  return "";
}

type SttPacket = {
  event?: string;
  type?: string;
  transcript?: unknown;
  text?: unknown;
  is_final?: boolean;
  message?: string;
  data?: { transcript?: unknown; text?: unknown; is_final?: boolean };
};

export type SttMemory = { lastPartial: string; emitted: string };

/** Sarvam sends transcript.partial and then vad.speech_end. It does not send transcript.final. */
export function interpretStt(message: SttPacket, memory: SttMemory): { error?: string; text: string; final: boolean } | null {
  const event = message.event || message.type || "";
  if (event === "error") return { error: String(message.message || "STT stream failed").slice(0, 180), text: "", final: false };
  const text = firstString(message.text, message.transcript, message.data?.text, message.data?.transcript);
  const ended = /speech_end|turn_end|endpoint/i.test(event);
  const final = event === "transcript.final" || event === "final" || Boolean(message.is_final) || Boolean(message.data?.is_final) || /transcript\.final|final_transcript/i.test(event);
  if (text && !final && !ended) memory.lastPartial = text;
  if (final || ended) {
    const spoken = (text || memory.lastPartial).trim();
    if (!spoken || spoken === memory.emitted) return null;
    memory.emitted = spoken;
    memory.lastPartial = "";
    return { text: spoken, final: true };
  }
  if (!text) return null;
  return { text, final: false };
}

export function openStt(input: {
  language: Lang | "auto";
  sampleRate: number;
  onText: (text: string, final: boolean) => void;
  onError?: (error: Error) => void;
}) {
  const url = new URL("wss://api.sarvam.ai/speech-to-text-realtime/ws");
  const rate = input.sampleRate === 8000 ? "8000" : "16000";
  url.searchParams.set("model", process.env.SARVAM_STT_MODEL || "saaras:v3-realtime");
  url.searchParams.set("language_code", sttLanguageCode(process.env.SARVAM_STT_LANGUAGE, input.language));
  url.searchParams.set("sample_rate", rate);
  url.searchParams.set("encoding", "linear16");
  url.searchParams.set("stream_type", process.env.SARVAM_STT_STREAM || "balanced");
  const ws = new WebSocket(url, {
    headers: { "API-SUBSCRIPTION-KEY": sarvamKey("stt") },
  });
  const memory: SttMemory = { lastPartial: "", emitted: "" };
  const queued: string[] = [];
  const flush = () => {
    while (queued.length && ws.readyState === WebSocket.OPEN) {
      const next = queued.shift();
      if (next) ws.send(next);
    }
  };
  ws.on("open", flush);
  ws.on("message", (data) => {
    try {
      const heard = interpretStt(JSON.parse(data.toString()) as SttPacket, memory);
      if (!heard) return;
      if (heard.error) {
        input.onError?.(new Error(heard.error));
        return;
      }
      input.onText(heard.text, heard.final);
    } catch (error) {
      input.onError?.(error instanceof Error ? error : new Error("STT parse failed"));
    }
  });
  ws.on("error", (error) => input.onError?.(error instanceof Error ? error : new Error("STT socket failed")));
  return {
    sendPcm(pcm: Buffer) {
      const payload = JSON.stringify({ event: "audio_input", audio: pcm.toString("base64") });
      if (ws.readyState === WebSocket.OPEN) {
        flush();
        ws.send(payload);
        return;
      }
      if (ws.readyState === WebSocket.CONNECTING && queued.length < 80) queued.push(payload);
    },
    close() {
      if (ws.readyState === WebSocket.OPEN || ws.readyState === WebSocket.CONNECTING) ws.close();
    },
  };
}

const CALL_VOICES = new Set([
  "priya", "anushka", "vidya", "neha", "manisha", "ritu",
  "shubh", "aditya", "rahul", "kabir", "advait", "arya",
]);

export function callVoiceOrDefault(value?: string | null) {
  const speaker = (value || "").trim().toLowerCase();
  return CALL_VOICES.has(speaker) ? speaker : "priya";
}

export function deliveryFor(text: string, odia = false) {
  const configured = Number(odia ? process.env.SARVAM_ODIA_PACE : process.env.SARVAM_PACE);
  const base = configured > 0 && Number.isFinite(configured) ? configured : odia ? 0.95 : 1;
  const careful = /फ़?ीस|फीस|रुपये|चिंता|दिक्कत|माफ़|घबराइए|परेशान|₹|ଟଙ୍କା|ଚିନ୍ତା|\b(fees?|sorry|cost|worry|rupees)\b/i.test(text);
  const warm = /नमस्ते|नमस्कार|बहुत अच्छा|धन्यवाद|खुशी|ନମସ୍କାର|ଧନ୍ୟବାଦ|\b(hello|welcome|thank you|congratulations)\b/i.test(text);
  const question = /[?？]\s*$/.test(text);
  const pace = base * (careful ? 0.94 : warm || question ? 0.98 : 1);
  return {
    pace: Math.max(0.5, Math.min(2, Number(pace.toFixed(2)))),
    pitch: careful ? -0.02 : warm ? 0.045 : question ? 0.025 : 0,
    temperature: careful ? 0.54 : warm ? 0.73 : question ? 0.68 : 0.62,
  };
}

/** Bulbul v4 Flash personas for every call voice the desk can assign. */
const V4_PERSONAS: Record<string, string> = {
  priya: "kavya_hi_conversational",
  kavya: "kavya_hi_conversational",
  anushka: "sanchita_hi_assistant",
  vidya: "roopa_hi_conversational",
  neha: "shreya_hi_conversational",
  manisha: "ritu_hi_customer_warm",
  ritu: "ritu_hi_customer_warm",
  aditya: "aditya_hi_conversational",
  rahul: "rahul_hi_conversational",
  shubh: "shubh_hi_customer",
  kabir: "kabir_hi_conversational",
  advait: "advait_hi_character",
  arya: "aditya_hi_conversational",
};

/** xAI Grok human voices for each call voice. */
const XAI_VOICES: Record<string, string> = {
  priya: "ara",
  kavya: "ara",
  anushka: "iris",
  vidya: "celeste",
  neha: "luna",
  manisha: "carina",
  ritu: "eve",
  shubh: "rex",
  aditya: "leo",
  rahul: "rex",
  kabir: "atlas",
  advait: "rex",
  arya: "sal",
};

function xaiVoiceFor(speaker: string) {
  return process.env.XAI_TTS_VOICE?.trim() || XAI_VOICES[speaker] || "ara";
}

/**
 * Primary live-call engine: xAI Grok TTS with emotion-directed text
 * ([pause], [breath], <soft>, <emphasis>). Returns 16k PCM resampled for the
 * call, or null so the caller can fall back to Sarvam Bulbul.
 */
async function speakXai(text: string, speaker: string, sampleRate: number, signal?: AbortSignal): Promise<Buffer | null> {
  const key = process.env.XAI_API_KEY?.trim();
  if (!key) return null;
  const direction = directSpeech(text);
  if (!direction.expressiveLanguage || !direction.directed) return null;
  try {
    const response = await fetch("https://api.x.ai/v1/tts", {
      method: "POST",
      headers: { Authorization: `Bearer ${key}`, "Content-Type": "application/json" },
      body: JSON.stringify({
        text: direction.directed,
        voice_id: xaiVoiceFor(speaker),
        language: direction.expressiveLanguage,
        speed: Math.max(0.7, Math.min(1.5, direction.pace)),
        text_normalization: true,
        output_format: { codec: "pcm", sample_rate: 16000 },
      }),
      signal,
    });
    if (!response.ok) return null;
    const raw = Buffer.from(await response.arrayBuffer());
    if (raw.length < 1600) return null;
    return resampleLinear16(raw, 16000, sampleRate);
  } catch {
    return null;
  }
}

const spokenCache = new Map<string, Buffer>();

export async function speak(text: string, language: Lang | "auto", sampleRate = 16000, signal?: AbortSignal, voice?: string) {
  const ttsKey = sarvamKey("tts");
  const xaiKey = process.env.XAI_API_KEY?.trim() || "";
  if (!ttsKey && !xaiKey) return Buffer.alloc(0);
  if (signal?.aborted) return Buffer.alloc(0);
  const speaker = callVoiceOrDefault(voice || process.env.SARVAM_SPEAKER || "priya");
  const cacheKey = `${speaker}|${sampleRate}|${language}|${text}`;
  const cached = spokenCache.get(cacheKey);
  if (cached && !signal?.aborted) return cached;

  const languageCode = sarvamCode(language) === "auto" ? "od-IN" : sarvamCode(language);
  const ttsLanguage = languageCode === "or-IN" ? "od-IN" : languageCode;
  const odia = ttsLanguage === "od-IN";

  // 1. Realistic human voice with emotional direction (not for Odia, which xAI does not voice yet).
  if (!odia) {
    const human = await speakXai(text, speaker, sampleRate, signal);
    if (human && human.length) {
      if (spokenCache.size > 300) spokenCache.clear();
      spokenCache.set(cacheKey, human);
      return human;
    }
  }
  if (!ttsKey) return Buffer.alloc(0);

  // 2. Fallback: Sarvam Bulbul conversational personas (v4 Flash, else v3).
  let model = process.env.SARVAM_TTS_MODEL || "bulbul:v3";
  let sarvamSpeaker = speaker;
  if (model.includes("v4")) {
    if (odia) {
      model = "bulbul:v3";
    } else if (!sarvamSpeaker.includes("_")) {
      sarvamSpeaker = V4_PERSONAS[sarvamSpeaker] || "kavya_hi_conversational";
    }
  }
  const delivery = deliveryFor(text, odia);
  const payload = {
    text,
    language_code: ttsLanguage,
    target_language_code: ttsLanguage,
    speaker: sarvamSpeaker,
    model,
    ...(model === "bulbul:v3" ? delivery : { pace: delivery.pace, pitch: delivery.pitch, temperature: delivery.temperature }),
    enable_preprocessing: true,
    speech_sample_rate: sampleRate === 8000 ? 8000 : 16000,
  };
  let response = await fetch("https://api.sarvam.ai/text-to-speech", {
    method: "POST",
    headers: {
      "api-subscription-key": ttsKey,
      "Content-Type": "application/json",
    },
    body: JSON.stringify(payload),
    signal,
  });
  if (!response.ok && response.status === 400 && sarvamSpeaker !== "priya") {
    const detail = await response.text();
    if (/speaker/i.test(detail)) {
      payload.speaker = payload.model.includes("v4") ? "kavya_hi_conversational" : "priya";
      response = await fetch("https://api.sarvam.ai/text-to-speech", {
        method: "POST",
        headers: {
          "api-subscription-key": ttsKey,
          "Content-Type": "application/json",
        },
        body: JSON.stringify(payload),
        signal,
      });
    } else {
      throw new Error(`Sarvam TTS 400 ${detail.slice(0, 180)}`);
    }
  }
  if (!response.ok) {
    const detail = (await response.text()).slice(0, 180);
    throw new Error(`Sarvam TTS ${response.status} ${detail}`);
  }
  const body = (await response.json()) as { audios?: string[]; request_id?: string };
  const encoded = body.audios?.[0];
  if (!encoded) return Buffer.alloc(0);
  const raw = Buffer.from(encoded, "base64");
  const pcm = stripWavHeader(raw);
  const audio = resampleLinear16(pcm, sampleRate === 8000 ? 8000 : 16000, sampleRate);
  if (audio.length) spokenCache.set(cacheKey, audio);
  return audio;
}
