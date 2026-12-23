import { createHmac, timingSafeEqual } from "crypto";

/**
 * Exotel Voice v1 does not publish an HMAC for StatusCallback, StreamUrl, or applet fetches.
 * Official guidance (developer.exotel.com authentication and webhooks, reviewed 21 Oct 2026):
 * use HTTPS, allowlist Exotel source IPs (ask Exotel support for the current ranges),
 * validate the payload, and dedupe on CallSid.
 *
 * This server uses only mechanisms Exotel already supports:
 * - Outbound status: CustomField, which Calls/connect echoes back to StatusCallback.
 * - Outbound media and transfer: the token we place on the StreamUrl and transfer Url we choose.
 * - Inbound media: EXOTEL_INBOUND_TOKEN, which must be set on the flow URL in the Exotel dashboard.
 * - Optional EXOTEL_WEBHOOK_IPS. An empty list does not allow anonymous requests.
 * Confirm the live IP ranges with Exotel before a public deployment. TRUST_PROXY must be
 * true only behind a proxy that overwrites X-Forwarded-For.
 */

const TERMINAL = new Set(["COMPLETED", "NO_ANSWER", "BUSY", "FAILED"]);

export function tokensMatch(presented: string, expected: string) {
  const left = createHmac("sha256", "exotel").update(presented).digest();
  const right = createHmac("sha256", "exotel").update(expected).digest();
  return timingSafeEqual(left, right);
}

export function parseAllowlist(value: string | undefined) {
  return (value || "")
    .split(",")
    .map((item) => item.trim())
    .filter(Boolean);
}

export function normalizeIp(value: string) {
  const trimmed = value.trim();
  if (trimmed.startsWith("::ffff:")) return trimmed.slice(7);
  return trimmed;
}

export function clientAddress(input: { remoteAddress?: string; forwardedFor?: string; trustProxy: boolean }) {
  if (input.trustProxy && input.forwardedFor) {
    return normalizeIp(input.forwardedFor.split(",")[0] || "");
  }
  return normalizeIp(input.remoteAddress || "");
}

export function authorizeExotel(input: {
  presentedToken: string;
  expectedToken: string;
  remoteAddress: string;
  allowlist: string[];
}): { ok: true } | { ok: false } {
  if (!input.expectedToken || !input.presentedToken) return { ok: false };
  if (!tokensMatch(input.presentedToken, input.expectedToken)) return { ok: false };
  if (input.allowlist.length > 0 && !input.allowlist.includes(normalizeIp(input.remoteAddress))) return { ok: false };
  return { ok: true };
}

export type StatusDecision = { http: number; apply: boolean };

export function evaluateExotelStatus(input: {
  presentedToken: string;
  expectedToken: string;
  remoteAddress: string;
  allowlist: string[];
  knownCall: boolean;
  sidMatches: boolean;
  currentStatus: string;
  nextStatus: string | null;
  lastKey: string | null;
  eventKey: string;
}): StatusDecision {
  if (!input.knownCall || !input.sidMatches) return { http: input.knownCall ? 401 : 404, apply: false };
  const auth = authorizeExotel(input);
  if (!auth.ok) return { http: 401, apply: false };
  if (!input.nextStatus) return { http: 400, apply: false };
  if (input.lastKey && input.lastKey === input.eventKey) return { http: 200, apply: false };
  if (TERMINAL.has(input.currentStatus)) return { http: 200, apply: false };
  return { http: 200, apply: true };
}

export function streamAllowed(input: {
  presentedToken: string;
  expectedToken: string;
  remoteAddress: string;
  allowlist: string[];
  callState: "missing" | "terminal" | "open" | "inbound";
}) {
  if (input.callState === "missing" || input.callState === "terminal") return false;
  return authorizeExotel(input).ok;
}

/** Exotel Voicebot often upgrades the flow URL and drops ?token=. Outbound streams still need callId + webhook token. */
export function presentedStreamToken(input: {
  pathname: string;
  queryToken: string;
  callId: string;
  inboundToken: string;
}) {
  const parts = input.pathname.split("/").filter(Boolean);
  const leaf = parts[parts.length - 1] || "";
  const fromPath = leaf !== "stream" && leaf !== "stream-url" ? leaf : "";
  if (input.queryToken || fromPath) return input.queryToken || fromPath;
  if (input.callId) return "";
  const path = input.pathname.replace(/\/+$/, "") || "/";
  if (path === "/exotel/stream" || path === "/exotel/stream-url") return input.inboundToken;
  return "";
}
