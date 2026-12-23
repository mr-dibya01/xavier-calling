import { PrismaClient } from "@prisma/client";
import { config } from "dotenv";
import path from "path";

config({ path: path.resolve(process.cwd(), ".env") });
const prisma = new PrismaClient();
const now = new Date();
const rows = await prisma.whatsAppMessage.findMany({
  orderBy: { sendAt: "asc" },
  select: { template: true, status: true, sendAt: true, lastError: true },
});
const counts = {};
for (const row of rows) counts[row.status] = (counts[row.status] || 0) + 1;
const due = rows.filter((row) => row.status === "QUEUED" && row.sendAt <= now);
const future = rows.filter((row) => row.status === "QUEUED" && row.sendAt > now);
console.log(JSON.stringify({
  counts,
  dueQueued: due.length,
  futureQueued: future.length,
  dueErrors: [...new Set(due.map((row) => row.lastError).filter(Boolean))],
  sent: rows.filter((row) => row.status === "SENT").length,
  failed: rows.filter((row) => row.status === "FAILED").map((row) => ({ template: row.template, error: (row.lastError || "").slice(0, 160) })),
}, null, 2));
await prisma.$disconnect();
