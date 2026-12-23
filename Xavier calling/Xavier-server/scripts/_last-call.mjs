import { PrismaClient } from "@prisma/client";
import { config } from "dotenv";
import path from "path";

config({ path: path.resolve(process.cwd(), ".env") });
const prisma = new PrismaClient();

function mask(n) {
  if (!n) return "";
  const s = String(n);
  if (s.length < 6) return "****";
  return s.slice(0, 3) + "****" + s.slice(-2);
}

const calls = await prisma.call.findMany({
  orderBy: { startedAt: "desc" },
  take: 5,
  select: {
    id: true,
    direction: true,
    status: true,
    outcome: true,
    fromNumber: true,
    toNumber: true,
    startedAt: true,
    endedAt: true,
    summary: true,
  },
});
console.log(
  JSON.stringify(
    calls.map((c) => ({
      id: c.id,
      direction: c.direction,
      status: c.status,
      outcome: c.outcome,
      from: mask(c.fromNumber),
      to: mask(c.toNumber),
      startedAt: c.startedAt,
      endedAt: c.endedAt,
      summary: (c.summary || "").slice(0, 200),
    })),
    null,
    2,
  ),
);
if (calls[0]) {
  const turns = await prisma.transcriptTurn.findMany({
    where: { callId: calls[0].id },
    orderBy: { createdAt: "asc" },
    select: { speaker: true, text: true, createdAt: true },
  });
  console.log("---TURNS---");
  console.log(
    JSON.stringify(
      turns.map((t) => ({
        speaker: t.speaker,
        text: t.text.slice(0, 500),
        at: t.createdAt,
      })),
      null,
      2,
    ),
  );
}
await prisma.$disconnect();
