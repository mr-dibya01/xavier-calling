/** Real speech on an 8kHz phone line. Rustle / breath / line hiss stay below this. */
export const SPEECH_RMS = 1600;
/** Sustained loud frames before barge-in (~360ms at 20ms). Keypad and rustle must not cut TTS. */
export const BARGE_IN_FRAMES = 18;
/** Ignore energy while TTS first hits the earpiece so echo is not barge-in. */
export const BARGE_IN_GRACE_MS = 900;
/** Caller must out-shout the measured TTS echo, not just the fixed RMS bar. */
export const ECHO_FLOOR_MULT = 2.0;
/** Keep this much audio queued on Exotel so paced sends do not underrun. */
export const PLAYAHEAD_MS = 400;
/** Quiet time after the agent finishes before the first hear-me check. */
export const SILENCE_CHECK_MS = 10000;
/** Extra quiet time after the check-in before offering to stop. */
export const SILENCE_OFFER_MS = 15000;
/** Extra quiet time after the offer before ending. */
export const SILENCE_END_MS = 20000;
/** Wait for a longer transcript before answering a short STT fragment. */
export const FINAL_WAIT_MS = 1400;
export const COMPLETE_TURN_WAIT_MS = 420;
/** Ignore an echo of the last spoken line for this long after playback ends. */
export const ECHO_TAIL_MS = 4000;

export function pcmRms(pcm: Buffer) {
  const samples = Math.floor(pcm.length / 2);
  if (samples <= 0) return 0;
  let sum = 0;
  for (let index = 0; index < samples; index += 1) {
    const sample = pcm.readInt16LE(index * 2);
    sum += sample * sample;
  }
  return Math.sqrt(sum / samples);
}

export function isCallerSpeech(pcm: Buffer, threshold = SPEECH_RMS) {
  return pcmRms(pcm) >= threshold;
}

export function chunkDurationMs(bytes: number, sampleRate: number) {
  const samples = Math.max(1, Math.floor(bytes / 2));
  return Math.max(10, Math.round((samples / sampleRate) * 1000));
}

export function nextChunkDueAt(startedAt: number, sentMs: number, playaheadMs = PLAYAHEAD_MS) {
  return startedAt + Math.max(0, sentMs - playaheadMs);
}

/** Energy barge-in that ignores grace, short bursts, and TTS echo on the line. */
export class BargeInDetector {
  private frames = 0;
  private graceSamples: number[] = [];
  private floor = 0;
  private graceDone = false;

  reset() {
    this.frames = 0;
    this.graceSamples = [];
    this.floor = 0;
    this.graceDone = false;
  }

  threshold() {
    return Math.max(SPEECH_RMS, this.floor * ECHO_FLOOR_MULT);
  }

  observe(rms: number, elapsedMs: number) {
    if (elapsedMs <= BARGE_IN_GRACE_MS) {
      this.graceSamples.push(rms);
      this.frames = 0;
      return false;
    }
    if (!this.graceDone) {
      this.graceDone = true;
      if (this.graceSamples.length) {
        const sorted = [...this.graceSamples].sort((a, b) => a - b);
        this.floor = sorted[Math.floor(sorted.length / 2)] ?? 0;
      }
    }
    if (rms >= this.threshold()) {
      this.frames += 1;
      return this.frames >= BARGE_IN_FRAMES;
    }
    this.frames = 0;
    return false;
  }
}

export class PlaybackGate {
  generation = 0;

  begin() {
    this.generation += 1;
    return this.generation;
  }

  interrupt() {
    this.generation += 1;
    return this.generation;
  }

  isCurrent(id: number) {
    return id === this.generation;
  }
}

export function looksLikeEcho(transcript: string, spokenText: string) {
  const heard = transcript.toLowerCase().replace(/[^\p{L}\p{N}\s]/gu, "").trim();
  const said = spokenText.toLowerCase().replace(/[^\p{L}\p{N}\s]/gu, "").trim();
  if (heard.length < 8 || said.length < 8) return false;
  return said.includes(heard) || heard.includes(said.slice(0, Math.min(said.length, heard.length)));
}

