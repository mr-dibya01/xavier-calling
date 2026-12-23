import { prisma } from "@ai-calling/db";
import {
  finalizeTransfer,
  forSpeech,
  isNightHour,
  loadDesk,
  openingLine,
  questionFor,
  runTurn,
  spokenLanguage,
  shouldDiscloseRecording,
  silencePrompt,
  syncCallLanguage,
  voiceOpenChat,
  emptyFlow,
  flowFromLead,
  FLOW_SNAPSHOT_PREFIX,
  parseFlowSnapshot,
  serializeFlow,
  type ChatMessage,
  type FlowState,
  type Lang,
} from "@ai-calling/agent";
import type WebSocket from "ws";
import { chunkAudio } from "./audio";
import { hangupCall, hangupStreamEvent, redirectToCounsellor } from "./exotel";
import { callVoiceOrDefault, openStt, speak } from "./sarvam";
import {
  BargeInDetector,
  PLAYAHEAD_MS,
  PlaybackGate,
  chunkDurationMs,
  looksLikeEcho,
  FINAL_WAIT_MS,
  COMPLETE_TURN_WAIT_MS,
  isHeardFragment,
  isKeypadOrNoise,
  isRecentEcho,
  preferFullerTranscript,
  nextChunkDueAt,
  nextSilenceAction,
  pcmRms,
  waitWhileCurrent,
} from "./turn-taking";

type Mode = "phone" | "browser";

export class CallSession {
  readonly callId: string;
  leadId: string | null;
  language: Lang | "auto";
  sampleRate: number;
  mode: Mode;
  stopped = false;
  private idle: ReturnType<typeof setInterval> | null = null;
  private lastTouch = Date.now();
  private history: ChatMessage[] = [];
  private stt: ReturnType<typeof openStt> | null = null;
  private sttRetry: ReturnType<typeof setTimeout> | null = null;
  private sttLogged = false;
  private phone: { ws: WebSocket; streamSid: string } | null = null;
  private browser: ((message: Record<string, unknown>) => void) | null = null;
  private pending = "";
  private speaking = false;
  private playing = false;
  private abortSpeak = false;
  private greeting = false;
  private bargedIn = false;
  private playback = new PlaybackGate();
  private barge = new BargeInDetector();
  private preroll: Buffer[] = [];
  private turnStartedAt = 0;
  private modelDoneAt = 0;
  private ttsAbort: AbortController | null = null;
  private turnSeq = 0;
  private speakStartedAt = 0;
  private lastCallerAt = Date.now();
  private lastAgentEndAt = Date.now();
  private currentTts = "";
  private lastSpoken = "";
  private speaker = "priya";
  private latestFinal = "";
  private finalTimer: ReturnType<typeof setTimeout> | null = null;
  private checkInDone = false;
  private offerDone = false;
  private silenceBusy = false;
  private holdTimer: ReturnType<typeof setInterval> | null = null;
  flow: FlowState = emptyFlow();

  constructor(input: { callId: string; leadId: string | null; language: Lang | "auto"; sampleRate: number; mode: Mode; flow?: FlowState }) {
    this.callId = input.callId;
    this.leadId = input.leadId;
    this.language = input.language;
    this.sampleRate = input.sampleRate;
    this.mode = input.mode;
    if (input.flow) this.flow = input.flow;
  }

  hasProgressedFlow() {
    return this.flow.current !== "availability" || this.flow.availability !== null || this.flow.skipped.length > 0;
  }

  async hydrateFlow() {
    try {
      const row = await prisma.transcriptTurn.findFirst({
        where: { callId: this.callId, speaker: "SYSTEM", text: { startsWith: FLOW_SNAPSHOT_PREFIX } },
        orderBy: { createdAt: "desc" },
      });
      const saved = parseFlowSnapshot(row?.text);
      if (saved) this.flow = saved;
    } catch (error) {
      console.error("Flow restore failed", error instanceof Error ? error.message : "error");
    }
  }

  private async persistFlow() {
    if (this.stopped) return;
    try {
      const text = serializeFlow(this.flow);
      const existing = await prisma.transcriptTurn.findFirst({
        where: { callId: this.callId, speaker: "SYSTEM", text: { startsWith: FLOW_SNAPSHOT_PREFIX } },
      });
      if (existing) {
        await prisma.transcriptTurn.update({ where: { id: existing.id }, data: { text } });
        return;
      }
      await prisma.transcriptTurn.create({
        data: { callId: this.callId, speaker: "SYSTEM", text },
      });
    } catch (error) {
      console.error("Flow persist failed", error instanceof Error ? error.message : "error");
    }
  }

