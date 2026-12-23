import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import test from "node:test";
import {
  assertProductionSecrets,
  authSecretValue,
  canAccessLead,
  inboundLeadDefaults,
  isForbiddenSecret,
  labLeadDefaults,
  missingProductionKeys,
  readVoiceGrant,
  signVoiceGrant,
} from "@ai-calling/agent";
import { shouldReuseCall } from "../apps/voice/src/inbound";
import { DIAL_CONNECT_TIMEOUT_MS, decideRecovery } from "../apps/voice/src/dialer-recovery";
import { authorizeExotel, evaluateExotelStatus, presentedStreamToken, streamAllowed } from "../apps/voice/src/exotel-guard";
import { readExotelError } from "../apps/voice/src/exotel";
import { SessionRegistry, idleExpired } from "../apps/voice/src/registry";

process.env.VOICE_INTERNAL_SECRET = "test-voice-secret-value";

const secretFiles = [
  "desk/resources/views/admin/lab.blade.php",
  "desk/public/lab.js",
  "desk/resources/views/auth/login.blade.php",
  ".env.example",
  "desk/.env.example",
  "packages/db/prisma/seed.ts",
];

test("browser files do not receive the voice internal secret or the old seed password", () => {
  for (const file of secretFiles) {
    const source = readFileSync(file, "utf8");
    assert.equal(source.includes("VOICE_INTERNAL_SECRET"), file.endsWith(".env.example"), file);
    assert.equal(source.includes("College@123"), false, file);
  }
  const example = readFileSync(".env.example", "utf8");
  assert.match(example, /ADMIN_PASSWORD=/);
  assert.match(example, /12 characters/i);
});

test("lab grants expire, stay scoped to one lead, and are not dial grants", () => {
  const token = signVoiceGrant({ purpose: "lab", sub: "user-a", leadId: "lead-a", ttlSec: 60 });
  const grant = readVoiceGrant(token, "lab");
  assert.equal(grant?.leadId, "lead-a");
  assert.equal(readVoiceGrant(token, "dial"), null);
  const body = JSON.parse(Buffer.from(token.split(".")[0], "base64url").toString("utf8"));
  assert.equal(body.secret, undefined);
  assert.equal(JSON.stringify(body).includes(process.env.VOICE_INTERNAL_SECRET || "missing"), false);
  const expired = signVoiceGrant({ purpose: "lab", sub: "user-a", leadId: "lead-a", ttlSec: -10 });
  assert.equal(readVoiceGrant(expired, "lab"), null);
  const [bodyPart, sig] = token.split(".");
  assert.equal(readVoiceGrant(`${bodyPart}x.${sig}`, "lab"), null);
  const previous = process.env.VOICE_INTERNAL_SECRET;
  delete process.env.VOICE_INTERNAL_SECRET;
  assert.throws(() => signVoiceGrant({ purpose: "dial", sub: "user-a", leadId: "lead-a", ttlSec: 30 }));
  process.env.VOICE_INTERNAL_SECRET = previous;
});

test("a counsellor grant cannot open another counsellor's lead", () => {
  const counsellor = { role: "COUNSELLOR", counsellorId: "meera" };
  assert.equal(canAccessLead(counsellor, { ownerId: "meera" }), true);
  assert.equal(canAccessLead(counsellor, { ownerId: "rakesh" }), false);
  assert.equal(canAccessLead(counsellor, { ownerId: null }), false);
  assert.equal(canAccessLead({ role: "ADMIN", counsellorId: null }, { ownerId: "rakesh" }), true);
  const token = signVoiceGrant({ purpose: "dial", sub: "meera-user", leadId: "lead-meera", ttlSec: 30 });
  const grant = readVoiceGrant(token, "dial");
  assert.equal(grant?.leadId === "lead-rakesh", false);
});

test("exotel callbacks and streams reject missing, wrong, and foreign tokens", () => {
  const allow = ["203.0.113.10"];
  assert.equal(authorizeExotel({ presentedToken: "", expectedToken: "tok", remoteAddress: "203.0.113.10", allowlist: allow }).ok, false);
  assert.equal(authorizeExotel({ presentedToken: "nope", expectedToken: "tok", remoteAddress: "203.0.113.10", allowlist: allow }).ok, false);
  assert.equal(authorizeExotel({ presentedToken: "tok", expectedToken: "tok", remoteAddress: "198.51.100.2", allowlist: allow }).ok, false);
  assert.equal(authorizeExotel({ presentedToken: "tok", expectedToken: "tok", remoteAddress: "::ffff:203.0.113.10", allowlist: allow }).ok, true);
  const forged = evaluateExotelStatus({
    presentedToken: "forged",
    expectedToken: "tok",
    remoteAddress: "127.0.0.1",
    allowlist: [],
    knownCall: true,
    sidMatches: true,
    currentStatus: "RINGING",
    nextStatus: "COMPLETED",
    lastKey: null,
    eventKey: "sid:completed:",
  });
  assert.equal(forged.http, 401);
  assert.equal(forged.apply, false);
  assert.equal(streamAllowed({ presentedToken: "", expectedToken: "", remoteAddress: "127.0.0.1", allowlist: [], callState: "inbound" }), false);
  assert.equal(streamAllowed({ presentedToken: "in", expectedToken: "in", remoteAddress: "127.0.0.1", allowlist: [], callState: "terminal" }), false);
  assert.equal(streamAllowed({ presentedToken: "in", expectedToken: "in", remoteAddress: "127.0.0.1", allowlist: [], callState: "missing" }), false);
});

