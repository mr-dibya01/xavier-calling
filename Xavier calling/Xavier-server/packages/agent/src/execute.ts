import { feeSummary, scholarshipSummary } from "./fees";
import { prisma, type Prisma } from "@ai-calling/db";
import { PLACEHOLDER_NAMES, looksLikeQuestion, type FlowState } from "./conversation";
import { toEnglishName } from "./english-name";
import { enquiryFromConversation, needsPlainExplain } from "./hotel-knowledge";
import { isFlowSnapshot } from "./flow-persist";
import { langEnum, languageName, type Lang } from "./languages";
import { inboundLeadDefaults, labLeadDefaults } from "./access";
import { isNightHour, nextIstSlot, normalizePhone, slotWithinWindow } from "./hours";
import { sendWauperCampaign, whatsappPersistStatus } from "./whatsapp";
import type { KitItem } from "./kit";

export type Desk = {
  collegeName: string;
  collegeCity: string;
  collegeAddress?: string;
  collegeWebsite?: string;
  academicYear: string;
  defaultLanguage: string;
  voiceOpenChat: string;
  feeSummary: string;
  hostelSummary: string;
  scholarshipNote?: string;
  alumniStory?: string;
  documentList?: string;
  brochureUrl: string;
  catalogUrl: string;
  eventsNote: string;
  callingStart: number;
  callingEnd: number;
  exoPhone: string;
  callVoice: string;
  agentField: string;
  courses: Array<{
    id: string;
    name: string;
    eligibility: string;
    fees: string;
    duration: string;
    seats: string | null;
    intake: string;
    description: string;
  }>;
  articles: Array<{ id: string; title: string; category: string; body: string }>;
  counsellors: Array<{ id: string; name: string; phone: string; available: boolean }>;
};

export async function loadDesk(): Promise<Desk> {
  const [settings, courses, articles, counsellors] = await Promise.all([
    prisma.setting.findMany(),
    prisma.course.findMany({ orderBy: { name: "asc" } }),
    prisma.knowledgeArticle.findMany({ orderBy: { title: "asc" } }),
    prisma.counsellor.findMany({ orderBy: { name: "asc" } }),
  ]);
  const map = Object.fromEntries(settings.map((setting) => [setting.key, setting.value]));
  return {
    collegeName: map.collegeName || "the college",
    collegeCity: map.collegeCity || "Bhubaneswar",
    collegeAddress: map.collegeAddress || "",
    collegeWebsite: map.collegeWebsite || "",
    academicYear: map.academicYear || "",
    defaultLanguage: map.defaultLanguage || "hi",
    voiceOpenChat: map.voiceOpenChat || "",
    feeSummary,
    hostelSummary: map.hostelSummary || "",
    scholarshipNote: map.scholarshipNote || "",
    alumniStory: map.alumniStory || "",
    documentList: map.documentList || "",
    brochureUrl: map.brochureUrl || "",
    catalogUrl: map.catalogUrl || "",
    eventsNote: map.eventsNote || "",
    callingStart: clampHour(Number(map.callingStart || 9), 9, 20),
    callingEnd: clampHour(Number(map.callingEnd || 20), 10, 20),
    exoPhone: map.exoPhone || "",
    callVoice: map.callVoice || "priya",
    agentField: (map.agentField || "education").trim() || "education",
    courses,
    articles,
    counsellors,
  };
}

function clampHour(value: number, min: number, max: number) {
  if (!Number.isFinite(value)) return min;
  return Math.min(max, Math.max(min, value));
}

export function audienceStatuses(audience: "NEW" | "INTERESTED" | "BOTH") {
  if (audience === "NEW") return ["NEW"] as const;
  if (audience === "INTERESTED") return ["INTERESTED"] as const;
  return ["NEW", "INTERESTED"] as const;
}

export async function enqueueForRunningCampaigns(leadId: string) {
  const lead = await prisma.lead.findUnique({ where: { id: leadId } });
  if (!lead?.consent || lead.isTest) return;
  if (lead.status !== "NEW" && lead.status !== "INTERESTED") return;
  const campaigns = await prisma.campaign.findMany({ where: { status: "RUNNING" } });
  for (const campaign of campaigns) {
    const allowed = audienceStatuses(campaign.audience) as readonly string[];
    if (!allowed.includes(lead.status)) continue;
    const existing = await prisma.dialJob.findFirst({
      where: { leadId, status: { in: ["PENDING", "DIALING"] } },
    });
    if (existing) continue;
    await prisma.dialJob.create({
      data: {
        leadId,
        campaignId: campaign.id,
        kind: "CAMPAIGN",
        status: "PENDING",
        nextAttemptAt: new Date(),
      },
    });
  }
}