  touch() {
    this.lastTouch = Date.now();
  }

  startIdleWatch(onIdle: () => void) {
    if (this.idle) clearInterval(this.idle);
    this.idle = setInterval(() => {
      if (this.stopped || this.silenceBusy) return;
      const action = nextSilenceAction({
        speaking: this.speaking,
        pendingTranscript: Boolean(this.pending),
        lastCallerAt: this.lastCallerAt,
        lastAgentEndAt: this.lastAgentEndAt,
        checkInDone: this.checkInDone,
        offerDone: this.offerDone,
        now: Date.now(),
      });
      if (action === "none") return;
      void this.onSilence(action).then((ended) => {
        if (ended) onIdle();
      });
    }, 1000);
  }

  attachPhone(ws: WebSocket, streamSid: string) {
    this.phone = { ws, streamSid };
    this.startHold();
  }

  sendHold() {
    if (!this.phone || this.phone.ws.readyState !== this.phone.ws.OPEN) return;
    const bytes = this.sampleRate === 8000 ? 3200 : 6400;
    try {
      this.phone.ws.send(JSON.stringify({
        event: "media",
        stream_sid: this.phone.streamSid,
        media: { payload: Buffer.alloc(bytes).toString("base64") },
      }));
    } catch {
      /* keep the call up */
    }
  }

  private startHold() {
    if (this.holdTimer || this.playing) return;
    this.sendHold();
    this.holdTimer = setInterval(() => {
      if (this.stopped || this.playing) return;
      this.sendHold();
    }, 200);
  }

  private stopHold() {
    if (!this.holdTimer) return;
    clearInterval(this.holdTimer);
    this.holdTimer = null;
  }

  attachBrowser(send: (message: Record<string, unknown>) => void) {
    this.browser = send;
  }

  interruptPlayback() {
    this.playback.interrupt();
    this.ttsAbort?.abort();
    this.ttsAbort = null;
    this.speaking = false;
    this.playing = false;
    this.abortSpeak = true;
    this.currentTts = "";
    this.barge.reset();
    try {
      if (this.phone && this.phone.ws.readyState === this.phone.ws.OPEN) {
        this.phone.ws.send(JSON.stringify({ event: "clear", stream_sid: this.phone.streamSid }));
      }
    } catch {
      /* keep the call up */
    }
  }

  stopStt() {
    if (this.sttRetry) clearTimeout(this.sttRetry);
    this.sttRetry = null;
    if (this.finalTimer) clearTimeout(this.finalTimer);
    this.finalTimer = null;
    this.latestFinal = "";
    this.stt?.close();
    this.stt = null;
  }

  private queueFinal(text: string) {
    const next = text.trim();
    if (!next) return;
    this.latestFinal = preferFullerTranscript(this.latestFinal, next);
    this.pending = this.latestFinal;
    if (this.finalTimer) clearTimeout(this.finalTimer);
    this.finalTimer = setTimeout(() => {
      this.finalTimer = null;
      const spoken = this.latestFinal.trim();
      this.latestFinal = "";
      this.pending = "";
      if (!spoken || this.stopped || this.greeting || isKeypadOrNoise(spoken) || isHeardFragment(spoken)) return;
      if (isRecentEcho(spoken, this.lastSpoken, this.lastAgentEndAt, Date.now())) return;
      void this.onText(spoken).catch((error) => {
        console.error("Turn failed", error instanceof Error ? error.message : "error");
      });
    }, isHeardFragment(this.latestFinal) ? FINAL_WAIT_MS : COMPLETE_TURN_WAIT_MS);
  }