test("inbound Voicebot may open the flow URL after Exotel drops the query token", () => {
  const inbound = { queryToken: "", callId: "", inboundToken: "in" };
  assert.equal(presentedStreamToken({ ...inbound, pathname: "/exotel/stream" }), "in");
  assert.equal(presentedStreamToken({ ...inbound, pathname: "/exotel/stream-url" }), "in");
  assert.equal(presentedStreamToken({ ...inbound, pathname: "/exotel/stream/" }), "in");
  assert.equal(presentedStreamToken({ ...inbound, queryToken: "from-query", pathname: "/exotel/stream" }), "from-query");
  assert.equal(presentedStreamToken({ ...inbound, pathname: "/exotel/stream/from-path" }), "from-path");
  assert.equal(presentedStreamToken({ pathname: "/exotel/stream", queryToken: "", callId: "call-1", inboundToken: "in" }), "");
  assert.equal(presentedStreamToken({ ...inbound, pathname: "/" }), "");
});

test("duplicate and backward exotel status events do not apply twice", () => {
  const base = {
    presentedToken: "tok",
    expectedToken: "tok",
    remoteAddress: "127.0.0.1",
    allowlist: [] as string[],
    knownCall: true,
    sidMatches: true,
    nextStatus: "COMPLETED",
    eventKey: "sid:completed:terminal",
  };
  const first = evaluateExotelStatus({ ...base, currentStatus: "IN_PROGRESS", lastKey: null });
  assert.equal(first.apply, true);
  const duplicate = evaluateExotelStatus({ ...base, currentStatus: "COMPLETED", lastKey: base.eventKey });
  assert.equal(duplicate.apply, false);
  assert.equal(duplicate.http, 200);
  const backward = evaluateExotelStatus({ ...base, currentStatus: "COMPLETED", nextStatus: "RINGING", lastKey: null, eventKey: "sid:ringing:" });
  assert.equal(backward.apply, false);
});

test("stuck dial jobs retry, then fail, and never requeue a live or finished call", () => {
  const now = Date.now();
  const old = now - DIAL_CONNECT_TIMEOUT_MS - 1000;
  const common = {
    status: "DIALING",
    attempts: 0,
    claimedAt: old,
    now,
    timeoutMs: DIAL_CONNECT_TIMEOUT_MS,
    maxAttempts: 3,
    kind: "MANUAL",
    campaignRunning: true,
    consent: true,
    isTest: false,
  };
  assert.equal(decideRecovery({ ...common, calls: [{ status: "RINGING", startedAt: old, inMemory: false }] }).type, "retry");
  assert.equal(decideRecovery({ ...common, attempts: 2, calls: [{ status: "RINGING", startedAt: old, inMemory: false }] }).type, "fail");
  assert.equal(decideRecovery({ ...common, calls: [{ status: "IN_PROGRESS", startedAt: old, inMemory: true }] }).type, "skip");
  assert.equal(decideRecovery({ ...common, calls: [{ status: "COMPLETED", startedAt: old, inMemory: false }] }).type, "settle-done");
  assert.equal(decideRecovery({ ...common, claimedAt: now - 1000, calls: [] }).type, "skip");
  assert.equal(decideRecovery({ ...common, kind: "CAMPAIGN", campaignRunning: false, calls: [] }).type, "cancel");
  assert.equal(decideRecovery({ ...common, isTest: true, calls: [] }).type, "cancel");
  assert.equal(decideRecovery({ ...common, consent: false, calls: [] }).type, "cancel");

  const row = { status: "PENDING" };
  const claim = () => {
    if (row.status !== "PENDING") return 0;
    row.status = "DIALING";
    return 1;
  };
  assert.equal(claim(), 1);
  assert.equal(claim(), 0);
});

test("inbound callers and lab leads are isolated from the dial queue", () => {
  assert.equal(inboundLeadDefaults.consent, false);
  assert.equal(inboundLeadDefaults.isTest, false);
  assert.equal(labLeadDefaults.consent, false);
  assert.equal(labLeadDefaults.isTest, true);
  const now = Date.now();
  const action = decideRecovery({
    status: "DIALING",
    attempts: 0,
    claimedAt: now - DIAL_CONNECT_TIMEOUT_MS - 5,
    now,
    timeoutMs: DIAL_CONNECT_TIMEOUT_MS,
    maxAttempts: 3,
    kind: "CAMPAIGN",
    campaignRunning: true,
    consent: labLeadDefaults.consent,
    isTest: labLeadDefaults.isTest,
    calls: [],
  });
  assert.equal(action.type, "cancel");
});

