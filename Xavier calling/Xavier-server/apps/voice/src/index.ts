import { randomBytes } from "crypto";
import { config } from "dotenv";
import path from "path";
import { createServer, type IncomingMessage, type ServerResponse } from "http";
import WebSocket, { WebSocketServer } from "ws";
import { prisma } from "@ai-calling/db";
import { answerForWhatsApp, assertProductionSecrets, canAccessLead, classifyKit, fromEnum, isNightHour, langEnum, llmConfigured, loadDesk, normalizePhone, readVoiceGrant, runWhatsAppTurn, startCallLanguage, withinCallingWindow, type VoiceGrant, type WhatsAppTurnInput } from "@ai-calling/agent";
import { CallSession } from "./session";
import { exotelConfigured, mapExotelStatus, readExotelStatus, transferXml } from "./exotel";
import { authorizeExotel, clientAddress, evaluateExotelStatus, parseAllowlist, presentedStreamToken, streamAllowed, tokensMatch } from "./exotel-guard";
import { inboundLeadCreateData, isUniqueConstraint, shouldReuseCall } from "./inbound";
import { manualDial, onCallTerminal, startDialer } from "./dialer";
import { sarvamConfigured } from "./sarvam";
import { SessionRegistry } from "./registry";

config({ path: path.resolve(process.cwd(), ".env") });
config({ path: path.resolve(process.cwd(), "../../.env") });
assertProductionSecrets();

const port = Number(process.env.VOICE_PORT || 4001);
const registry = new SessionRegistry<CallSession>();
const TERMINAL_CALL = new Set(["COMPLETED", "NO_ANSWER", "BUSY", "FAILED"]);

function send(res: ServerResponse, status: number, body: unknown, contentType = "application/json", origin = "") {
  const payload = contentType.includes("json") ? JSON.stringify(body) : String(body);
  const headers: Record<string, string> = { "Content-Type": contentType };
  if (
    origin === "http://localhost:8000"
    || origin === "http://127.0.0.1:8000"
    || origin === "http://localhost:8010"
    || origin === "http://127.0.0.1:8010"
    || origin === "http://localhost:8146"
    || origin === "http://127.0.0.1:8146"
  ) {
    headers["Access-Control-Allow-Origin"] = origin;
    headers["Access-Control-Allow-Headers"] = "Content-Type, Authorization";
    headers["Access-Control-Allow-Methods"] = "GET, POST, OPTIONS";
  }
  res.writeHead(status, headers);
  res.end(payload);
}

async function readBody(req: IncomingMessage) {
  const chunks: Buffer[] = [];
  for await (const chunk of req) chunks.push(Buffer.from(chunk));
  const raw = Buffer.concat(chunks).toString("utf8");
  const type = req.headers["content-type"] || "";
  if (!raw) return {};
  if (type.includes("json")) return JSON.parse(raw) as Record<string, unknown>;
  return Object.fromEntries(new URLSearchParams(raw)) as Record<string, unknown>;
}

function requestAddress(req: IncomingMessage) {
  const forwarded = typeof req.headers["x-forwarded-for"] === "string" ? req.headers["x-forwarded-for"] : "";
  return clientAddress({
    remoteAddress: req.socket.remoteAddress,
    forwardedFor: forwarded,
    trustProxy: process.env.TRUST_PROXY === "true",
  });
}

function allowlist() {
  return parseAllowlist(process.env.EXOTEL_WEBHOOK_IPS);
}

async function bearerGrant(req: IncomingMessage) {
  const header = req.headers.authorization || "";
  const token = header.startsWith("Bearer ") ? header.slice(7) : "";
  return readVoiceGrant(token, "dial");
}

