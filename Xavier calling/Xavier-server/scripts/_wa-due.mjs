import { PrismaClient } from "@prisma/client";
import { config } from "dotenv";
import path from "path";

config({ path: path.resolve(process.cwd(), ".env") });
const prisma = new PrismaClient();
const now = new Date();
const rows = await prisma.whatsAppMessage.findMany({
  where: { status: "QUEUED", sendAt: { lte: now } },
  include: { lead: { select: { isTest: true, consent: true, name: true } } },
  orderBy: { sendAt: "asc" },
});
console.log(JSON.stringify(rows.map((row) => ({
  template: row.template,
  isTest: row.lead?.isTest ?? null,
  consent: row.lead?.consent ?? null,
  name: row.lead?.name ?? null,
})), null, 2));
await prisma.$disconnect();