test("production refuses missing or default AUTH_SECRET and VOICE_INTERNAL_SECRET", () => {
  const previous = {
    NODE_ENV: process.env.NODE_ENV,
    AUTH_SECRET: process.env.AUTH_SECRET,
    VOICE_INTERNAL_SECRET: process.env.VOICE_INTERNAL_SECRET,
  };
  try {
    assert.equal(isForbiddenSecret(""), true);
    assert.equal(isForbiddenSecret("dev-only-change-me"), true);
    assert.equal(isForbiddenSecret("replace-with-a-long-random-string"), true);
    assert.equal(isForbiddenSecret("short"), true);
    const env = {
      NODE_ENV: "production",
      AUTH_SECRET: "dev-only-change-me",
      VOICE_INTERNAL_SECRET: "replace-with-another-long-random-string",
    } as NodeJS.ProcessEnv;
    assert.throws(() => assertProductionSecrets(env));
    assert.deepEqual(missingProductionKeys({ ...env, DATABASE_URL: "" }), [
      "DATABASE_URL",
      "AUTH_SECRET",
      "VOICE_INTERNAL_SECRET",
      "EXOTEL_INBOUND_TOKEN",
      "SARVAM_API_KEY",
      "VOICE_PUBLIC_HTTP",
      "VOICE_PUBLIC_WSS",
    ]);
    process.env.NODE_ENV = "development";
    delete process.env.AUTH_SECRET;
    assert.equal(authSecretValue(), "dev-only-change-me");
    process.env.NODE_ENV = "production";
    process.env.AUTH_SECRET = "dev-only-change-me";
    assert.throws(() => authSecretValue());
  } finally {
    if (previous.NODE_ENV === undefined) delete process.env.NODE_ENV;
    else process.env.NODE_ENV = previous.NODE_ENV;
    if (previous.AUTH_SECRET === undefined) delete process.env.AUTH_SECRET;
    else process.env.AUTH_SECRET = previous.AUTH_SECRET;
    if (previous.VOICE_INTERNAL_SECRET === undefined) delete process.env.VOICE_INTERNAL_SECRET;
    else process.env.VOICE_INTERNAL_SECRET = previous.VOICE_INTERNAL_SECRET;
  }
});

test("duplicate inbound start reuses an open call and ignores a finished one", () => {
  assert.equal(shouldReuseCall(null), false);
  assert.equal(shouldReuseCall({ status: "IN_PROGRESS" }), true);
  assert.equal(shouldReuseCall({ status: "RINGING" }), true);
  assert.equal(shouldReuseCall({ status: "COMPLETED" }), false);
  assert.equal(shouldReuseCall({ status: "FAILED" }), false);
});

test("Exotel XML is not stored as a dial note", () => {
  const xml = `Exotel 403: <?xml version="1.0" encoding="UTF-8"?> <TwilioResponse> <RestException> <Status>403</Status> <Message>Your account is not yet KYC compliant. This is mandatory before making outbound calls.</Message> </TwilioResponse>`;
  assert.equal(
    readExotelError(xml),
    "Exotel KYC is pending. Outbound calls are blocked until Exotel verifies the account.",
  );
  assert.equal(
    readExotelError(`<?xml version="1.0"?><TwilioResponse><RestException><Message>KYC pending</Message></RestException></TwilioResponse>`, 403),
    "Exotel KYC is pending. Outbound calls are blocked until Exotel verifies the account.",
  );
  assert.equal(readExotelError("Lead cannot be dialed."), "Lead cannot be dialed.");
  assert.match(readExotelError(`{"Message":"CallerId is invalid"}`, 400), /CallerId is invalid/);
});

test("a reconnected socket cannot keep the previous session", () => {
  const registry = new SessionRegistry<{ abandon(): void; id: string }>();
  const first = { id: "old", abandoned: false, abandon() { this.abandoned = true; } };
  const second = { id: "new", abandoned: false, abandon() { this.abandoned = true; } };
  registry.replace("call-1", first);
  registry.replace("call-1", second);
  assert.equal(first.abandoned, true);
  assert.equal(registry.drop("call-1", first), false);
  assert.equal(registry.get("call-1")?.id, "new");
  assert.equal(registry.drop("call-1", second), true);
  assert.equal(registry.get("call-1"), undefined);
  assert.equal(idleExpired(1_000, 1_000 + 120_000), true);
  assert.equal(idleExpired(1_000, 1_000 + 119_000), false);
});