  openStt() {
    if (this.stt || this.stopped) return;
    this.stt = openStt({
      language: this.language,
      sampleRate: this.sampleRate,
      onText: (text, final) => {
        const spoken = (text || this.pending).trim();
        if (!spoken) return;
        if (isKeypadOrNoise(spoken)) return;
        if (this.greeting) return;
        if (looksLikeEcho(spoken, this.currentTts) || isRecentEcho(spoken, this.lastSpoken, this.lastAgentEndAt, Date.now())) return;
        this.lastCallerAt = Date.now();
        this.checkInDone = false;
        this.offerDone = false;
        this.touch();
        if (!final) {
          this.pending = text;
          return;
        }
        this.queueFinal(spoken);
      },
      onError: (error) => {
        if (!this.sttLogged) {
          this.sttLogged = true;
          console.error("STT", error.message.slice(0, 160));
        }
        this.stt?.close();
        this.stt = null;
        if (this.stopped || this.sttRetry) return;
        this.sttRetry = setTimeout(() => {
          this.sttRetry = null;
          if (!this.stopped) this.openStt();
        }, 1500);
      },
    });
  }

  onPcm(pcm: Buffer) {
    if (this.stopped) return;
    this.openStt();
    if (this.greeting) return;
    if (this.speaking && !this.playing) return;
    if (this.playing) {
      this.preroll.push(pcm);
      if (this.preroll.length > 50) this.preroll.shift();
      if (this.barge.observe(pcmRms(pcm), Date.now() - this.speakStartedAt)) {
        this.bargedIn = true;
        this.touch();
        this.interruptPlayback();
        for (const frame of this.preroll) this.stt?.sendPcm(frame);
        this.preroll = [];
        return;
      }
      if (!this.bargedIn) return;
    } else {
      this.preroll = [];
    }
    this.stt?.sendPcm(pcm);
  }

  async greet() {
    this.greeting = true;
    try {
      await this.deliverGreet();
    } finally {
      this.greeting = false;
    }
  }

  private async deliverGreet() {
    const desk = await loadDesk();
    const [lead, call] = await Promise.all([
      this.leadId ? prisma.lead.findUnique({ where: { id: this.leadId } }) : Promise.resolve(null),
      prisma.call.findUnique({ where: { id: this.callId } }),
    ]);
    this.speaker = callVoiceOrDefault(desk.callVoice);
    this.flow = flowFromLead(lead);
    this.flow.current = "availability";
    await this.persistFlow();
    const recorded = shouldDiscloseRecording(call?.direction);
    const text = openingLine(this.language, desk.collegeName, {
      night: isNightHour(desk.callingStart, desk.callingEnd),
      recorded,
      openChat: voiceOpenChat(process.env, desk.voiceOpenChat),
    });
    this.history.push({ role: "assistant", content: text });
    try {
      await prisma.transcriptTurn.create({
        data: { callId: this.callId, speaker: "AGENT", text },
      });
    } catch (error) {
      console.error("Greet log failed", error instanceof Error ? error.message : "error");
    }
    // Exotel trial plays a PIN/welcome clip before this greeting. That is Exotel, not the bot.
    await this.say(text);
  }

  async onSilence(action: "checkin" | "offer" | "end" = "checkin") {
    if (this.stopped || this.speaking || this.playing || this.pending || this.silenceBusy) return false;
    this.silenceBusy = true;
    this.touch();
    const spoken: Lang = spokenLanguage(this.language);
    const desk = await loadDesk();
    if (voiceOpenChat(process.env, desk.voiceOpenChat)) {
      this.checkInDone = true;
      this.offerDone = true;
      this.silenceBusy = false;
      return false;
    }
    const currentLine = questionFor(this.flow.current, spoken, false);
    const retries = action === "checkin" ? 1 : action === "offer" ? 2 : 3;
    const prompt = silencePrompt(retries, spoken, currentLine);
    if (action === "checkin") {
      this.checkInDone = true;
      this.flow.awaitingHearMe = true;
      this.flow.silenceRetries = 1;
    } else if (action === "offer") {
      this.offerDone = true;
      this.flow.awaitingSilenceChoice = prompt.awaitingChoice;
      this.flow.silenceRetries = 2;
    } else {
      this.flow.silenceRetries = 3;
    }
    this.history.push({ role: "assistant", content: prompt.say });
    await this.persistFlow();
    try {
      await prisma.transcriptTurn.create({
        data: { callId: this.callId, speaker: "AGENT", text: prompt.say },
      });
      await this.say(prompt.say);
      if (prompt.end) {
        await this.close("COMPLETED");
        return true;
      }
      return false;
    } catch (error) {
      console.error("Silence turn failed", error instanceof Error ? error.message : "error");
      return false;
    } finally {
      this.silenceBusy = false;
    }
  }

