/** A DIALING job that never reaches live audio is recovered after this long. */
export const DIAL_CONNECT_TIMEOUT_MS = 3 * 60 * 1000;
export const MAX_DIAL_ATTEMPTS = 3;

export type RecoveryCall = {
  status: string;
  startedAt: number;
  inMemory: boolean;
};

export type RecoveryAction =
  | { type: "skip" }
  | { type: "cancel"; reason: string }
  | { type: "settle-done" }
  | { type: "retry"; reason: string }
  | { type: "fail"; reason: string };

const ACTIVE = new Set(["QUEUED", "RINGING", "IN_PROGRESS"]);

export function decideRecovery(input: {
  status: string;
  attempts: number;
  claimedAt: number | null;
  now: number;
  timeoutMs: number;
  maxAttempts: number;
  kind: string;
  campaignRunning: boolean;
  consent: boolean;
  isTest: boolean;
  calls: RecoveryCall[];
}): RecoveryAction {
  if (input.status !== "DIALING") return { type: "skip" };
  const active = input.calls.some((call) => {
    if (!ACTIVE.has(call.status)) return false;
    if (call.status === "IN_PROGRESS" && call.inMemory) return true;
    return input.now - call.startedAt < input.timeoutMs;
  });
  if (active) return { type: "skip" };
  if (input.calls.some((call) => call.status === "COMPLETED")) return { type: "settle-done" };
  const age = input.claimedAt == null ? Number.POSITIVE_INFINITY : input.now - input.claimedAt;
  if (age < input.timeoutMs) return { type: "skip" };
  if (input.isTest || !input.consent) return { type: "cancel", reason: "Lead cannot be dialed." };
  if (input.kind === "CAMPAIGN" && !input.campaignRunning) {
    return { type: "cancel", reason: "Campaign paused" };
  }
  const reason = "Call did not connect within 3 minutes.";
  if (input.attempts + 1 >= input.maxAttempts) return { type: "fail", reason };
  return { type: "retry", reason };
}

/** Mirrors Prisma updateMany({ where: { id, status: "PENDING" } }). Only one caller wins. */
export function claimPendingStatus(status: string) {
  return status === "PENDING";
}