export type ToolContext = {
  callId: string;
  leadId: string | null;
  language: Lang | "auto";
  setLanguage: (language: Lang) => void;
  setLeadId: (leadId: string) => void;
};

export type PendingTransfer = { counsellorId: string; name: string; phone: string };

export type ToolEffect = {
  name: string;
  note: string;
  result: Record<string, unknown>;
  pendingTransfer?: PendingTransfer;
  ended?: boolean;
};

type Json = Record<string, unknown>;

export async function executeTool(name: string, args: Json, ctx: ToolContext): Promise<ToolEffect> {
  switch (name) {
    case "save_student_profile":
      return saveProfile(args, ctx);
    case "qualify_lead":
      return qualifyLead(args, ctx);
    case "schedule_followup":
      return scheduleFollowup(args, ctx);
    case "transfer_to_counsellor":
      return transfer(args, ctx);
    case "end_call":
      return endCall(args, ctx);
    default:
      return { name, note: `Unknown tool ${name}`, result: { ok: false } };
  }
}

async function ensureLead(ctx: ToolContext) {
  if (ctx.leadId) {
    const lead = await prisma.lead.findUnique({ where: { id: ctx.leadId } });
    if (lead) return lead;
  }
  const call = await prisma.call.findUnique({ where: { id: ctx.callId } });
  const phone = call?.fromNumber && normalizePhone(call.fromNumber);
  if (phone) {
    const existing = await prisma.lead.findUnique({ where: { phone } });
    if (existing) {
      ctx.setLeadId(existing.id);
      await prisma.call.update({ where: { id: ctx.callId }, data: { leadId: existing.id } });
      return existing;
    }
  }
  const inbound = call?.direction === "INBOUND";
  const browser = !call || call.direction === "BROWSER";
  const created = await prisma.lead.create({
    data: {
      name: inbound ? "Inbound caller" : browser ? "Lab caller" : "New student",
      phone: phone || `+918${Date.now().toString().slice(-9)}`,
      source: inbound ? inboundLeadDefaults.source : browser ? labLeadDefaults.source : "manual",
      consent: false,
      callbackOk: inbound,
      isTest: browser,
      language: langEnum(ctx.language),
      status: "NEW",
    },
  });
  ctx.setLeadId(created.id);
  await prisma.call.update({ where: { id: ctx.callId }, data: { leadId: created.id } });
  return created;
}

async function saveProfile(args: Json, ctx: ToolContext): Promise<ToolEffect> {
  const lead = await ensureLead(ctx);
  const data: Prisma.LeadUpdateInput = {};
  if (typeof args.name === "string" && args.name.trim()) data.name = toEnglishName(args.name.trim());
  if (typeof args.city === "string") data.city = args.city.trim();
  if (typeof args.stream === "string") data.stream = args.stream.trim();
  if (typeof args.courseInterest === "string") data.courseInterest = args.courseInterest.trim();
  if (typeof args.studyLevel === "string" && args.studyLevel.trim()) data.studyLevel = args.studyLevel.trim();
  if (typeof args.interested === "boolean") data.interested = args.interested;
  if (typeof args.entranceExam === "string") data.entranceExam = args.entranceExam.trim();
  if (typeof args.intakeYear === "string") data.intakeYear = args.intakeYear.trim();
  if (typeof args.bestTime === "string") data.bestTime = args.bestTime.trim();
  if (typeof args.email === "string") data.email = args.email.trim();
  if (typeof args.appearing === "boolean") data.appearing = args.appearing;
  if (typeof args.percentage === "number" && Number.isFinite(args.percentage)) data.percentage = args.percentage;
  if (typeof args.parentPhone === "string") {
    data.parentPhone = normalizePhone(args.parentPhone) || args.parentPhone.trim();
  }
  if (args.parentDecision === "yes" || args.parentDecision === "no") data.parentDecision = args.parentDecision;
  if (args.parentInvolved === true) data.parentDecision = "yes";
  if (typeof args.budgetComfort === "string" && args.budgetComfort.trim()) data.budgetComfort = args.budgetComfort.trim();
  if (args.language === "or" || args.language === "hi" || args.language === "en") {
    data.language = langEnum(args.language);
    ctx.setLanguage(args.language);
    await prisma.call.update({ where: { id: ctx.callId }, data: { language: langEnum(args.language) } });
  }
  if (typeof args.phone === "string") {
    const phone = normalizePhone(args.phone);
    if (phone && phone !== lead.phone) {
      const clash = await prisma.lead.findUnique({ where: { phone } });
      if (!clash) data.phone = phone;
    }
  }
  if (lead.status === "NEW") data.status = "CONTACTED";
  const updated = await prisma.lead.update({ where: { id: lead.id }, data });
  if (args.budgetComfort === "comfortable") {
    await queueFeeWhatsApp(updated);
  }
  return {
    name: "save_student_profile",
    note: `Saved profile for ${updated.name}.`,
    result: { ok: true, leadId: updated.id, name: updated.name },
  };
}