  async onText(userText: string) {
    if (this.stopped) return;
    const spoken = userText.trim();
    if (!spoken || isKeypadOrNoise(spoken)) return;
    if (this.greeting) return;
    const liveTts = this.speaking || this.playing;
    if (liveTts && !this.bargedIn && isHeardFragment(spoken)) return;
    const interrupted = this.speaking || this.abortSpeak || this.bargedIn;
    if (liveTts) this.interruptPlayback();
    const seq = ++this.turnSeq;
    this.touch();
    this.lastCallerAt = Date.now();
    this.flow.silenceRetries = 0;
    this.checkInDone = false;
    this.offerDone = false;
    this.turnStartedAt = Date.now();
    this.history.push({ role: "user", content: userText });
    const studentLog = prisma.transcriptTurn.create({
      data: { callId: this.callId, speaker: "STUDENT", text: userText },
    }).catch((error) => {
      console.error("Transcript failed", error instanceof Error ? error.message : "error");
    });
    let call = null;
    try {
      call = await prisma.call.findUnique({ where: { id: this.callId } });
    } catch (error) {
      console.error("Call lookup failed", error instanceof Error ? error.message : "error");
    }
    if (seq !== this.turnSeq || this.stopped) return;
    this.startHold();
    let turn;
    try {
      turn = await runTurn({
        callId: this.callId,
        leadId: this.leadId,
        language: this.language,
        history: this.history,
        userText,
        flow: this.flow,
        direction: call?.direction,
        interrupted,
      });
    } catch (error) {
      console.error("Turn failed", error instanceof Error ? error.message : "error");
      if (seq === this.turnSeq && !this.stopped) await this.say("माफ़ कीजिए, आखिरी बात एक बार फिर कहेंगे?");
      return;
    }
    if (!turn.say) turn = { ...turn, say: "माफ़ कीजिए, अभी जवाब देने में थोड़ी दिक्कत आ रही है।" };
    if (seq !== this.turnSeq || this.stopped) return;
    this.modelDoneAt = Date.now();
    this.flow = turn.flow;
    this.language = turn.language;
    this.leadId = turn.leadId;
    const bookkeeping = Promise.all([
      studentLog,
      this.persistFlow(),
      syncCallLanguage(this.callId, this.language),
      turn.say
        ? prisma.transcriptTurn.create({ data: { callId: this.callId, speaker: "AGENT", text: turn.say } })
        : Promise.resolve(),
    ]).catch((error) => {
      console.error("Turn log failed", error instanceof Error ? error.message : "error");
    });
    if (turn.say) {
      this.history.push({ role: "assistant", content: turn.say });
      if (seq !== this.turnSeq || this.stopped) {
        await bookkeeping;
        return;
      }
      await this.say(turn.say);
    }
    await bookkeeping;
    if (seq !== this.turnSeq || this.stopped) return;
    if (turn.pendingTransfer) {
      const live = await prisma.call.findUnique({ where: { id: this.callId } });
      if (live?.exotelSid && live.webhookToken) {
        await prisma.call.update({ where: { id: this.callId }, data: { transferRequested: true, counsellorId: turn.pendingTransfer.counsellorId } });
        try {
          await redirectToCounsellor(live.exotelSid, this.callId, live.webhookToken);
          await finalizeTransfer(this.callId, true);
        } catch {
          await finalizeTransfer(this.callId, false);
        }
      }
      return;
    }
    if (turn.ended) {
      console.log(JSON.stringify({ event: "voice-hangup", callId: this.callId, reason: "turn-ended" }));
      await this.close("COMPLETED");
    }
  }