const server = createServer(async (req, res) => {
  const url = new URL(req.url || "/", "http://127.0.0.1");
  const origin = typeof req.headers.origin === "string" ? req.headers.origin : "";
  try {
    if (req.method === "OPTIONS") {
      send(res, 204, "", "text/plain", origin);
      return;
    }
    if (req.method === "POST" && url.pathname === "/internal/whatsapp-turn") {
      const expected = process.env.WHATSAPP_WEBHOOK_VERIFY_TOKEN || "";
      const header = req.headers["x-hook-token"];
      const given = Array.isArray(header) ? header[0] || "" : header || "";
      if (!expected || !tokensMatch(given, expected)) return send(res, 401, { error: "Unauthorized" });
      const body = (await readBody(req)) as unknown as WhatsAppTurnInput;
      const result = await runWhatsAppTurn(body);
      send(res, 200, result);
      return;
    }
    if (req.method === "POST" && url.pathname === "/internal/answer") {
      const expected = process.env.WHATSAPP_WEBHOOK_VERIFY_TOKEN || "";
      const header = req.headers["x-hook-token"];
      const given = Array.isArray(header) ? header[0] || "" : header || "";
      if (!expected || !tokensMatch(given, expected)) return send(res, 401, { error: "Unauthorized" });
      const body = await readBody(req);
      const answer = await answerForWhatsApp(String(body.text || ""), fromEnum(String(body.language || "OR")));
      send(res, 200, { answer });
      return;
    }
    if (req.method === "POST" && url.pathname === "/internal/kit") {
      const expected = process.env.WHATSAPP_WEBHOOK_VERIFY_TOKEN || "";
      const header = req.headers["x-hook-token"];
      const given = Array.isArray(header) ? header[0] || "" : header || "";
      if (!expected || !tokensMatch(given, expected)) return send(res, 401, { error: "Unauthorized" });
      const body = await readBody(req);
      send(res, 200, classifyKit(String(body.text || ""), fromEnum(String(body.language || "EN"))));
      return;
    }
    if (req.method === "GET" && url.pathname === "/health") {
      const desk = await loadDesk();
      send(res, 200, {
        ok: true,
        sarvam: sarvamConfigured(),
        llm: llmConfigured(),
        exotel: exotelConfigured(),
        callingWindow: withinCallingWindow(desk.callingStart, desk.callingEnd),
        collegeName: desk.collegeName,
      }, "application/json", origin);
      return;
    }
    if (req.method === "POST" && url.pathname === "/dial") {
      const grant = await bearerGrant(req);
      const body = await readBody(req);
      const leadId = String(body.leadId || "");
      if (!grant || grant.leadId !== leadId) return send(res, 401, { error: "Unauthorized" });
      const [user, lead] = await Promise.all([
        prisma.user.findUnique({ where: { id: grant.sub } }),
        prisma.lead.findUnique({ where: { id: leadId } }),
      ]);
      if (!user || !lead || !canAccessLead(user, lead)) return send(res, 403, { error: "Unauthorized" });
      const callId = await manualDial(leadId);
      send(res, 200, { callId });
      return;
    }
    if (req.method === "POST" && url.pathname === "/exotel/status") {
      const body = await readBody(req);
      const status = readExotelStatus(body);
      const mapped = mapExotelStatus(status.status);
      const call = status.sid ? await prisma.call.findFirst({ where: { exotelSid: status.sid } }) : null;
      const decision = evaluateExotelStatus({
        presentedToken: status.customField,
        expectedToken: call?.webhookToken || "",
        remoteAddress: requestAddress(req),
        allowlist: allowlist(),
        knownCall: Boolean(call),
        sidMatches: Boolean(call && status.sid && call.exotelSid === status.sid),
        currentStatus: call?.status || "",
        nextStatus: mapped,
        lastKey: call?.lastStatusKey || null,
        eventKey: `${status.sid}:${status.status}:${status.eventType}`,
      });
      if (!decision.apply || !call || !mapped) {
        send(res, decision.http, decision.http === 200 ? { ok: true } : { error: "Unauthorized" });
        return;
      }
      const missed = mapped === "NO_ANSWER" || mapped === "BUSY" || mapped === "FAILED";
      const saved = await prisma.call.updateMany({
        where: { id: call.id, lastStatusKey: call.lastStatusKey },
        data: {
          status: mapped,
          lastStatusKey: `${status.sid}:${status.status}:${status.eventType}`,
          recordingUrl: status.recordingUrl || call.recordingUrl,
          durationSec: status.duration || call.durationSec,
          endedAt: missed || mapped === "COMPLETED" ? new Date() : call.endedAt,
          outcome: missed ? "NO_ANSWER" : call.outcome,
          answeredAt: mapped === "IN_PROGRESS" ? call.answeredAt || new Date() : call.answeredAt,
        },
      });
      if (saved.count === 1 && (missed || mapped === "COMPLETED")) await onCallTerminal(call.id);
      send(res, 200, { ok: true });
      return;
    }
    if (req.method === "GET" && url.pathname === "/exotel/transfer") {
      const call = await prisma.call.findUnique({
        where: { id: url.searchParams.get("callId") || "" },
        include: { counsellor: true },
      });
      const auth = authorizeExotel({
        presentedToken: url.searchParams.get("token") || "",
        expectedToken: call?.webhookToken || "",
        remoteAddress: requestAddress(req),
        allowlist: allowlist(),
      });
      const open = call && !TERMINAL_CALL.has(call.status) && call.transferRequested && call.counsellor?.phone;
      if (!auth.ok || !open || !call?.counsellor) return send(res, 401, { error: "Unauthorized" });
      send(res, 200, transferXml(call.counsellor.phone, process.env.EXOTEL_CALLER_ID || ""), "text/xml");
      return;
    }
    if (req.method === "GET" && (url.pathname === "/exotel/stream-url" || url.pathname.startsWith("/exotel/stream-url/"))) {
      const presented = url.searchParams.get("token") || url.pathname.replace("/exotel/stream-url/", "").replace("/exotel/stream-url", "");
      const expected = process.env.EXOTEL_INBOUND_TOKEN || "";
      // Exotel Voicebot fetches this URL without a query token, then opens the returned WSS URL.
      // Reject only a missing server token or a wrong presented token. The websocket still requires the inbound token.
      if (!expected || (presented && !tokensMatch(presented, expected))) {
        console.error("Exotel stream-url rejected");
        return send(res, 401, { error: "Unauthorized" });
      }
      const publicWss = process.env.VOICE_PUBLIC_WSS || "wss://127.0.0.1:4001";
      const token = encodeURIComponent(expected);
      console.log("Exotel stream-url issued", url.searchParams.get("CallSid") || "no-sid");
      send(res, 200, { url: `${publicWss}/exotel/stream/${token}?sample-rate=8000` });
      return;
    }
    if (req.method === "GET" && url.pathname === "/exotel/route") {
      const auth = authorizeExotel({
        presentedToken: url.searchParams.get("token") || "",
        expectedToken: process.env.EXOTEL_INBOUND_TOKEN || "",
        remoteAddress: requestAddress(req),
        allowlist: allowlist(),
      });
      if (!auth.ok) return send(res, 401, { error: "Unauthorized" });
      const desk = await loadDesk();
      const night = isNightHour(desk.callingStart, desk.callingEnd);
      const counsellor = night ? null : desk.counsellors.find((item) => item.available && item.phone);
      send(res, 200, counsellor ? { route: "counsellor", phone: counsellor.phone } : { route: "ai" });
      return;
    }
    send(res, 404, { error: "Not found" });
  } catch (error) {
    console.error("Voice request failed");
    send(res, 400, { error: error instanceof Error ? "Request failed" : "Request failed" });
  }
});