async function queueFeeWhatsApp(lead: { id: string; name: string; phone: string | null }) {
  if (!lead.phone) return;
  const recent = await prisma.whatsAppMessage.findFirst({
    where: { leadId: lead.id, template: "fees-scholarship", createdAt: { gte: new Date(Date.now() - 60 * 60 * 1000) } },
  });
  if (recent) return;
  const desk = await loadDesk();
  const fee = desk.feeSummary.trim() || "A counsellor shares the approved fee sheet.";
  const scholarship = desk.articles.find((item) => /scholar/i.test(`${item.title} ${item.category}`))?.body
    || "Scholarship notes are confirmed by a counsellor from the approved sheet.";
  const body = `${fee} ${scholarship} This WhatsApp note is not a payment.`.replace(/\s+/g, " ").trim();
  await prisma.whatsAppMessage.create({
    data: {
      leadId: lead.id,
      toPhone: lead.phone,
      template: "fees-scholarship",
      body,
      status: "QUEUED",
    },
  });
  try {
    const sent = await sendWauperCampaign({
      to: lead.phone,
      name: lead.name,
      template: "fees-scholarship",
      source: "Priya fees",
    });
    const status = whatsappPersistStatus(sent);
    await prisma.whatsAppMessage.updateMany({
      where: { leadId: lead.id, template: "fees-scholarship", status: "QUEUED" },
      data: {
        status,
        lastError: sent.ok ? null : sent.error || "Send failed",
      },
    });
  } catch (error) {
    console.error("WhatsApp send failed", error instanceof Error ? error.message : "error");
  }
}

export async function markStudentInterest(leadId: string) {
  const lead = await prisma.lead.findUnique({ where: { id: leadId } });
  if (!lead) return;
  if (lead.status === "ENROLLED" || lead.status === "TRANSFERRED" || lead.status === "CLOSED") {
    await prisma.lead.update({ where: { id: leadId }, data: { interested: true } });
    return;
  }
  await prisma.lead.update({
    where: { id: leadId },
    data: {
      interested: true,
      status: "INTERESTED",
      score: lead.score === "HOT" ? "HOT" : "WARM",
    },
  });
}

function kitText(item: KitItem, desk: Desk, name: string) {
  if (item === "brochure") {
    const url = desk.brochureUrl.trim();
    return url ? `Brochure for ${name} at ${desk.collegeName}: ${url}` : "";
  }
  if (item === "catalog") {
    const url = desk.catalogUrl.trim();
    return url ? `Catalog for ${name} at ${desk.collegeName}: ${url}` : "";
  }
  const note = desk.eventsNote.trim();
  return note ? `Events at ${desk.collegeName}: ${note}` : "";
}

/** Send only the chosen kit rows to this lead. Does not flush any other queue. */
export async function deliverKit(leadId: string, items: KitItem[]) {
  const lead = await prisma.lead.findUnique({ where: { id: leadId } });
  const sent: KitItem[] = [];
  const missing: KitItem[] = [];
  if (!lead?.phone) return { sent, missing: items };
  const desk = await loadDesk();
  for (const item of items) {
    const body = kitText(item, desk, lead.name);
    if (!body) {
      missing.push(item);
      await prisma.whatsAppMessage.create({
        data: {
          leadId,
          toPhone: lead.phone,
          template: item,
          body: "link missing",
          status: "SKIPPED",
          lastError: "link missing",
        },
      });
      continue;
    }
    const message = await prisma.whatsAppMessage.create({
      data: { leadId, toPhone: lead.phone, template: item, body, status: "QUEUED" },
    });
    try {
      const result = await sendWauperCampaign({
        to: lead.phone,
        name: lead.name,
        template: item,
        body,
        source: "Admission kit",
      });
      await prisma.whatsAppMessage.update({
        where: { id: message.id },
        data: {
          status: whatsappPersistStatus(result),
          lastError: result.ok ? null : result.error || "Send failed",
        },
      });
      if (result.ok) sent.push(item);
    } catch (error) {
      await prisma.whatsAppMessage.update({
        where: { id: message.id },
        data: { status: "FAILED", lastError: error instanceof Error ? error.message : "Send failed" },
      });
    }
  }
  return { sent, missing };
}

