import { normalizePhone } from "@ai-calling/agent";

export function exotelConfigured() {
  return Boolean(process.env.EXOTEL_API_KEY && process.env.EXOTEL_API_TOKEN && process.env.EXOTEL_SID && process.env.EXOTEL_CALLER_ID);
}

function host() {
  return process.env.EXOTEL_API_HOST || "api.in.exotel.com";
}

function authHeader() {
  const token = Buffer.from(`${process.env.EXOTEL_API_KEY}:${process.env.EXOTEL_API_TOKEN}`).toString("base64");
  return `Basic ${token}`;
}

export async function placeCall(input: { to: string; callId: string; webhookToken: string }) {
  const phone = normalizePhone(input.to);
  if (!phone) throw new Error("Lead phone is not a valid Indian number.");
  if (!exotelConfigured()) throw new Error("Exotel is not configured.");
  const publicHttp = process.env.VOICE_PUBLIC_HTTP || "http://127.0.0.1:4001";
  const publicWss = process.env.VOICE_PUBLIC_WSS || "ws://127.0.0.1:4001";
  const body = new FormData();
  body.set("From", phone);
  body.set("CallerId", process.env.EXOTEL_CALLER_ID || "");
  const token = encodeURIComponent(input.webhookToken);
  body.set("StreamUrl", `${publicWss}/exotel/stream?callId=${encodeURIComponent(input.callId)}&sample-rate=8000&token=${token}`);
  body.set("StreamType", "bidirectional");
  body.set("Record", "true");
  body.set("CustomField", input.webhookToken);
  body.set("StatusCallback", `${publicHttp}/exotel/status`);
  body.append("StatusCallbackEvents[]", "answered");
  body.append("StatusCallbackEvents[]", "terminal");
  const response = await fetch(`https://${host()}/v1/Accounts/${process.env.EXOTEL_SID}/Calls/connect`, {
    method: "POST",
    headers: { Authorization: authHeader() },
    body,
  });
  const text = await response.text();
  if (!response.ok) throw new Error(readExotelError(text, response.status));
  const sid = text.match(/<Sid>([^<]+)<\/Sid>/)?.[1] || text.match(/"Sid"\s*:\s*"([^"]+)"/)?.[1] || "";
  return { sid, raw: text };
}

export function hangupStreamEvent(streamSid: string) {
  return { event: "stop", stream_sid: streamSid };
}

export async function hangupCall(exotelSid: string) {
  if (!exotelSid || !process.env.EXOTEL_SID) return;
  const response = await fetch(`https://${host()}/v1/Accounts/${process.env.EXOTEL_SID}/Calls/${exotelSid}.json`, {
    method: "POST",
    headers: { Authorization: authHeader(), "Content-Type": "application/x-www-form-urlencoded" },
    body: new URLSearchParams({ Status: "completed" }),
  });
  if (!response.ok) {
    const text = await response.text();
    throw new Error(readExotelError(text, response.status, "hangup"));
  }
}

export async function redirectToCounsellor(exotelSid: string, callId: string, webhookToken: string) {
  const publicHttp = process.env.VOICE_PUBLIC_HTTP || "http://127.0.0.1:4001";
  const params = new URLSearchParams();
  params.set(
    "Url",
    `${publicHttp}/exotel/transfer?callId=${encodeURIComponent(callId)}&token=${encodeURIComponent(webhookToken)}`,
  );
  const response = await fetch(`https://${host()}/v1/Accounts/${process.env.EXOTEL_SID}/Calls/${exotelSid}.json`, {
    method: "POST",
    headers: { Authorization: authHeader(), "Content-Type": "application/x-www-form-urlencoded" },
    body: params,
  });
  if (!response.ok) {
    const text = await response.text();
    throw new Error(readExotelError(text, response.status, "redirect"));
  }
}

export function transferXml(phone: string, callerId: string) {
  const number = normalizePhone(phone) || phone;
  return `<?xml version="1.0" encoding="UTF-8"?>
<Response>
  <Dial callerId="${escapeXml(callerId)}" record="true" timeout="30">
    <Number>${escapeXml(number)}</Number>
  </Dial>
</Response>`;
}

