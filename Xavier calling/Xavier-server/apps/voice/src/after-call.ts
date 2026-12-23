import { prisma } from "@ai-calling/db";
import { createFollowUp, isNightHour, loadDesk, slotWithinWindow } from "@ai-calling/agent";

export async function afterCall(callId: string) {
  const call = await prisma.call.findUnique({ where: { id: callId }, include: { lead: true } });
  if (!call?.lead) return;
  const missed = call.status === "NO_ANSWER" || call.status === "BUSY" || call.status === "FAILED";
  if (missed) {
    await prisma.lead.update({ where: { id: call.lead.id }, data: { callbackOk: true } });
    const recent = await prisma.whatsAppMessage.findFirst({
      where: { leadId: call.lead.id, template: "missed", createdAt: { gte: new Date(Date.now() - 60 * 60 * 1000) } },
    });
    if (!recent) {
      await prisma.whatsAppMessage.create({
        data: {
          leadId: call.lead.id,
          toPhone: call.lead.phone,
          template: "missed",
          body: "Sorry we missed your call about Xavier Hotel Management. The next call is in the open hours, 9:00 to 20:00 IST. This is not a payment link.",
          status: "QUEUED",
        },
      });
    }
    if (!call.dialJobId) {
      const desk = await loadDesk();
      await createFollowUp({
        leadId: call.lead.id,
        dueAt: slotWithinWindow(new Date(Date.now() + 5 * 60 * 1000), desk.callingStart, desk.callingEnd),
        reason: "Missed call. AI call-back in the next open hour.",
        counsellorId: call.lead.ownerId,
        autoCall: true,
        callingStart: desk.callingStart,
        callingEnd: desk.callingEnd,
      });
    }
    return;
  }
  if (call.status !== "COMPLETED" || call.outcome === "NOT_INTERESTED" || call.lead.status === "NOT_INTERESTED") return;
  const desk = await loadDesk();
  if (isNightHour(desk.callingStart, desk.callingEnd, call.startedAt)) {
    const existing = await prisma.followUp.findFirst({
      where: { leadId: call.lead.id, status: "PENDING", reason: { startsWith: "Morning counsellor" } },
    });
    if (!existing) {
      await createFollowUp({
        leadId: call.lead.id,
        dueAt: slotWithinWindow(new Date(Date.now() + 60 * 1000), desk.callingStart, desk.callingEnd),
        reason: "Morning counsellor call after the night enquiry. No payment link.",
        counsellorId: call.lead.ownerId,
        autoCall: false,
        callingStart: desk.callingStart,
        callingEnd: desk.callingEnd,
      });
    }
  }
}