async function qualifyLead(args: Json, ctx: ToolContext): Promise<ToolEffect> {
  const lead = await ensureLead(ctx);
  let score = args.score === "HOT" || args.score === "WARM" || args.score === "COLD" ? args.score : "WARM";
  let status =
    args.status === "INTERESTED" ||
    args.status === "NOT_INTERESTED" ||
    args.status === "FOLLOW_UP" ||
    args.status === "CONTACTED"
      ? args.status
      : "CONTACTED";
  if (status === "NOT_INTERESTED") score = "COLD";
  if (!lead.courseInterest && score === "HOT") score = "WARM";
  const reason = typeof args.reason === "string" ? args.reason.trim() : "Updated from the call.";
  await prisma.lead.update({
    where: { id: lead.id },
    data: {
      score: score as "UNQUALIFIED" | "HOT" | "WARM" | "COLD",
      status: status as "NEW" | "CONTACTED" | "INTERESTED" | "NOT_INTERESTED" | "FOLLOW_UP" | "TRANSFERRED" | "ENROLLED" | "CLOSED",
      ...(status === "NOT_INTERESTED" ? { interested: false } : {}),
    },
  });
  await prisma.note.create({
    data: { leadId: lead.id, body: `Qualification (${score}): ${reason}` },
  });
  await prisma.call.update({
    where: { id: ctx.callId },
    data: { summary: reason, outcome: status === "NOT_INTERESTED" ? "NOT_INTERESTED" : status === "INTERESTED" ? "INTERESTED" : undefined },
  });
  if (status === "NOT_INTERESTED") {
    await prisma.dialJob.updateMany({
      where: { leadId: lead.id, status: "PENDING" },
      data: { status: "CANCELLED", lastError: "Lead is not interested" },
    });
    await prisma.followUp.updateMany({
      where: { leadId: lead.id, status: "PENDING", reason: { startsWith: "nurture:" } },
      data: { status: "CANCELLED" },
    });
    await prisma.whatsAppMessage.updateMany({
      where: { leadId: lead.id, status: "QUEUED", template: { startsWith: "nurture-" } },
      data: { status: "SKIPPED", lastError: "Lead is not interested" },
    });
  } else if (status === "INTERESTED" && score !== "HOT") {
    await enqueueForRunningCampaigns(lead.id);
  }
  if (score === "HOT") {
    await cancelNurture(lead.id);
    await ensureVisit(lead.id);
    await alertCounsellor(lead.id, lead.name, lead.ownerId);
  } else if (status !== "NOT_INTERESTED" && (score === "WARM" || score === "COLD")) {
    await scheduleNurture(lead.id, lead.ownerId);
  }
  return {
    name: "qualify_lead",
    note: `Qualification ${score} / ${status}: ${reason}`,
    result: { ok: true, score, status },
  };
}

export async function createFollowUp(input: {
  leadId: string;
  dueAt: Date;
  reason: string;
  counsellorId?: string | null;
  autoCall?: boolean;
  callingStart: number;
  callingEnd: number;
}) {
  const dueAt = slotWithinWindow(input.dueAt, input.callingStart, input.callingEnd);
  const follow = await prisma.followUp.create({
    data: {
      leadId: input.leadId,
      dueAt,
      reason: input.reason,
      autoCall: input.autoCall !== false,
      counsellorId: input.counsellorId || null,
      status: "PENDING",
    },
  });
  const lead = await prisma.lead.findUnique({ where: { id: input.leadId } });
  const nurture = input.reason.startsWith("nurture:");
  const mayDial = Boolean(lead && !lead.isTest && (lead.consent || (!nurture && lead.callbackOk)));
  if (follow.autoCall && mayDial) {
    await prisma.dialJob.create({
      data: {
        leadId: input.leadId,
        followUpId: follow.id,
        kind: "FOLLOW_UP",
        status: "PENDING",
        nextAttemptAt: dueAt,
      },
    });
  }
  if (
    lead &&
    lead.status !== "NOT_INTERESTED" &&
    lead.status !== "ENROLLED" &&
    lead.status !== "TRANSFERRED" &&
    lead.status !== "INTERESTED"
  ) {
    await prisma.lead.update({ where: { id: lead.id }, data: { status: "FOLLOW_UP" } });
  }
  return follow;
}