const wss = new WebSocketServer({ noServer: true });

server.on("upgrade", (req, socket, head) => {
  const url = new URL(req.url || "/", "http://127.0.0.1");
  if (url.pathname === "/lab") {
    const grant = readVoiceGrant(url.searchParams.get("token") || "", "lab");
    const leadId = url.searchParams.get("leadId") || "";
    if (!grant || grant.leadId !== leadId) {
      socket.destroy();
      return;
    }
    wss.handleUpgrade(req, socket, head, (ws) => {
      void onLab(ws, url, grant).catch((error) => {
        console.error("Lab socket failed", error instanceof Error ? error.name : "error");
        ws.close();
      });
    });
    return;
  }
  if (url.pathname === "/exotel/stream" || url.pathname.startsWith("/exotel/stream/") || url.pathname.startsWith("/exotel/stream-url")) {
    void acceptExotel(req, socket, head, url);
    return;
  }
  socket.destroy();
});

async function acceptExotel(req: IncomingMessage, socket: import("stream").Duplex, head: Buffer, url: URL) {
  const callId = url.searchParams.get("callId") || "";
  const presented = presentedStreamToken({
    pathname: url.pathname,
    queryToken: url.searchParams.get("token") || "",
    callId,
    inboundToken: process.env.EXOTEL_INBOUND_TOKEN || "",
  });
  const address = requestAddress(req);
  let callState: "missing" | "terminal" | "open" | "inbound" = "inbound";
  let expected = process.env.EXOTEL_INBOUND_TOKEN || "";
  if (callId) {
    const call = await prisma.call.findUnique({ where: { id: callId } });
    if (!call) callState = "missing";
    else if (TERMINAL_CALL.has(call.status)) callState = "terminal";
    else callState = "open";
    expected = call?.webhookToken || "";
  }
  const allowed = streamAllowed({
    presentedToken: presented,
    expectedToken: expected,
    remoteAddress: address,
    allowlist: allowlist(),
    callState,
  });
  if (!allowed) {
    console.error("Exotel stream rejected", callState, presented ? "token" : "no-token");
    socket.destroy();
    return;
  }
  console.log("Exotel stream accepted");
  wss.handleUpgrade(req, socket, head, (ws) => {
    void onExotel(ws, url).catch((error) => {
      console.error("Exotel stream failed", error instanceof Error ? error.name : "error");
      ws.close();
    });
  });
}