/** Ignore a playback echo only for a short tail after the agent stops speaking. */
export function isRecentEcho(transcript: string, spokenText: string, agentEndedAt: number, now: number) {
  if (now - agentEndedAt > ECHO_TAIL_MS) return false;
  return looksLikeEcho(transcript, spokenText);
}

const STOP_WORDS = new Set(["i", "a", "an", "the", "hmm", "hm", "uh", "um", "uhh", "would", "you", "to", "of", "and", "is", "it", "me", "my"]);
const COMPLETE_SHORT = new Set(["yes", "no", "ok", "okay", "yeah", "yep", "nope", "haan", "ha", "hou", "huan", "ji", "nahi", "na"]);
const KEYPAD_WORDS = new Set([
  "zero", "oh", "nought", "one", "two", "three", "four", "five", "six", "seven", "eight", "nine", "ten",
  "hash", "star", "pound", "plus", "asterisk", "dtmf", "beep", "tone", "pin",
]);

function heardWords(text: string) {
  return text.toLowerCase().replace(/[^\p{L}\p{N}\s]/gu, "").replace(/\s+/g, " ").trim();
}

/** Digit-only PIN / DTMF garbage. Must not barge-in or start a student turn. */
export function isKeypadOrNoise(text: string) {
  const cleaned = heardWords(text);
  if (!cleaned) return true;
  if (/^\d+$/.test(cleaned.replace(/\s/g, ""))) return true;
  const words = cleaned.split(" ");
  return words.length > 0 && words.every((word) => KEYPAD_WORDS.has(word) || /^\d+$/.test(word));
}

/** A clipped STT piece, not a real answer. Short yes or no still counts as speech. */
export function isHeardFragment(text: string) {
  if (isKeypadOrNoise(text)) return true;
  const cleaned = heardWords(text);
  if (!cleaned) return true;
  if (COMPLETE_SHORT.has(cleaned)) return false;
  return !cleaned.split(" ").some((word) => word.length >= 4 && !STOP_WORDS.has(word));
}

/** Keep the line that actually answers when a fragment and a fuller transcript arrive together. */
export function preferFullerTranscript(current: string, next: string) {
  const earlier = current.trim();
  const later = next.trim();
  if (!earlier) return later;
  if (!later) return earlier;
  const earlierFragment = isHeardFragment(earlier);
  const laterFragment = isHeardFragment(later);
  if (earlierFragment && !laterFragment) return later;
  if (laterFragment && !earlierFragment) return earlier;
  return later.length >= earlier.length ? later : earlier;
}

export type SilenceAction = "none" | "checkin" | "offer" | "end";

export function nextSilenceAction(input: {
  speaking: boolean;
  pendingTranscript: boolean;
  lastCallerAt: number;
  lastAgentEndAt: number;
  checkInDone: boolean;
  offerDone: boolean;
  now: number;
}): SilenceAction {
  if (input.speaking || input.pendingTranscript) return "none";
  const lastHeard = Math.max(input.lastCallerAt, input.lastAgentEndAt);
  const quietFor = input.now - lastHeard;
  if (quietFor < SILENCE_CHECK_MS) return "none";
  if (!input.checkInDone) return "checkin";
  if (quietFor < SILENCE_CHECK_MS + SILENCE_OFFER_MS) return "none";
  if (!input.offerDone) return "offer";
  if (quietFor < SILENCE_CHECK_MS + SILENCE_OFFER_MS + SILENCE_END_MS) return "none";
  return "end";
}

export function waitWhileCurrent(ms: number, isCurrent: () => boolean) {
  return new Promise<void>((resolve) => {
    const start = Date.now();
    const tick = () => {
      if (!isCurrent() || Date.now() - start >= ms) {
        resolve();
        return;
      }
      setTimeout(tick, 15);
    };
    setTimeout(tick, Math.min(15, ms));
  });
}