async function scheduleFollowup(args: Json, ctx: ToolContext): Promise<ToolEffect> {
  const lead = await ensureLead(ctx);
  const desk = await loadDesk();
  const parsed = typeof args.dueAt === "string" ? new Date(args.dueAt) : nextIstSlot(1, 11, 0);
  const dueAt = Number.isNaN(parsed.getTime()) ? nextIstSlot(1, 11, 0) : parsed;
  const reason = typeof args.reason === "string" && args.reason.trim() ? args.reason.trim() : "Student asked for a later call.";
  const autoCall = !(args.autoCall === false || args.autoCall === "false");
  const follow = await createFollowUp({
    leadId: lead.id,
    dueAt,
    reason,
    counsellorId: lead.ownerId,
    autoCall,
    callingStart: desk.callingStart,
    callingEnd: desk.callingEnd,
  });
  await prisma.call.update({ where: { id: ctx.callId }, data: { outcome: "CALLBACK", summary: reason } });
  return {
    name: "schedule_followup",
    note: `Follow-up ${follow.dueAt.toISOString()}: ${reason}`,
    result: { ok: true, dueAt: follow.dueAt.toISOString() },
  };
}

async function transfer(args: Json, ctx: ToolContext): Promise<ToolEffect> {
  const lead = await ensureLead(ctx);
  const desk = await loadDesk();
  const reason = typeof args.reason === "string" ? args.reason.trim() : "Student needs a counsellor.";
  const owner = desk.counsellors.find((counsellor) => counsellor.id === lead.ownerId && counsellor.available);
  const counsellor = owner || desk.counsellors.find((item) => item.available);
  if (!counsellor) {
    await createFollowUp({
      leadId: lead.id,
      dueAt: nextIstSlot(0, desk.callingStart, 30),
      reason: `No counsellor was free. ${reason}`,
      autoCall: false,
      callingStart: desk.callingStart,
      callingEnd: desk.callingEnd,
    });
    return {
      name: "transfer_to_counsellor",
      note: "No counsellor available. Follow-up booked.",
      result: { ok: false, reason: "none_available" },
    };
  }
  await prisma.lead.update({
    where: { id: lead.id },
    data: { ownerId: counsellor.id, status: "TRANSFERRED" },
  });
  await prisma.call.update({
    where: { id: ctx.callId },
    data: { transferRequested: true, counsellorId: counsellor.id, summary: reason },
  });
  await prisma.note.create({
    data: { leadId: lead.id, body: `Transfer requested to ${counsellor.name}: ${reason}` },
  });
  return {
    name: "transfer_to_counsellor",
    note: `Transfer requested to ${counsellor.name}.`,
    result: { ok: true, counsellor: counsellor.name },
    pendingTransfer: { counsellorId: counsellor.id, name: counsellor.name, phone: counsellor.phone },
  };
}

export async function finalizeTransfer(callId: string, bridged: boolean) {
  const call = await prisma.call.findUnique({ where: { id: callId } });
  if (!call) return;
  const desk = await loadDesk();
  if (bridged) {
    await prisma.call.update({
      where: { id: callId },
      data: { outcome: "TRANSFERRED", status: "COMPLETED", endedAt: new Date(), summary: call.summary || "Bridged to counsellor." },
    });
    return;
  }
  if (call.leadId) {
    await createFollowUp({
      leadId: call.leadId,
      dueAt: new Date(Date.now() + 2 * 60 * 60 * 1000),
      reason: "Call could not be bridged. Counsellor callback.",
      counsellorId: call.counsellorId,
      autoCall: true,
      callingStart: desk.callingStart,
      callingEnd: desk.callingEnd,
    });
    await prisma.lead.update({
      where: { id: call.leadId },
      data: { status: "FOLLOW_UP" },
    });
  }
  await prisma.call.update({
    where: { id: callId },
    data: { outcome: "CALLBACK", summary: "Transfer requested. Bridge unavailable, follow-up booked." },
  });
}

