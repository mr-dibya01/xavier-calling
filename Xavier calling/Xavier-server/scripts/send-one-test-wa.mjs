import { PrismaClient } from "@prisma/client";
import { config } from "dotenv";
import path from "path";
import {
  inspectWauperPhone,
  sendWauperCampaign,
  whatsappPersistStatus,
} from "../packages/agent/src/whatsapp.ts";

config({ path: path.resolve(process.cwd(), ".env") });
const prisma = new PrismaClient();

const requeued = await prisma.whatsAppMessage.updateMany({
  where: {
    status: "FAILED",
    lastError: { contains: "401" },
    lead: { name: "Divya" },
  },
  data: { status: "QUEUED" },
});

const preflight = await inspectWauperPhone(process.env);
if (!preflight.ok || !preflight.connected) {
  console.log(JSON.stringify({
    ok: false,
    skipped: true,
    preflight: true,
    requeued: requeued.count,
    connected: preflight.connected || false,
    error: preflight.error || "Wauper number is not connected",
  }));
  await prisma.$disconnect();
  process.exit(1);
}

const now = new Date();
const row = await prisma.whatsAppMessage.findFirst({
  where: {
    status: "QUEUED",
    sendAt: { lte: now },
    lead: { name: "Divya" },
  },
  include: { lead: { select: { name: true, phone: true } } },
  orderBy: { sendAt: "asc" },
});
if (!row?.lead?.phone) {
  console.log(JSON.stringify({ ok: false, error: "No due Divya row", requeued: requeued.count }));
  await prisma.$disconnect();
  process.exit(1);
}
const sent = await sendWauperCampaign({
  to: row.lead.phone,
  name: row.lead.name,
  template: row.template,
  body: row.body,
  source: "Desk test send",
});
const status = whatsappPersistStatus(sent);
await prisma.whatsAppMessage.update({
  where: { id: row.id },
  data: {
    status,
    lastError: sent.ok ? null : sent.error || "Send failed",
  },
});
console.log(JSON.stringify({
  ok: sent.ok,
  skipped: sent.skipped || false,
  retryable: sent.retryable || false,
  persist: status,
  httpStatus: sent.status || null,
  template: row.template,
  usedFallback: sent.usedFallback || false,
  requeued: requeued.count,
  error: sent.error || null,
}));
await prisma.$disconnect();
if (!sent.ok) process.exit(1);
