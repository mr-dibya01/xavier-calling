import { readdirSync, readFileSync } from "fs";
import path from "path";
import { config } from "dotenv";
import { PrismaClient } from "@prisma/client";

config();
const prisma = new PrismaClient();
const dir = path.resolve("data/backups");
const file = readdirSync(dir)
  .filter((name) => name.startsWith("pg-") && name.endsWith(".json"))
  .sort()
  .at(-1);
if (!file) throw new Error("No Postgres backup JSON found.");
const data = JSON.parse(readFileSync(path.join(dir, file), "utf8"));

function dates(row) {
  const next = { ...row };
  for (const [key, value] of Object.entries(next)) {
    if (typeof value === "string" && /^\d{4}-\d{2}-\d{2}T/.test(value)) next[key] = new Date(value);
  }
  return next;
}

async function load(name, rows, write) {
  if (!rows.length) {
    console.log(name + "=0");
    return;
  }
  await write(rows.map(dates));
  console.log(name + "=" + rows.length);
}

await load("counsellor", data.counsellor, (rows) => prisma.counsellor.createMany({ data: rows }));
await load("user", data.user, (rows) => prisma.user.createMany({ data: rows }));
await load("lead", data.lead, (rows) => prisma.lead.createMany({ data: rows }));
await load("setting", data.setting, (rows) => prisma.setting.createMany({ data: rows }));
await load("course", data.course, (rows) => prisma.course.createMany({ data: rows }));
await load("knowledgeArticle", data.knowledgeArticle, (rows) => prisma.knowledgeArticle.createMany({ data: rows }));
await load("loginThrottle", data.loginThrottle, (rows) => prisma.loginThrottle.createMany({ data: rows }));
await load("campaign", data.campaign, (rows) => prisma.campaign.createMany({ data: rows }));
await load("followUp", data.followUp, (rows) => prisma.followUp.createMany({ data: rows }));
await load("dialJob", data.dialJob, (rows) => prisma.dialJob.createMany({ data: rows }));
await load("call", data.call, (rows) => prisma.call.createMany({ data: rows }));
await load("transcriptTurn", data.transcriptTurn, (rows) => prisma.transcriptTurn.createMany({ data: rows }));
await load("note", data.note, (rows) => prisma.note.createMany({ data: rows }));
await load("campusVisit", data.campusVisit, (rows) => prisma.campusVisit.createMany({ data: rows }));
await load("whatsAppMessage", data.whatsAppMessage, (rows) => prisma.whatsAppMessage.createMany({ data: rows }));

const counts = {
  User: await prisma.user.count(),
  Lead: await prisma.lead.count(),
  Call: await prisma.call.count(),
  TranscriptTurn: await prisma.transcriptTurn.count(),
  Setting: await prisma.setting.count(),
};
console.log("MYSQL_COUNTS=" + JSON.stringify(counts));
await prisma.$disconnect();