export async function recordCallEnquiry(callId: string, flow: FlowState) {
  const call = await prisma.call.findUnique({
    where: { id: callId },
    include: { lead: true, turns: { orderBy: { createdAt: "asc" }, take: 80 } },
  });
  if (!call?.lead) return;
  const built = enquiryFromConversation(flow);
  const lead = call.lead;
  const data: Prisma.LeadUpdateInput = {};
  if (typeof built.patch.name === "string") {
    const english = toEnglishName(built.patch.name.trim());
    if (english && !PLACEHOLDER_NAMES.includes(english)) {
      data.name = english;
    }
  }
  if (typeof built.patch.courseInterest === "string") data.courseInterest = built.patch.courseInterest;
  if (typeof built.patch.studyLevel === "string") data.studyLevel = built.patch.studyLevel;
  if (typeof built.patch.interested === "boolean") data.interested = built.patch.interested;
  if (typeof built.patch.city === "string") data.city = built.patch.city;
  if (typeof built.patch.stream === "string") data.stream = built.patch.stream;
  if (typeof built.patch.percentage === "number") data.percentage = built.patch.percentage;
  if (typeof built.patch.appearing === "boolean") data.appearing = built.patch.appearing;
  if (built.patch.parentDecision === "yes" || built.patch.parentDecision === "no") data.parentDecision = built.patch.parentDecision;
  if (typeof built.patch.budgetComfort === "string") data.budgetComfort = built.patch.budgetComfort;
  if (typeof built.patch.intakeYear === "string") data.intakeYear = built.patch.intakeYear;
  if (typeof built.patch.bestTime === "string") data.bestTime = built.patch.bestTime;
  if (lead.status === "NEW" && (data.name || data.courseInterest || data.city)) data.status = "CONTACTED";
  if (Object.keys(data).length) {
    await prisma.lead.update({ where: { id: lead.id }, data });
  }
  const asked = call.turns
    .filter((turn) => turn.speaker === "STUDENT" && !isFlowSnapshot(turn.text) && (looksLikeQuestion(turn.text) || needsPlainExplain(turn.text)))
    .map((turn) => turn.text.replace(/\s+/g, " ").trim())
    .filter(Boolean)
    .slice(-6);
  const body = [`Call enquiry ${callId}`, ...built.lines, asked.length ? `Questions: ${asked.join(" | ")}` : ""].filter(Boolean).join("\n");
  const marker = `Call enquiry ${callId}`;
  const existing = await prisma.note.findFirst({ where: { leadId: lead.id, body: { startsWith: marker } } });
  if (existing) {
    await prisma.note.update({ where: { id: existing.id }, data: { body } });
  } else {
    await prisma.note.create({ data: { leadId: lead.id, body } });
  }
  const generic = !call.summary || /^(Call ended\.|Admission questions completed\.|Caller chose to end the call\.|Student is not interested\.|Student asked for a later call\.)$/.test(call.summary);
  const ours = Boolean(call.summary && /^(Name|Course|Class 12|Stream|City|Parents|Fee talk|Intake|Campus visit):/.test(call.summary));
  if (generic || ours) {
    await prisma.call.update({ where: { id: callId }, data: { summary: built.summary.slice(0, 500) } });
  }
}

async function endCall(args: Json, ctx: ToolContext): Promise<ToolEffect> {
  const outcome = typeof args.outcome === "string" ? args.outcome : "INCOMPLETE";
  const summary = typeof args.summary === "string" ? args.summary : "Call ended.";
  const allowed = ["INTERESTED", "NOT_INTERESTED", "CALLBACK", "TRANSFERRED", "WRONG_NUMBER", "INCOMPLETE", "ENROLLED"];
  const call = await prisma.call.findUnique({ where: { id: ctx.callId } });
  const started = call?.startedAt.getTime() || Date.now();
  const keepEnquiry = Boolean(call?.summary && /^(Name|Course|Class 12|Stream|City|Parents|Fee talk|Intake|Campus visit):/.test(call.summary));
  await prisma.call.update({
    where: { id: ctx.callId },
    data: {
      outcome: (allowed.includes(outcome) ? outcome : "INCOMPLETE") as "INCOMPLETE",
      summary: keepEnquiry ? call?.summary : summary,
      status: "COMPLETED",
      endedAt: new Date(),
      durationSec: Math.max(1, Math.round((Date.now() - started) / 1000)),
    },
  });
  return {
    name: "end_call",
    note: `Call ended (${outcome}): ${summary}`,
    result: { ok: true },
    ended: true,
  };
}