function watch(callId: string, session: CallSession, ws: WebSocket) {
  registry.replace(callId, session);
  session.startIdleWatch(() => {
    if (registry.drop(callId, session)) void session.close("COMPLETED");
  });
  const finish = () => {
    if (registry.drop(callId, session)) void session.close("COMPLETED");
  };
  ws.on("close", finish);
  ws.on("error", finish);
}

async function onLab(ws: WebSocket, _url: URL, grant: VoiceGrant) {
  const [user, lead] = await Promise.all([
    prisma.user.findUnique({ where: { id: grant.sub } }),
    prisma.lead.findUnique({ where: { id: grant.leadId } }),
  ]);
  if (!user || !lead || !canAccessLead(user, lead)) {
    ws.close();
    return;
  }
  const desk = await loadDesk();
  const startLang = startCallLanguage(desk.defaultLanguage);
  const call = await prisma.call.create({
    data: {
      leadId: lead.id,
      direction: "BROWSER",
      status: "IN_PROGRESS",
      language: langEnum(startLang),
      answeredAt: new Date(),
    },
  });
  const session = new CallSession({
    callId: call.id,
    leadId: lead.id,
    language: startLang,
    sampleRate: 16000,
    mode: "browser",
  });
  watch(call.id, session, ws);
  session.attachBrowser((message) => {
    if (ws.readyState === WebSocket.OPEN) ws.send(JSON.stringify(message));
  });
  ws.on("message", (data) => {
    if (session.stopped) return;
    session.touch();
    void handleLabMessage(session, data, () => {
      if (registry.drop(call.id, session)) void session.close("COMPLETED");
    }).catch(() => {
      if (ws.readyState === WebSocket.OPEN) ws.send(JSON.stringify({ type: "error", message: "Lab error" }));
    });
  });
  await session.greet();
}

async function handleLabMessage(session: CallSession, data: WebSocket.RawData, stop: () => void) {
  const message = JSON.parse(data.toString()) as { type?: string; text?: string; pcm?: string };
  if (message.type === "audio" && message.pcm) {
    session.onPcm(Buffer.from(message.pcm, "base64"));
    return;
  }
  if (message.type === "text" && message.text) {
    await session.onText(message.text);
    return;
  }
  if (message.type === "stop") stop();
}

async function onExotel(ws: WebSocket, url: URL) {
  const presetId = url.searchParams.get("callId");
  const sampleRate = Number(url.searchParams.get("sample-rate") || 8000);
  let session: CallSession | null = null;
  const pendingPcm: Buffer[] = [];
  const attach = (next: CallSession | null) => {
    session = next;
    if (!next) return;
    for (const pcm of pendingPcm.splice(0, pendingPcm.length)) next.onPcm(pcm);
  };
  ws.on("message", (data) => {
    let event: { event?: string; media?: { payload?: string } };
    try {
      event = JSON.parse(data.toString()) as { event?: string; media?: { payload?: string } };
    } catch {
      return;
    }
    if (event.event === "media" && event.media?.payload) {
      const pcm = Buffer.from(event.media.payload, "base64");
      if (session) session.onPcm(pcm);
      else if (pendingPcm.length < 200) pendingPcm.push(pcm);
      return;
    }
    void handleExotelMessage(ws, data, session, sampleRate, presetId)
      .then(attach)
      .catch(() => {
        console.error("Exotel stream message failed");
      });
  });
  ws.on("close", () => {
    if (session && registry.drop(session.callId, session)) void session.close("COMPLETED");
  });
  ws.on("error", () => {
    if (session && registry.drop(session.callId, session)) void session.close("COMPLETED");
  });
}