function escapeXml(value: string) {
  return value.replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;");
}

function decodeXml(value: string) {
  return value
    .replace(/&lt;/g, "<")
    .replace(/&gt;/g, ">")
    .replace(/&quot;/g, '"')
    .replace(/&apos;/g, "'")
    .replace(/&amp;/g, "&")
    .replace(/\s+/g, " ")
    .trim();
}

/** Desk-safe Exotel error. Never keep Twilio XML in lastError or the queue note. */
export function readExotelError(raw: string, status = 0, kind: "call" | "hangup" | "redirect" = "call"): string {
  const text = String(raw || "").trim();
  const fromPrefix = text.match(/^Exotel(?: hangup| redirect)? (\d{3}):\s*([\s\S]*)$/i);
  const code = status || Number(fromPrefix?.[1] || 0);
  const body = fromPrefix?.[2] ?? text;
  const xml = body.match(/<Message>([\s\S]*?)<\/Message>/i)?.[1];
  let extracted = xml ? decodeXml(xml) : "";
  if (!extracted) {
    try {
      const json = JSON.parse(body) as Record<string, unknown>;
      const nested = json.RestException && typeof json.RestException === "object"
        ? (json.RestException as Record<string, unknown>)
        : json;
      const msg = nested.Message ?? nested.message ?? nested.error ?? json.Message ?? json.message ?? json.error;
      if (typeof msg === "string") extracted = decodeXml(msg);
    } catch {
      /* not JSON */
    }
  }
  if (!extracted) extracted = decodeXml(body.replace(/<[^>]+>/g, " "));
  const lower = `${extracted} ${body}`.toLowerCase();
  if (lower.includes("kyc")) {
    return "Exotel KYC is pending. Outbound calls are blocked until Exotel verifies the account.";
  }
  if (code === 401 || lower.includes("authenticate") || lower.includes("unauthorized")) {
    return "Exotel login failed. Check the API key and token.";
  }
  const looksLikeMarkup = /<\?xml|<twilio|<restexception/i.test(extracted);
  if (extracted && !looksLikeMarkup) {
    const plainDesk = !code && !/^Exotel/i.test(text) && !/<\?xml|<twilio/i.test(text);
    if (plainDesk) return text;
    const label = kind === "hangup" ? "Exotel hangup" : kind === "redirect" ? "Exotel redirect" : "Exotel";
    return code ? `${label} ${code}: ${extracted}` : extracted;
  }
  if (code === 403) return "Exotel refused the call (403).";
  if (code) return `Exotel ${code}: call did not start.`;
  return "Exotel call failed.";
}

export function readExotelStatus(payload: Record<string, unknown>) {
  const pick = (...keys: string[]) => {
    for (const key of keys) {
      const value = payload[key] ?? payload[key.toLowerCase()];
      if (typeof value === "string" && value) return value;
    }
    return "";
  };
  return {
    sid: pick("CallSid", "Sid"),
    status: pick("Status", "CallStatus").toLowerCase(),
    recordingUrl: pick("RecordingUrl"),
    duration: Number(pick("ConversationDuration", "Duration") || 0),
    from: pick("From"),
    to: pick("To"),
    customField: pick("CustomField"),
    eventType: pick("EventType"),
  };
}

export function mapExotelStatus(status: string): "RINGING" | "IN_PROGRESS" | "COMPLETED" | "NO_ANSWER" | "BUSY" | "FAILED" | null {
  if (["answered", "in-progress", "inprogress"].includes(status)) return "IN_PROGRESS";
  if (["ringing", "queued"].includes(status)) return "RINGING";
  if (["completed", "terminal"].includes(status)) return "COMPLETED";
  if (["no-answer", "noanswer", "no_answer"].includes(status)) return "NO_ANSWER";
  if (status === "busy") return "BUSY";
  if (["failed", "canceled", "cancelled"].includes(status)) return "FAILED";
  return null;
}