const nurtureSteps = [
  { day: 1, template: "nurture-1", call: false, text: "Campus video and a free visit. Reply or tap visit and a counsellor will call. This is not a payment link." },
  { day: 2, template: "nurture-2", call: false, text: "An alumni note from Xavier Hotel Management. A counsellor can share the full story on a campus visit." },
  { day: 5, template: "nurture-5", call: false, text: "Scholarship notes are confirmed by a counsellor from the approved sheet. This is not a payment link." },
  { day: 7, template: "nurture-7", call: false, text: "A note for parents: the counsellor explains the programme, hostel, and a free campus visit. This is not a payment link." },
  { day: 10, template: "nurture-10", call: false, text: "Reminder: 2026-27 admission at Xavier Hotel Management. A counsellor can book a free campus visit." },
  { day: 15, template: "nurture-15", call: false, text: "Reminder: the counsellor is available in calling hours, 9:00 to 20:00 IST." },
  { day: 20, template: "nurture-20", call: false, text: "Reminder: campus visits are free. Fee figures stay with the counsellor. This is not a payment link." },
  { day: 30, template: "nurture-30", call: false, text: "Last reminder in this sequence. A counsellor can still help with the 2026-27 session." },
];

export async function scheduleNurture(leadId: string, ownerId: string | null) {
  const existing = await prisma.followUp.findFirst({ where: { leadId, reason: { startsWith: "nurture:" } } });
  if (existing) return;
  const desk = await loadDesk();
  const lead = await prisma.lead.findUnique({ where: { id: leadId } });
  const steps = [
    ...nurtureSteps,
    { day: 3, template: "nurture-3", call: true, text: "AI call if there has been no reply." },
  ];
  for (const step of steps) {
    const dueAt = slotWithinWindow(new Date(Date.now() + step.day * 24 * 60 * 60 * 1000), desk.callingStart, desk.callingEnd);
    await createFollowUp({
      leadId,
      dueAt,
      reason: `nurture:${step.day} ${step.text}`,
      counsellorId: ownerId,
      autoCall: step.call,
      callingStart: desk.callingStart,
      callingEnd: desk.callingEnd,
    });
    if (!step.call && lead?.consent) {
      await prisma.whatsAppMessage.create({
        data: { leadId, toPhone: step.day === 7 && lead.parentPhone ? lead.parentPhone : lead.phone, template: step.template, body: step.text, sendAt: dueAt, status: "QUEUED" },
      });
    }
  }
}

async function cancelNurture(leadId: string) {
  await prisma.followUp.updateMany({
    where: { leadId, status: "PENDING", reason: { startsWith: "nurture:" } },
    data: { status: "CANCELLED" },
  });
  const pending = await prisma.followUp.findMany({ where: { leadId, reason: { startsWith: "nurture:" } }, select: { id: true } });
  if (pending.length) {
    await prisma.dialJob.updateMany({
      where: { leadId, status: "PENDING", followUpId: { in: pending.map((item) => item.id) } },
      data: { status: "CANCELLED", lastError: "Lead is hot" },
    });
  }
  await prisma.whatsAppMessage.updateMany({
    where: { leadId, status: "QUEUED", template: { startsWith: "nurture-" } },
    data: { status: "SKIPPED" },
  });
}

async function ensureVisit(leadId: string) {
  const open = await prisma.campusVisit.findFirst({ where: { leadId, status: { in: ["REQUESTED", "BOOKED"] } } });
  if (!open) await prisma.campusVisit.create({ data: { leadId, status: "REQUESTED" } });
}

async function alertCounsellor(leadId: string, name: string, ownerId: string | null) {
  const counsellor = ownerId ? await prisma.counsellor.findUnique({ where: { id: ownerId } }) : await prisma.counsellor.findFirst({ where: { available: true }, orderBy: { name: "asc" } });
  await prisma.whatsAppMessage.create({
    data: {
      leadId,
      toPhone: counsellor?.phone || null,
      template: "hot-alert",
      body: `${name} is a hot lead. Please call during 9:00–20:00 IST and confirm the campus visit. Do not send a payment link.`,
      status: "QUEUED",
    },
  });
}

export function collegeSheet(desk: Desk) {
  const courses = desk.courses
    .map((course) => `${course.name} | eligibility: ${course.eligibility} | fees: ${course.fees} | duration: ${course.duration} | seats: ${course.seats || "—"} | intake: ${course.intake} | ${course.description}`)
    .join("\n");
  const articles = desk.articles
    .slice(0, 10)
    .map((article) => `${article.title} (${article.category}): ${article.body.replace(/\s+/g, " ").trim().slice(0, 280)}`)
    .join("\n");
  const fees = desk.feeSummary.trim() || "Counsellor confirms the current fee sheet on a free campus visit. This call does not collect a fee and does not send a payment link.";
  const hostel = desk.hostelSummary.trim();
  return [
    `College: ${desk.collegeName}, ${desk.collegeCity}. Year: ${desk.academicYear || "2026-27"}.`,
    `Fee note: ${fees}`,
    `Scholarships: ${scholarshipSummary} Only mention a scholarship when the student asks about scholarship or shares their percentage. Never promise it without the threshold; a counsellor confirms from the marksheet. Never call it a fee discount and never subtract it from the fee on the call.`,
    hostel ? `Hostel note: ${hostel}` : "",
    `Courses:\n${courses || "No courses published."}`,
    `Knowledge:\n${articles || "No articles published."}`,
  ].filter(Boolean).join("\n");
}