  async say(text: string) {
    this.browser?.({ type: "assistant", text });
    if (this.mode === "browser" && !this.phone) {
      this.lastAgentEndAt = Date.now();
      this.touch();
      return;
    }
    const id = this.playback.begin();
    this.ttsAbort?.abort();
    this.ttsAbort = new AbortController();
    this.speaking = true;
    this.playing = false;
    this.abortSpeak = false;
    this.bargedIn = false;
    this.barge.reset();
    this.currentTts = text;
    this.lastSpoken = text;
    this.startHold();
    try {
      const pcm = await speak(forSpeech(text), spokenLanguage(this.language), this.sampleRate, this.ttsAbort.signal, this.speaker);
      if (!this.playback.isCurrent(id) || this.stopped) return;
      if (!this.phone || this.phone.ws.readyState !== this.phone.ws.OPEN) return;
      this.playing = true;
      this.speakStartedAt = Date.now();
      this.barge.reset();
      const startedAt = this.speakStartedAt;
      let sentMs = 0;
      let loggedFirstAudio = false;
      for (const chunk of chunkAudio(pcm, this.sampleRate === 8000 ? 3200 : 6400)) {
        if (!this.playback.isCurrent(id) || this.stopped) return;
        try {
          this.phone.ws.send(JSON.stringify({
            event: "media",
            stream_sid: this.phone.streamSid,
            media: { payload: chunk.toString("base64") },
          }));
        } catch {
          this.interruptPlayback();
          return;
        }
        if (!loggedFirstAudio && this.turnStartedAt > 0) {
          loggedFirstAudio = true;
          console.log(JSON.stringify({
            event: "voice-turn",
            callId: this.callId,
            modelMs: Math.max(0, this.modelDoneAt - this.turnStartedAt),
            firstAudioMs: Math.max(0, Date.now() - this.turnStartedAt),
          }));
        }
        sentMs += chunkDurationMs(chunk.length, this.sampleRate);
        const wait = nextChunkDueAt(startedAt, sentMs) - Date.now();
        if (wait > 0) await waitWhileCurrent(wait, () => this.playback.isCurrent(id) && !this.stopped);
      }
    } catch (error) {
      if (!this.playback.isCurrent(id) || (error instanceof Error && error.name === "AbortError")) return;
      console.error("TTS failed", error instanceof Error ? error.message : "error");
    } finally {
      if (this.playback.isCurrent(id)) {
        this.speaking = false;
        this.playing = false;
        this.abortSpeak = false;
        this.currentTts = "";
        this.barge.reset();
        this.lastAgentEndAt = Date.now();
        this.touch();
      }
      if (!this.stopped) this.startHold();
    }
  }

  abandon() {
    this.stopHold();
    this.interruptPlayback();
    this.stopStt();
    if (this.idle) clearInterval(this.idle);
    this.idle = null;
    this.stopped = true;
  }

  async close(status: "COMPLETED" | "NO_ANSWER" | "BUSY" | "FAILED") {
    if (this.stopped) {
      this.stopStt();
      return;
    }
    this.stopped = true;
    this.stopHold();
    this.speaking = false;
    this.playing = false;
    this.abortSpeak = false;
    this.ttsAbort?.abort();
    this.ttsAbort = null;
    this.stopStt();
    if (this.idle) clearInterval(this.idle);
    this.idle = null;
    await waitWhileCurrent(PLAYAHEAD_MS + 250, () => true);
    await this.disconnectPhone();
    const call = await prisma.call.findUnique({ where: { id: this.callId } });
    if (!call || ["COMPLETED", "NO_ANSWER", "BUSY", "FAILED"].includes(call.status)) return;
    const endedAt = new Date();
    const durationSec = call.startedAt ? Math.max(0, Math.round((endedAt.getTime() - call.startedAt.getTime()) / 1000)) : null;
    await prisma.call.update({
      where: { id: this.callId },
      data: { status, endedAt, durationSec },
    });
    try {
      await prisma.transcriptTurn.deleteMany({
        where: { callId: this.callId, speaker: "SYSTEM", text: { startsWith: FLOW_SNAPSHOT_PREFIX } },
      });
    } catch (error) {
      console.error("Flow snapshot cleanup failed", error instanceof Error ? error.message : "error");
    }
  }

  private async disconnectPhone() {
    try {
      if (this.phone && this.phone.ws.readyState === this.phone.ws.OPEN) {
        this.phone.ws.send(JSON.stringify(hangupStreamEvent(this.phone.streamSid)));
      }
    } catch {
      /* still hang up over REST */
    }
    try {
      const call = await prisma.call.findUnique({ where: { id: this.callId } });
      if (call?.exotelSid) await hangupCall(call.exotelSid);
    } catch (error) {
      console.error("Exotel hangup failed", error instanceof Error ? error.message : "error");
    }
    try {
      this.phone?.ws.close();
    } catch {
      /* already closed */
    }
    this.phone = null;
  }
}

