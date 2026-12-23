import { randomBytes } from "crypto";
import { prisma } from "@ai-calling/db";
import { loadDesk, normalizePhone, outboundCallLanguage, scheduleExistingNurture, slotWithinWindow, withinCallingWindow } from "@ai-calling/agent";
import { afterCall } from "./after-call";
import { DIAL_CONNECT_TIMEOUT_MS, MAX_DIAL_ATTEMPTS, decideRecovery } from "./dialer-recovery";
import { exotelConfigured, placeCall, readExotelError } from "./exotel";

let ticking = false;

export function startDialer(liveCallIds: () => Set<string> = () => new Set()) {
  setInterval(() => {
    void tick(liveCallIds).catch((error) => console.error("Dialer tick failed", error));
  }, 15000);
  void tick(liveCallIds).catch((error) => console.error("Dialer tick failed", error));
}

async function tick(liveCallIds: () => Set<string>) {
  if (ticking) return;
  ticking = true;
  try {
    await recoverStuckJobs(liveCallIds());
    if (!exotelConfigured()) return;
    const desk = await loadDesk();
    if (!withinCallingWindow(desk.callingStart, desk.callingEnd)) return;
    const active = await prisma.call.count({
      where: { direction: "OUTBOUND", status: { in: ["QUEUED", "RINGING", "IN_PROGRESS"] } },
    });
    const running = await prisma.campaign.findFirst({ where: { status: "RUNNING" }, orderBy: { createdAt: "asc" } });
    const limit = running?.concurrency || 2;
    if (active >= limit) return;
    const jobs = await prisma.dialJob.findMany({
      where: { status: "PENDING", nextAttemptAt: { lte: new Date() } },
      include: { lead: true, campaign: true },
      orderBy: { nextAttemptAt: "asc" },
      take: 10,
    });
    for (const job of jobs) {
      const nowActive = await prisma.call.count({
        where: { direction: "OUTBOUND", status: { in: ["QUEUED", "RINGING", "IN_PROGRESS"] } },
      });
      if (nowActive >= limit) break;
      if (!mayDial(job.lead, job.kind)) {
        await prisma.dialJob.update({
          where: { id: job.id },
          data: { status: "CANCELLED", lastError: "Lead cannot be dialed." },
        });
        continue;
      }
      if (job.kind === "CAMPAIGN" && job.campaign?.status !== "RUNNING") continue;
      const busy = await prisma.call.findFirst({
        where: { leadId: job.leadId, status: { in: ["QUEUED", "RINGING", "IN_PROGRESS"] } },
      });
      if (busy) continue;
      await dialJob(job.id);
    }
  } finally {
    ticking = false;
  }
}

export async function dialJob(jobId: string) {
  const job = await prisma.dialJob.findUnique({ where: { id: jobId }, include: { lead: true } });
  if (!job || job.status === "DONE" || job.status === "CANCELLED" || job.status === "FAILED") return null;
  if (!mayDial(job.lead, job.kind)) {
    await prisma.dialJob.updateMany({
      where: { id: job.id, status: "PENDING" },
      data: { status: "CANCELLED", lastError: "Lead cannot be dialed." },
    });
    return null;
  }
  const desk = await loadDesk();
  if (!withinCallingWindow(desk.callingStart, desk.callingEnd)) {
    await prisma.dialJob.update({
      where: { id: job.id },
      data: { nextAttemptAt: slotWithinWindow(new Date(Date.now() + 60 * 1000), desk.callingStart, desk.callingEnd) },
    });
    return null;
  }
  const claimed = await prisma.dialJob.updateMany({
    where: { id: job.id, status: "PENDING" },
    data: { status: "DIALING", claimedAt: new Date(), lastError: null },
  });
  if (claimed.count !== 1) return null;
  const webhookToken = randomBytes(24).toString("base64url");
  const call = await prisma.call.create({
    data: {
      leadId: job.leadId,
      dialJobId: job.id,
      direction: "OUTBOUND",
      status: "QUEUED",
      language: outboundCallLanguage(job.lead.language),
      toNumber: job.lead.phone,
      fromNumber: process.env.EXOTEL_CALLER_ID || desk.exoPhone,
      attemptNumber: job.attempts + 1,
      webhookToken,
    },
  });
  try {
    const placed = await placeCall({ to: job.lead.phone, callId: call.id, webhookToken });
    await prisma.call.update({
      where: { id: call.id },
      data: { exotelSid: placed.sid || null, status: "RINGING" },
    });
    if (job.lead.status === "NEW") {
      await prisma.lead.update({ where: { id: job.leadId }, data: { status: "CONTACTED" } });
    }
    return call.id;
  } catch (error) {
    const message = readExotelError(error instanceof Error ? error.message : "Call failed");
    await prisma.call.update({
      where: { id: call.id },
      data: { status: "FAILED", endedAt: new Date(), summary: message },
    });
    await scheduleRetry(job.id, message);
    return call.id;
  }
}

export async function manualDial(leadId: string) {
  const lead = await prisma.lead.findUnique({ where: { id: leadId } });
  if (!lead) throw new Error("Lead not found");
  if (lead.isTest) throw new Error("Test leads are not dialed.");
  if (!lead.consent) throw new Error("This lead has not given consent for a call.");
  if (!normalizePhone(lead.phone)) throw new Error("Enter a valid mobile number before calling.");
  const desk = await loadDesk();
  if (!withinCallingWindow(desk.callingStart, desk.callingEnd)) {
    throw new Error(`Calls only go out between ${desk.callingStart}:00 and ${desk.callingEnd}:00 IST.`);
  }
  if (!exotelConfigured()) throw new Error("Exotel is not configured. Add the API keys and a public WebSocket URL.");
  const existing = await prisma.dialJob.findFirst({
    where: { leadId, status: { in: ["PENDING", "DIALING"] } },
  });
  const job =
    existing ||
    (await prisma.dialJob.create({
      data: { leadId, kind: "MANUAL", status: "PENDING", nextAttemptAt: new Date() },
    }));
  return dialJob(job.id);
}