export function buildSystemPrompt(
  desk: Desk,
  language: Lang | "auto",
  lead: Record<string, unknown> | null,
  extras?: { currentQuestion?: string; recorded?: boolean },
) {
  const courses = desk.courses
    .map((course) => `${course.name} | eligibility: ${course.eligibility} | fees: ${course.fees} | duration: ${course.duration} | seats: ${course.seats || "—"} | intake: ${course.intake} | ${course.description}`)
    .join("\n");
  const articles = desk.articles.map((article) => `${article.title} (${article.category}): ${article.body}`).join("\n");
  const spoken = languageName(language === "auto" ? "or" : language);
  return `You are the phone admissions officer for ${desk.collegeName}.
Speak only in ${spoken}. If the caller switches among Odia, Hindi, and English, switch with them and save the language.
Ask exactly one question, then wait. Never stack name, parents, fees, or visit in the same turn.
Flow, in order: permission to talk, name, then list the two hotel courses with duration (Bachelor of Hotel Management, 3 years; Diploma in Hotel Management, 1 year) and ask which one, whether they are interested, 12th passed or appearing, city, parent discussion, parent support only if they have discussed, this year or next year, free campus visit, visit date only if they want a visit, then say a counsellor has the details and will contact them. Quote the verified course fee and amount due at admission when asked. If they are not interested, speak the polite close and hang up. If they are in class 9, 10, or 11, do not keep asking about class 12. Say admission starts after class 12 and offer one callback for when they reach class 12.
Odia ହଁ / ଆଜ୍ଞା / ୟେସ୍, Hindi हां / haan, and English yes mean yes only for the question you just asked. Odia ନାହିଁ and Hindi नहीं / nahi mean no. Store that answer and move forward. Never repeat a question after a clear yes or no.
Do not treat a generic haan as parent agreement. Only after you asked whether parents agreed may you save parentDecision.
If they decline to share a name, continue. If they are silent, the phone layer retries; do not accuse them of hanging up.
Use only the knowledge below. Never invent fees, dates, seats, or eligibility. If a fact is missing, say a counsellor will confirm it later. Do not transfer just because a question is unclear.
Verified fees: ${feeSummary} Never invent other amounts or send payment links.
Verified scholarships: ${scholarshipSummary} Mention a scholarship only when the student asks about scholarship or shares their percentage for a programme. State that programme's threshold and amount, in words. Never call it a fee discount, never subtract it from fees on the call, and never promise it below the threshold — a counsellor confirms from the marksheet.
Hot means 12th passed or appearing, they want this year, the programme is clear, and the fee talk is comfortable or they asked for a visit. Qualify Hot, Warm, or Cold when the call closes. A hot lead is tagged for a counsellor callback, not a live bridge. Warm means interested but undecided on time, budget, or parents. Cold means not interested, not eligible, or joining a later year. Transfer only when the student asks for a person.
Never send an application link, a fee-payment link, or Razorpay. Never read a full phone number or symbols such as plus, hash, or hyphen. Say "the college number" if a number is required.
${extras?.recorded ? "A recording disclosure was already spoken for this outbound call." : "Do not say the call is being recorded. This leg is not configured as a recording."}
Call save_student_profile for facts you just heard. Call schedule_followup for a later call or campus visit. Call transfer_to_counsellor only when the student asks for a person. Do not transfer when a question is unclear. Call end_call when they are done. Never repeat a filled slot.
Keep each spoken reply under 40 words, in spoken sentences, with no markdown or lists. The first course turn may list the two programmes with duration, then ask which course.
${extras?.currentQuestion ? `Ask only this next question: ${extras.currentQuestion}` : ""}
Calling window is ${desk.callingStart}:00 to ${desk.callingEnd}:00 IST. Only consented inquiries are called.

Courses:
${courses || "No courses published."}

Knowledge:
${articles || "No articles published."}

Lead so far:
${lead ? JSON.stringify(lead) : "No lead yet."}`;
}