async function handleExotelMessage(
  ws: WebSocket,
  data: WebSocket.RawData,
  session: CallSession | null,
  sampleRate: number,
  presetId: string | null,
) {
  const event = JSON.parse(data.toString()) as {
    event?: string;
    stream_sid?: string;
    start?: { stream_sid?: string; call_sid?: string; from?: string; to?: string; media_format?: { sample_rate?: string } };
    media?: { payload?: string };
  };
  if (session?.stopped) return session;
  session?.touch();
  if (event.event === "connected") {
    console.log("Exotel stream handshake");
    return session;
  }
  if (event.event === "start") {
    if (session && !session.stopped) return session;
    const streamSid = event.start?.stream_sid || event.stream_sid || "";
    const rate = Number(event.start?.media_format?.sample_rate || sampleRate);
    let active = session;
    if (presetId) {
      const call = await prisma.call.findUnique({ where: { id: presetId }, include: { lead: true } });
      if (!call || TERMINAL_CALL.has(call.status)) {
        ws.close();
        return active;
      }
      if (active) active.abandon();
      active = new CallSession({
        callId: call.id,
        leadId: call.leadId,
        language: fromEnum(call.language),
        sampleRate: rate === 8000 ? 8000 : 16000,
        mode: "phone",
      });
      await active.hydrateFlow();
      registry.replace(call.id, active);
      active.startIdleWatch(() => {
        if (registry.drop(call.id, active!)) void active!.close("COMPLETED");
      });
      if (event.start?.call_sid) {
        await prisma.call.update({ where: { id: call.id }, data: { exotelSid: event.start.call_sid, status: "IN_PROGRESS", answeredAt: call.answeredAt || new Date() } });
      }
      active.attachPhone(ws, streamSid);
      active.openStt();
      active.sendHold();
      const prior = await prisma.transcriptTurn.count({ where: { callId: call.id, speaker: "AGENT" } });
      if (prior === 0 && !active.hasProgressedFlow()) void active.greet().catch((error) => console.error("Greet failed", error instanceof Error ? error.message : "error"));
      return active;
    }
    const phone = normalizePhone(event.start?.from || "") || "";
    let lead = phone ? await prisma.lead.findUnique({ where: { phone } }) : null;
    if (!lead && phone) {
      try {
        lead = await prisma.lead.create({ data: inboundLeadCreateData(phone) });
      } catch (error) {
        if (!isUniqueConstraint(error)) throw error;
        lead = await prisma.lead.findUnique({ where: { phone } });
      }
    }
    const sid = event.start?.call_sid || "";
    const existing = sid
      ? await prisma.call.findFirst({
          where: { exotelSid: sid, status: { notIn: ["COMPLETED", "NO_ANSWER", "BUSY", "FAILED"] } },
          orderBy: { startedAt: "desc" },
        })
      : null;
    const desk = await loadDesk();
    const startLang = startCallLanguage(desk.defaultLanguage);
    const call = shouldReuseCall(existing)
      ? existing!
      : await prisma.call.create({
          data: {
            leadId: lead?.id,
            direction: "INBOUND",
            status: "IN_PROGRESS",
            language: langEnum(startLang),
            exotelSid: sid || undefined,
            fromNumber: event.start?.from,
            toNumber: event.start?.to,
            answeredAt: new Date(),
            webhookToken: randomBytes(24).toString("base64url"),
          },
        });
    if (shouldReuseCall(existing) && lead && !call.leadId) {
      await prisma.call.update({ where: { id: call.id }, data: { leadId: lead.id } });
    }
    active = new CallSession({
      callId: call.id,
      leadId: call.leadId || lead?.id || null,
      language: shouldReuseCall(existing) ? fromEnum(call.language) : startLang,
      sampleRate: rate === 8000 ? 8000 : 16000,
      mode: "phone",
    });
    await active.hydrateFlow();
    registry.replace(call.id, active);
    active.startIdleWatch(() => {
      if (registry.drop(call.id, active!)) void active!.close("COMPLETED");
    });
    active.attachPhone(ws, streamSid);
    active.openStt();
    active.sendHold();
    const prior = await prisma.transcriptTurn.count({ where: { callId: call.id, speaker: "AGENT" } });
    if (prior === 0 && !active.hasProgressedFlow()) void active.greet().catch((error) => console.error("Greet failed", error instanceof Error ? error.message : "error"));
    return active;
  }
  if (!session) return session;
  if (event.event === "media" && event.media?.payload) session.onPcm(Buffer.from(event.media.payload, "base64"));
  if (event.event === "stop" && registry.drop(session.callId, session)) {
    console.log(JSON.stringify({ event: "exotel-stop", callId: session.callId }));
    await session.close("COMPLETED");
  }
  return session;
}

server.listen(port, () => {
  console.log(`Voice server listening on ${port}`);
  startDialer(() => registry.liveIds());
});

let shuttingDown = false;
function shutdown(signal: string) {
  if (shuttingDown) return;
  shuttingDown = true;
  console.log(`Voice server shutting down (${signal})`);
  wss.close();
  server.close(() => {
    void prisma.$disconnect().finally(() => process.exit(0));
  });
  setTimeout(() => process.exit(1), 8000).unref();
}

process.on("SIGTERM", () => shutdown("SIGTERM"));
process.on("SIGINT", () => shutdown("SIGINT"));