async function scheduleRetry(jobId: string, reason: string) {
  const job = await prisma.dialJob.findUnique({ where: { id: jobId } });
  if (!job || job.status === "DONE" || job.status === "CANCELLED" || job.status === "FAILED") return;
  const desk = await loadDesk();
  const attempts = job.attempts + 1;
  if (attempts >= MAX_DIAL_ATTEMPTS) {
    const failed = await prisma.dialJob.updateMany({
      where: { id: jobId, status: job.status, attempts: job.attempts },
      data: { status: "FAILED", attempts, lastError: reason },
    });
    if (failed.count !== 1) return;
    const lead = await prisma.lead.findUnique({ where: { id: job.leadId } });
    const protectedLead = !lead
      || lead.score === "HOT"
      || lead.score === "WARM"
      || lead.status === "INTERESTED"
      || lead.status === "ENROLLED"
      || lead.status === "NOT_INTERESTED"
      || lead.status === "TRANSFERRED";
    await prisma.followUp.create({
      data: {
        leadId: job.leadId,
        dueAt: slotWithinWindow(new Date(), desk.callingStart, desk.callingEnd),
        reason: "No answer after 3 attempts. Staff should decide the next step.",
        autoCall: false,
        status: "PENDING",
        counsellorId: lead?.ownerId,
      },
    });
    await prisma.lead.update({
      where: { id: job.leadId },
      data: {
        status: "FOLLOW_UP",
        ...(lead?.score === "UNQUALIFIED" && !protectedLead ? { score: "COLD" } : {}),
      },
    });
    if (lead?.score === "UNQUALIFIED" && !protectedLead) {
      await scheduleExistingNurture(lead.id, lead.ownerId);
    }
    return;
  }
  const next = slotWithinWindow(new Date(Date.now() + 4 * 60 * 60 * 1000), desk.callingStart, desk.callingEnd);
  await prisma.dialJob.updateMany({
    where: { id: jobId, status: job.status, attempts: job.attempts },
    data: { status: "PENDING", attempts, nextAttemptAt: next, lastError: reason, claimedAt: null },
  });
}

async function recoverStuckJobs(liveCallIds: Set<string>) {
  const now = Date.now();
  const jobs = await prisma.dialJob.findMany({
    where: { status: "DIALING" },
    include: { lead: true, campaign: true, calls: true },
  });
  for (const job of jobs) {
    const action = decideRecovery({
      status: job.status,
      attempts: job.attempts,
      claimedAt: job.claimedAt ? job.claimedAt.getTime() : null,
      now,
      timeoutMs: DIAL_CONNECT_TIMEOUT_MS,
      maxAttempts: MAX_DIAL_ATTEMPTS,
      kind: job.kind,
      campaignRunning: job.campaign?.status === "RUNNING",
      consent: job.lead.consent || (job.kind === "FOLLOW_UP" && job.lead.callbackOk),
      isTest: job.lead.isTest,
      calls: job.calls.map((call) => ({
        status: call.status,
        startedAt: call.startedAt.getTime(),
        inMemory: liveCallIds.has(call.id),
      })),
    });
    if (action.type === "skip") continue;
    if (action.type === "cancel") {
      await prisma.dialJob.updateMany({
        where: { id: job.id, status: "DIALING", claimedAt: job.claimedAt },
        data: { status: "CANCELLED", lastError: action.reason },
      });
      continue;
    }
    if (action.type === "settle-done") {
      await prisma.dialJob.updateMany({
        where: { id: job.id, status: "DIALING", claimedAt: job.claimedAt },
        data: { status: "DONE" },
      });
      continue;
    }
    await prisma.call.updateMany({
      where: { dialJobId: job.id, status: { in: ["QUEUED", "RINGING", "IN_PROGRESS"] } },
      data: { status: "NO_ANSWER", endedAt: new Date(), outcome: "NO_ANSWER" },
    });
    await scheduleRetry(job.id, action.reason);
  }
}

function mayDial(lead: { isTest: boolean; consent: boolean; callbackOk: boolean; phone: string }, kind: string) {
  if (lead.isTest || !normalizePhone(lead.phone)) return false;
  if (lead.consent) return true;
  return kind === "FOLLOW_UP" && lead.callbackOk;
}

export async function onCallTerminal(callId: string) {
  await afterCall(callId);
  const call = await prisma.call.findUnique({ where: { id: callId }, include: { dialJob: true } });
  if (!call?.dialJob) return;
  if (call.dialJob.status === "DONE" || call.dialJob.status === "CANCELLED") return;
  const missed = call.status === "NO_ANSWER" || call.status === "BUSY" || call.status === "FAILED";
  if (missed) {
    await scheduleRetry(call.dialJob.id, call.status);
    return;
  }
  const settled = await prisma.dialJob.updateMany({
    where: { id: call.dialJob.id, status: "DIALING" },
    data: { status: "DONE" },
  });
  if (settled.count !== 1) return;
  if (call.dialJob.followUpId && call.status === "COMPLETED") {
    await prisma.followUp.update({
      where: { id: call.dialJob.followUpId },
      data: { status: "DONE", completedAt: new Date() },
    });
  }
}
