import { createHmac, timingSafeEqual } from "crypto";

export type VoicePurpose = "lab" | "dial";

export type VoiceGrant = {
  purpose: VoicePurpose;
  sub: string;
  leadId: string;
  exp: number;
};

const MIN_SECRET = 16;

function secret() {
  const value = process.env.VOICE_INTERNAL_SECRET || "";
  if (value.length < MIN_SECRET || value === "replace-with-another-long-random-string" || value === "dev-only-change-me") {
    throw new Error("VOICE_INTERNAL_SECRET must be set on the server before issuing voice grants.");
  }
  return value;
}

function safeEqual(left: string, right: string) {
  const a = createHmac("sha256", "grant").update(left).digest();
  const b = createHmac("sha256", "grant").update(right).digest();
  return timingSafeEqual(a, b);
}

export function signVoiceGrant(input: { purpose: VoicePurpose; sub: string; leadId: string; ttlSec: number }) {
  const payload: VoiceGrant = {
    purpose: input.purpose,
    sub: input.sub,
    leadId: input.leadId,
    exp: Math.floor(Date.now() / 1000) + input.ttlSec,
  };
  const body = Buffer.from(JSON.stringify(payload)).toString("base64url");
  const sig = createHmac("sha256", secret()).update(body).digest("base64url");
  return `${body}.${sig}`;
}

export function readVoiceGrant(token: string, purpose: VoicePurpose): VoiceGrant | null {
  const [body, sig] = token.split(".");
  if (!body || !sig || token.split(".").length !== 2) return null;
  let expected = "";
  try {
    expected = createHmac("sha256", secret()).update(body).digest("base64url");
  } catch {
    return null;
  }
  if (!safeEqual(sig, expected)) return null;
  try {
    const payload = JSON.parse(Buffer.from(body, "base64url").toString("utf8")) as VoiceGrant;
    if (payload.purpose !== purpose) return null;
    if (!payload.sub || !payload.leadId) return null;
    if (!Number.isFinite(payload.exp) || payload.exp < Math.floor(Date.now() / 1000)) return null;
    return payload;
  } catch {
    return null;
  }
}
